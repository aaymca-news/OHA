<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The demo site, as the live one (decided 29 Nov 2026): a visitor signing in to their demo
 * on a device they have not used before gets a code by email first. The devices they have
 * used are kept here, each as the SHA-256 of the random token in that browser's cookie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_visitors', function (Blueprint $table) {
            $table->json('known_devices')->nullable()->comment('SHA-256 of each device token this visitor confirmed with an emailed code');
        });
    }

    public function down(): void
    {
        Schema::table('demo_visitors', function (Blueprint $table) {
            $table->dropColumn('known_devices');
        });
    }
};
