<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCouponRequest;
use App\Models\Coupon;

// Methods moved unchanged from AdminController, except storeCoupon
// now receives validated data via StoreCouponRequest (Phase 2).
class CouponController extends Controller
{
    /**
     * Display a listing of the coupons.
     */
    public function coupons()
    {
        // Fetch all coupons, paginated for better performance
        $coupons = Coupon::paginate(10); // You can adjust the pagination limit as needed

        return view('admin.coupons', compact('coupons'));
    }

    /**
     * Store a newly created coupon in storage.
     */
    public function storeCoupon(StoreCouponRequest $request)
    {
        $validated = $request->validated();

        Coupon::create([
            'code' => strtoupper($validated['code']), // Convert code to uppercase for consistency
            'type' => $validated['type'],
            'value' => $validated['value'],
            'usage_limit' => $validated['usage_limit'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return redirect()->back()->with('success', 'تم إضافة الكوبون بنجاح! ✅');
    }

    /**
     * Remove the specified coupon from storage.
     */
    public function destroyCoupon(Coupon $coupon)
    {
        $coupon->delete();

        return redirect()->back()->with('success', 'تم حذف الكوبون بنجاح! 🗑️');
    }
}
