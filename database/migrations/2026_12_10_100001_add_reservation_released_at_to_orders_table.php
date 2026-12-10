<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marker that OrderService::releaseReservation() has already
     * given a reservation back. Claimed atomically inside the
     * release transaction (see OrderService), so a reservation can
     * never be restored twice — e.g. Paymob callback + webhook both
     * reporting failure, or the hourly stale-reservation command
     * running twice.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('reservation_released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('reservation_released_at');
        });
    }
};
