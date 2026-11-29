<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The yearly access review (decided 29 Nov 2026): each National General Secretary's and
 * Board Chairperson's access is confirmed by AAYMCA once a year. Not confirmed within 30
 * days of falling due, sign-in is paused (suspended) until a Technical Administrator
 * confirms them; nothing of theirs is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('access_reviewed_at')->nullable()->comment('NGS or Board Chairperson: when AAYMCA last confirmed they are still in the role');
            $table->timestampTz('access_suspended_at')->nullable()->comment('Sign-in paused: the yearly review was not answered in time');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['access_reviewed_at', 'access_suspended_at']);
        });
    }
};
