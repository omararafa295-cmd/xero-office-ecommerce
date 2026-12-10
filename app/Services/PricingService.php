<?php

namespace App\Services;

/**
 * Single place for cart pricing: discount, coupon code and total.
 *
 * Previously the discount formula was duplicated in
 * CheckoutController::index(), CheckoutController::couponData() and
 * CouponController's session shape. A coupon here is the session
 * array stored by CouponController::apply():
 * ['code' => string, 'type' => 'fixed'|'percent', 'value' => numeric].
 */
class PricingService
{
    /**
     * The coupon currently stored in the session, if any.
     */
    public function sessionCoupon(): ?array
    {
        $coupon = session()->get('coupon');

        return is_array($coupon) ? $coupon : null;
    }

    /**
     * Discount amount for a coupon against a subtotal.
     * Fixed coupons discount their value; percent coupons discount
     * that percentage of the subtotal.
     */
    public function discountFor(?array $coupon, float $subtotal): float
    {
        if ($coupon === null) {
            return 0.0;
        }

        return $coupon['type'] === 'fixed'
            ? (float) $coupon['value']
            : $subtotal * ((float) $coupon['value'] / 100);
    }

    public function couponCode(?array $coupon): ?string
    {
        return $coupon['code'] ?? null;
    }

    /**
     * Final amount: subtotal minus discount (never below zero) plus
     * the governorate shipping cost.
     */
    public function total(float $subtotal, float $discount, float $shippingCost): float
    {
        return max(0, $subtotal - $discount) + $shippingCost;
    }
}
