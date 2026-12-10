<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

class ReleaseStaleReservations extends Command
{
    protected $signature = 'orders:release-stale-reservations';

    protected $description = 'Release stock and carts reserved by online orders abandoned at Paymob more than 1 hour ago';

    /**
     * Release reservations for online orders (card/wallet) that are
     * still pending, not finalised, not paid, and were created more
     * than 1 hour ago.
     *
     * Safe to run twice (and safe against two scheduler processes
     * racing): each order is claimed first — status pending ->
     * cancelled and payment_status -> failed, only where the status
     * is still pending and finalized_at is still null — and the
     * reservation is released only if that claim affected exactly
     * one row. A second run finds no pending candidates, so it
     * releases nothing. OrderService::releaseReservation() is itself
     * guarded by the reservation_released_at marker, so even a
     * duplicate call for a claimed order cannot restore the same
     * stock twice.
     */
    public function handle(OrderService $orderService): int
    {
        $cutoff = now()->subHour();

        $candidates = Order::query()
            ->whereIn('payment_method', ['card', 'wallet'])
            ->where('status', 'pending')
            ->whereIn('payment_status', ['pending', 'failed'])
            ->whereNull('finalized_at')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->get();

        $released = 0;

        foreach ($candidates as $candidate) {
            $claimed = Order::query()
                ->whereKey($candidate->id)
                ->where('status', 'pending')
                ->whereNull('finalized_at')
                ->update([
                    'status' => 'cancelled',
                    'payment_status' => 'failed',
                ]);

            if ($claimed !== 1) {
                continue;
            }

            $orderService->releaseReservation($candidate->fresh());
            $released++;
        }

        $this->info("Released {$released} stale reservation(s).");

        return self::SUCCESS;
    }
}
