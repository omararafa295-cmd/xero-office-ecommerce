<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The orders.status enum listed 'completed' as the final status,
     * but no code path ever wrote it: every other place in the app
     * (UpdateOrderStatusRequest, DashboardController, admin views,
     * OrdersExport, my_orders / order-track) uses 'delivered'.
     * 'delivered' is therefore the intended final status and
     * 'completed' is dead. This migration makes the enum match the
     * app: add 'delivered', convert any legacy 'completed' rows to
     * 'delivered', then drop 'completed'.
     *
     * Both MySQL and SQLite enforce the enum (MySQL natively;
     * Laravel's SQLite grammar adds a CHECK constraint), so the
     * column itself must be changed on both drivers — a no-op on
     * SQLite would leave 'delivered' rejected, as the test suite
     * proved. Schema::table()->enum()->change() handles both:
     * MODIFY on MySQL, table rebuild on SQLite.
     */
    public function up(): void
    {
        // Step 1: allow both values so existing rows stay valid.
        $this->setStatusEnum(['pending', 'processing', 'shipped', 'completed', 'delivered', 'cancelled']);

        // Step 2: convert any legacy 'completed' rows (none should
        // exist — no code path ever wrote that value — but be safe).
        DB::table('orders')->where('status', 'completed')->update(['status' => 'delivered']);

        // Step 3: drop the dead value.
        $this->setStatusEnum(['pending', 'processing', 'shipped', 'delivered', 'cancelled']);
    }

    public function down(): void
    {
        $this->setStatusEnum(['pending', 'processing', 'shipped', 'completed', 'delivered', 'cancelled']);

        DB::table('orders')->where('status', 'delivered')->update(['status' => 'completed']);

        $this->setStatusEnum(['pending', 'processing', 'shipped', 'completed', 'cancelled']);
    }

    protected function setStatusEnum(array $values): void
    {
        Schema::table('orders', function (Blueprint $table) use ($values) {
            $table->enum('status', $values)->default('pending')->change();
        });
    }
};
