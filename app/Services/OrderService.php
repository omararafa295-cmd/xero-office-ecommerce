<?php

namespace App\Services;

use App\Exceptions\OutOfStockException;
use App\Mail\OrderConfirmation;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Owns order creation and finalisation.
 *
 * Previously CheckoutController::store() created the order in one
 * DB::transaction and finalizeOrder() decremented stock and cleared
 * the cart in a second, separate transaction — while the stock
 * check itself ran before either transaction with no lock. Two
 * checkouts for the last unit could both pass the check.
 *
 * Now creation is a single transaction: product rows are locked
 * with lockForUpdate(), stock is re-checked under that lock, the
 * order + items are created, stock is decremented (reserved) and
 * the cart is cleared, all-or-nothing. finalize() only marks the
 * order finalised (coupon count + mail) and is idempotent via
 * finalized_at, so the Paymob callback and webhook can both call
 * it safely. If an online payment cannot be started, or reports
 * failure, releaseReservation() gives the stock and the cart back.
 *
 * Behaviour preserved from the original code:
 *  - cash orders are finalised immediately; card/wallet orders only
 *    after Paymob confirms payment;
 *  - coupon used_count is incremented only on finalisation;
 *  - the OrderConfirmation mail is sent after finalisation;
 *  - paid_at is null for cash, now() for online payments.
 *
 * One behaviour change to be aware of (see the refactor report):
 * stock is now reserved as soon as the order is created, so an
 * online order that is abandoned at Paymob keeps its stock
 * reserved until releaseReservation() runs (failure paths) or the
 * hourly `orders:release-stale-reservations` command releases
 * reservations older than 1 hour.
 */
class OrderService
{
    public function __construct(
        protected PricingService $pricing,
        protected CartService $cartService,
    ) {}

    /**
     * Create an order from the user's whole DB cart, reserving stock.
     *
     * @param  array{phone: string, governorate: int, address: string, notes?: ?string, payment_method: string, wallet_number?: ?string}  $data
     *
     * @throws OutOfStockException
     */
    public function createFromCart(User $user, array $data, ?array $sessionCoupon): Order
    {
        return DB::transaction(function () use ($user, $data, $sessionCoupon) {
            $cart = $this->cartService->dbCart($user);

            if (!$cart || $cart->items->isEmpty()) {
                throw new \RuntimeException('Cart is empty.');
            }

            // Lock the product rows so a concurrent checkout cannot
            // pass the same stock check for the same units.
            $products = Product::query()
                ->whereIn('id', $cart->items->pluck('product_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($cart->items as $cartItem) {
                $product = $products->get($cartItem->product_id);

                if (!$product || $product->stock < $cartItem->quantity) {
                    throw new OutOfStockException(
                        $cartItem->product?->name_ar ?? (string) $cartItem->product_id
                    );
                }
            }

            $governorate = Governorate::findOrFail($data['governorate']);
            $subtotal = (float) $cart->total;
            // Re-validate the session coupon against the database:
            // CouponController::apply() checked it when it was applied,
            // but it may have expired or hit its usage limit since
            // then, and the session value itself is client-influenced.
            // An invalid/expired coupon discounts nothing.
            $sessionCoupon = $this->resolveCoupon($sessionCoupon);
            $discount = $this->pricing->discountFor($sessionCoupon, $subtotal);
            $couponCode = $this->pricing->couponCode($sessionCoupon);
            $totalAmount = $this->pricing->total($subtotal, $discount, (float) $governorate->shipping_cost);

            $order = Order::create([
                'user_id' => $user->id,
                'customer_name' => $user->name,
                'customer_phone' => $data['phone'],
                'customer_email' => $user->email,
                'shipping_address' => $governorate->name_ar.' - '.$data['address'],
                'notes' => $data['notes'] ?? null,
                'total_amount' => $totalAmount,
                'discount_amount' => $discount,
                'coupon_code' => $couponCode,
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_method'] === 'cash' ? 'cash_on_delivery' : 'pending',
                'wallet_number' => $data['payment_method'] === 'wallet' ? ($data['wallet_number'] ?? null) : null,
                'payment_reference' => 'XO-'.strtoupper(Str::random(10)),
                'status' => 'pending',
            ]);

            foreach ($cart->items as $cartItem) {
                $order->items()->create([
                    'product_id' => $cartItem->product_id,
                    'product_name' => $cartItem->product->name_ar,
                    'quantity' => $cartItem->quantity,
                    'price' => $cartItem->price,
                ]);
            }

            foreach ($cart->items as $cartItem) {
                $products->get($cartItem->product_id)->decrement('stock', $cartItem->quantity);
            }

            $this->cartService->clearForUser($user);

            return $order->load('items.product', 'user');
        });
    }

    /**
     * Return the session coupon only if a matching coupon still
     * exists in the database and is still valid; otherwise null.
     */
    protected function resolveCoupon(?array $sessionCoupon): ?array
    {
        if ($sessionCoupon === null || empty($sessionCoupon['code'])) {
            return null;
        }

        $coupon = Coupon::where('code', $sessionCoupon['code'])->first();

        return $coupon && $coupon->isValid() ? $sessionCoupon : null;
    }

    /**
     * Mark an order finalised: count the coupon once and send the
     * confirmation mail. Safe to call twice (callback + webhook).
     */
    public function finalize(Order $order): void
    {
        $order->loadMissing('items.product', 'user');

        if ($order->finalized_at) {
            return;
        }

        DB::transaction(function () use ($order) {
            $order->refresh()->loadMissing('items.product', 'user');

            if ($order->finalized_at) {
                return;
            }

            if ($order->coupon_code) {
                Coupon::where('code', $order->coupon_code)->increment('used_count');

                if (session()->has('coupon') && session()->get('coupon')['code'] === $order->coupon_code) {
                    session()->forget('coupon');
                }
            }

            $order->update([
                'paid_at' => $order->payment_method === 'cash' ? null : now(),
                'finalized_at' => now(),
            ]);
        });

        if ($order->customer_email) {
            Mail::to($order->customer_email)->send(new OrderConfirmation($order->fresh('items.product', 'user')));
        }
    }

    /**
     * Give reserved stock and the cart back, e.g. when Paymob cannot
     * start the payment or reports it failed. No-op for orders that
     * were already finalised.
     *
     * Safe to call twice: inside the transaction the release is
     * claimed exactly once by setting reservation_released_at, only
     * where it is still null and the order is not finalised. A
     * duplicate call (Paymob callback + webhook, or the hourly
     * stale-reservation command running twice) claims 0 rows and
     * returns without restoring the same stock a second time.
     *
     * NOTE: a plain status re-check cannot be this guard. The
     * stale-reservation command claims orders by setting status to
     * 'cancelled' *before* calling this method, while the Paymob
     * failure paths call it with status still 'pending' — so neither
     * status value can tell "claimed but not yet released" apart
     * from "already released". The marker column is what makes the
     * two call patterns agree.
     */
    public function releaseReservation(Order $order): void
    {
        $order->loadMissing('items.product', 'user');

        if ($order->finalized_at) {
            return;
        }

        DB::transaction(function () use ($order) {
            $order->refresh()->loadMissing('items.product', 'user');

            if ($order->finalized_at) {
                return;
            }

            $claimed = Order::query()
                ->whereKey($order->id)
                ->whereNull('finalized_at')
                ->whereNull('reservation_released_at')
                ->update(['reservation_released_at' => now()]);

            if ($claimed === 0) {
                return;
            }

            foreach ($order->items as $item) {
                if ($item->product) {
                    $item->product->increment('stock', $item->quantity);
                }
            }

            $user = $order->user;

            if ($user) {
                $cart = $user->cart()->firstOrCreate([]);

                foreach ($order->items as $item) {
                    $cartItem = $cart->items()->where('product_id', $item->product_id)->first();

                    if ($cartItem) {
                        $cartItem->quantity += $item->quantity;
                        $cartItem->save();
                    } else {
                        $cart->items()->create([
                            'product_id' => $item->product_id,
                            'quantity' => $item->quantity,
                            'price' => $item->price,
                        ]);
                    }
                }
            }
        });
    }
}
