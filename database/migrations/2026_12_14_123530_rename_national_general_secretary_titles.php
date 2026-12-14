<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The National General Secretary role is now called National Movement Admin (decided 14 Dec
 * 2026). The role itself is unchanged (still stored as "ngs"), so everyone who held it keeps
 * their account, movement and access; only its name changed (App\Enums\Role::label). A job
 * title that still repeats the old role name is renamed with it. Any other title is kept.
 */
return new class extends Migration
{
    /** The old role name, as job titles were written (compared trimmed, in lower case). */
    private const OLD_TITLES = ['national general secretary', 'national general secretary (ngs)', 'general secretary', 'ngs'];

    public function up(): void
    {
        DB::table('users')->where('role', 'ngs')
            ->whereIn(DB::raw('lower(trim(title))'), self::OLD_TITLES)
            ->update(['title' => 'National Movement Admin']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'ngs')->where('title', 'National Movement Admin')
            ->update(['title' => 'National General Secretary']);
    }
};
