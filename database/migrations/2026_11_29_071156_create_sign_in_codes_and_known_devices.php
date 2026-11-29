<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email codes (decided 29 Nov 2026):
 *   sign_in_codes  a 6-digit code emailed to the person: to sign in on a computer or phone
 *                  they have not used before ("device"), or to choose a new password
 *                  ("password"). Kept encrypted, usable once, for 10 minutes and 5 tries;
 *                  whether the email went is kept, so an Administrator can help someone
 *                  who says it never came.
 *   known_devices  the computers and phones someone has signed in on with a code, each
 *                  known by a random token in a cookie (only its hash is kept here).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_in_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 16)->comment('device: signing in on a new computer or phone · password: choosing a new password');
            $table->text('code')->comment('The 6 digits, encrypted with the site key');
            $table->unsignedSmallInteger('attempts')->default(0)->comment('Wrong codes typed');
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->string('mail_status', 16)->comment('sent or failed');
            $table->text('mail_error')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'purpose', 'expires_at']);
        });

        Schema::create('known_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->comment('SHA-256 of the random token in the browser\'s cookie');
            $table->string('label', 120)->comment('Browser and system, e.g. Chrome on Windows');
            $table->string('ip', 45)->nullable()->comment('Where it first signed in from');
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'token_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('known_devices');
        Schema::dropIfExists('sign_in_codes');
    }
};
