<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Movement;
use App\Models\MovementStatus;
use App\Support\Files\FileCipher;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * The restore test (decided 29 Nov 2026): proves a backup brings the site back, as the
 * backup plan asks at least once, then every few months. It takes a fresh backup (the same
 * one the night takes), restores its database into an EMPTY database made for the test,
 * compares every table with the site's own, reads the movements back through the platform,
 * unpacks the files, and opens each one with the site key. The site itself is only read.
 * Afterwards the test database is emptied again (unless kept), ready for the next test.
 *
 * On the server the restore stays on the server: the files are encrypted with the site key
 * (APP_KEY), which never leaves it.
 */
final class RestoreTest
{
    /** Tables that change by themselves every minute (sign-ins, the cache, the queue): not compared. */
    public const CHANGING = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    private const CONNECTION = 'restore_test';

    /** Restore errors that change nothing (see seriousErrors). */
    private const HARMLESS = [
        'must be owner of extension plpgsql',
        'extension "plpgsql" already exists',
        'must be owner of schema public',
        'schema "public" already exists',
    ];

    /**
     * Connects to the test database, refusing the site's own and any database not empty.
     *
     * @throws RuntimeException
     */
    public static function open(string $database): void
    {
        $site = config('database.connections.'.config('database.default'));
        if ($database === '' || $database === (string) $site['database']) {
            throw new RuntimeException("“{$database}” is the site’s own database. Give the name of an empty database made for the test.");
        }
        if (($site['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('The restore test needs PostgreSQL.');
        }
        config(['database.connections.'.self::CONNECTION => ['database' => $database] + $site]);
        DB::purge(self::CONNECTION);

        try {
            $objects = (int) DB::connection(self::CONNECTION)->scalar(
                "select count(*) from pg_class c join pg_namespace n on n.oid = c.relnamespace
                 where c.relkind in ('r', 'p', 'v', 'm', 'S', 'f') and ".self::userSchemas('n.nspname')
            ) + (int) DB::connection(self::CONNECTION)->scalar(
                'select count(*) from pg_proc p join pg_namespace n on n.oid = p.pronamespace
                 where '.self::userSchemas('n.nspname')." and not exists (select 1 from pg_depend d where d.objid = p.oid and d.deptype = 'e')"
            );
        } catch (Throwable $e) {
            throw new RuntimeException("The database “{$database}” could not be opened with the site’s database user: ".strtok($e->getMessage(), "\n"));
        }
        if ($objects > 0) {
            throw new RuntimeException("The database “{$database}” is not empty ({$objects} tables, views, sequences or functions). The test only restores into an empty database.");
        }
    }

    /**
     * Restores a database backup into the test database. Every statement is run; any error
     * fails the test, except the few a site's own database user always meets and that change
     * nothing (HARMLESS).
     *
     * @throws RuntimeException
     */
    public static function restore(string $dump): void
    {
        $db = config('database.connections.'.self::CONNECTION);
        $run = Process::env(['PGPASSWORD' => (string) $db['password'], 'PGOPTIONS' => '-c client_min_messages=warning'])
            ->timeout(1800)->run([
                (string) config('oha.backups.psql'), '-X', '-q',
                '-h', (string) $db['host'], '-p', (string) $db['port'], '-U', (string) $db['username'],
                '-d', (string) $db['database'], '-f', $dump,
            ]);
        $errors = self::seriousErrors($run->errorOutput());
        if (! $run->successful() || $errors !== []) {
            throw new RuntimeException('The database backup could not be restored: '.($errors !== [] ? implode(' | ', $errors) : trim($run->errorOutput() ?: $run->output())));
        }
    }

    /**
     * The errors of a restore that matter. The dump's lines about PostgreSQL's own built-in
     * language (plpgsql) and the standard "public" schema belong to the server's administrator,
     * so the site's database user is refused them; both are in every database already.
     *
     * @return list<string>
     */
    public static function seriousErrors(string $output): array
    {
        return collect(preg_split('/\R/', $output) ?: [])
            ->filter(fn (string $line): bool => str_contains($line, 'ERROR:'))
            ->reject(fn (string $line): bool => Str::contains($line, self::HARMLESS))
            ->map(fn (string $line): string => trim($line))->take(10)->values()->all();
    }

    /**
     * Every table of the site, compared with its restored copy: rows and content.
     *
     * @return list<array{table: string, rows: int, restored: int|null, same: bool, changing: bool}>
     */
    public static function compareTables(): array
    {
        $tables = DB::select('select schemaname, tablename from pg_tables where '.self::userSchemas('schemaname').' order by schemaname, tablename');
        $restored = collect(DB::connection(self::CONNECTION)->select('select schemaname, tablename from pg_tables where '.self::userSchemas('schemaname')))
            ->map(fn (object $t): string => $t->schemaname.'.'.$t->tablename)->all();

        $rows = [];
        foreach ($tables as $t) {
            $name = $t->schemaname.'.'.$t->tablename;
            $changing = in_array($t->tablename, self::CHANGING, true);
            $site = self::fingerprint(null, $t->schemaname, $t->tablename);
            $copy = in_array($name, $restored, true) ? self::fingerprint(self::CONNECTION, $t->schemaname, $t->tablename) : null;
            $rows[] = [
                'table' => $name, 'rows' => $site['rows'], 'restored' => $copy['rows'] ?? null,
                'same' => $copy !== null && $copy === $site, 'changing' => $changing,
            ];
        }

        return $rows;
    }

    /**
     * Each movement with an assessment, as the platform reads it from the restored copy.
     *
     * @return list<string>
     */
    public static function snapshot(): array
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);

        try {
            $lines = [];
            foreach (Movement::query()->whereHas('assessments')->orderBy('name')->get() as $movement) {
                $score = MovementStatus::query()->find($movement->id)?->pct;
                foreach ($movement->assessments()->orderBy('id')->get() as $a) {
                    $lines[] = implode(' | ', [
                        $movement->name, $a->period_label, 'score '.($score ?? '-'), 'closed '.($a->closed_at ? 'yes' : 'no'),
                        'baselines '.$a->baselines()->count(), 'ODP tasks '.$a->odpTasks()->count(),
                        'file versions '.Document::query()->whereIn('artefact_id', $a->artefacts()->pluck('id'))->count(),
                        'evidence '.$a->evidence()->count(),
                    ]);
                }
            }
            $lines[] = 'Users: '.DB::table('users')->count();

            return $lines;
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    /**
     * Unpacks a files backup into a folder of its own, beside the backups.
     *
     * @return string the folder
     *
     * @throws RuntimeException
     */
    public static function unpack(string $archive): string
    {
        $folder = dirname($archive).DIRECTORY_SEPARATOR.'restore-test-'.now()->format('YmdHis');
        File::ensureDirectoryExists($folder, 0700);
        // From inside the folder, with a relative path: any tar reads it the same.
        $run = Process::path($folder)->timeout(1800)->run(['tar', '-xzf', '../'.basename($archive)]);
        if (! $run->successful()) {
            File::deleteDirectory($folder);
            throw new RuntimeException('The files backup could not be unpacked: '.trim($run->errorOutput()));
        }

        return $folder;
    }

    /**
     * Each unpacked file: opened with the site key, and compared with the site's own copy.
     *
     * @return array{files: int, opened: int, plain: int, unopened: list<string>, differ: list<string>, only_backup: list<string>, only_site: list<string>}
     */
    public static function compareFiles(string $folder): array
    {
        $part = basename(base_path()).'/'.trim((string) config('oha.backups.files'), '/\\');
        $restored = self::filesIn($folder.DIRECTORY_SEPARATOR.$part);
        $site = self::filesIn(base_path(trim((string) config('oha.backups.files'), '/\\')));

        $result = ['files' => count($restored), 'opened' => 0, 'plain' => 0, 'unopened' => [], 'differ' => [], 'only_backup' => [], 'only_site' => array_values(array_diff(array_keys($site), array_keys($restored)))];
        foreach ($restored as $relative => $path) {
            $bytes = (string) file_get_contents($path);
            if (FileCipher::isEncrypted($bytes)) {
                try {
                    FileCipher::decrypt($bytes);
                    $result['opened']++;
                } catch (RuntimeException) {
                    $result['unopened'][] = $relative;
                }
            } else {
                $result['plain']++;
            }
            if (! isset($site[$relative])) {
                $result['only_backup'][] = $relative;
            } elseif (hash_file('sha256', $site[$relative]) !== hash('sha256', $bytes)) {
                $result['differ'][] = $relative;
            }
        }

        return $result;
    }

    /** Empties the test database again: everything the restore put there. */
    public static function emptyDatabase(): void
    {
        $db = DB::connection(self::CONNECTION);
        // The extra schemas the restore made (the demo's private copies): owned by the user.
        foreach ($db->select("select nspname from pg_namespace where nspname <> 'public' and nspowner = (select oid from pg_roles where rolname = current_user) and ".self::userSchemas('nspname')) as $s) {
            $db->statement('drop schema '.self::quote($s->nspname).' cascade');
        }
        foreach ($db->select("select c.relname, c.relkind from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('v', 'm') and pg_get_userbyid(c.relowner) = current_user") as $v) {
            $db->statement(($v->relkind === 'm' ? 'drop materialized view if exists ' : 'drop view if exists ').'public.'.self::quote($v->relname).' cascade');
        }
        foreach ($db->select("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'p', 'f') and pg_get_userbyid(c.relowner) = current_user") as $t) {
            $db->statement('drop table if exists public.'.self::quote($t->relname).' cascade');
        }
        foreach ($db->select("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind = 'S' and pg_get_userbyid(c.relowner) = current_user") as $s) {
            $db->statement('drop sequence if exists public.'.self::quote($s->relname).' cascade');
        }
        foreach ($db->select("select p.oid::regprocedure::text as signature from pg_proc p join pg_namespace n on n.oid = p.pronamespace where n.nspname = 'public' and pg_get_userbyid(p.proowner) = current_user") as $f) {
            $db->statement('drop function if exists '.$f->signature.' cascade');
        }
        foreach ($db->select("select t.typname from pg_type t join pg_namespace n on n.oid = t.typnamespace where n.nspname = 'public' and t.typtype in ('e', 'd') and pg_get_userbyid(t.typowner) = current_user") as $t) {
            $db->statement('drop type if exists public.'.self::quote($t->typname).' cascade');
        }
        DB::purge(self::CONNECTION);
    }

    /** @return array{rows: int, hash: string} */
    private static function fingerprint(?string $connection, string $schema, string $table): array
    {
        $row = DB::connection($connection)->selectOne(
            "select count(*) as n, md5(coalesce(string_agg(md5(t::text), '' order by md5(t::text)), '')) as h from "
            .self::quote($schema).'.'.self::quote($table).' as t'
        );

        return ['rows' => (int) $row->n, 'hash' => (string) $row->h];
    }

    /**
     * The files under a folder, by their path inside it.
     *
     * @return array<string, string>
     */
    private static function filesIn(string $root): array
    {
        if (! is_dir($root)) {
            return [];
        }
        $files = [];
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $item */
        foreach ($items as $item) {
            if ($item->isFile()) {
                $files[str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1))] = $item->getPathname();
            }
        }

        return $files;
    }

    private static function userSchemas(string $column): string
    {
        return "{$column} not in ('pg_catalog', 'information_schema') and {$column} not like 'pg\\_toast%' and {$column} not like 'pg\\_temp%'";
    }

    private static function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
