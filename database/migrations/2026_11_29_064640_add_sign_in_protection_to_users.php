<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in protection (decided 29 Nov 2026):
 *   - an account locks for 15 minutes after 5 failed sign-ins within 15 minutes;
 *   - a National General Secretary's or Board Chairperson's access can end on a set day
 *     (their last day), after which they are signed out and deactivated by themselves.
 * "Keep me signed in" now lasts 14 days: the tokens given before, which never expired,
 * are cleared, so anyone kept signed in signs in once more.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('failed_sign_ins')->default(0)->comment('Failed sign-ins since failed_sign_ins_since');
            $table->timestampTz('failed_sign_ins_since')->nullable()->comment('When the current run of failed sign-ins began');
            $table->timestampTz('locked_until')->nullable()->comment('Sign-in refused until then, after too many failed sign-ins');
            $table->date('access_ends_on')->nullable()->comment('NGS or Board Chairperson: their last day of access');
        });

        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['failed_sign_ins', 'failed_sign_ins_since', 'locked_until', 'access_ends_on']);
        });
    }
};
