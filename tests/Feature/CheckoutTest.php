<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmation;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Governorate $governorate;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->governorate = Governorate::create([
            'name_ar' => 'القاهرة',
            'name_en' => 'Cairo',
            'shipping_cost' => 50,
        ]);
        $this->product = Product::create([
            'name_ar' => 'طابعة اختبار',
            'name_en' => 'Test Printer',
            'slug' => 'test-printer',
            'price' => 100,
            'stock' => 10,
            'is_active' => true,
        ]);
    }

    protected function addToCart(int $quantity = 2, ?Product $product = null): void
    {
        $product ??= $this->product;

        $cart = Cart::create(['user_id' => $this->user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $product->price,
        ]);
    }

    protected function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'phone' => '01000000000',
            'governorate' => $this->governorate->id,
            'address' => 'شارع الاختبار 1',
            'payment_method' => 'cash',
        ], $overrides);
    }

    public function test_successful_cash_checkout_creates_order_decrements_stock_and_clears_cart(): void
    {
        Mail::fake();
        $this->addToCart(2);

        $response = $this->actingAs($this->user)->post('/checkout', $this->checkoutPayload());

        $response->assertRedirect(route('checkout.success'));

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertSame(250.0, (float) $order->total_amount); // 2 x 100 + 50 shipping
        $this->assertSame(0.0, (float) $order->discount_amount);
        $this->assertSame('cash_on_delivery', $order->payment_status);
        $this->assertNotNull($order->finalized_at);
        $this->assertSame(1, $order->items()->count());
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertNull(Cart::where('user_id', $this->user->id)->first());
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_checkout_with_out_of_stock_product_is_rejected_and_creates_no_order(): void
    {
        $this->product->update(['stock' => 1]);
        $this->addToCart(2);

        $response = $this->actingAs($this->user)->post('/checkout', $this->checkoutPayload());

        $response->assertRedirect(route('cart.index'));
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $this->product->fresh()->stock);
        $this->assertNotNull(Cart::where('user_id', $this->user->id)->first());
    }

    public function test_expired_coupon_in_session_gives_zero_discount(): void
    {
        Coupon::create([
            'code' => 'OLD20',
            'type' => 'percent',
            'value' => 20,
            'used_count' => 0,
            'expires_at' => now()->subDay(),
        ]);
        $this->addToCart(2);

        $response = $this->actingAs($this->user)
            ->withSession(['coupon' => ['code' => 'OLD20', 'type' => 'percent', 'value' => 20]])
            ->post('/checkout', $this->checkoutPayload());

        $response->assertRedirect(route('checkout.success'));

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertSame(0.0, (float) $order->discount_amount);
        $this->assertNull($order->coupon_code);
        $this->assertSame(250.0, (float) $order->total_amount);
    }

    public function test_unknown_coupon_in_session_gives_zero_discount(): void
    {
        $this->addToCart(2);

        $response = $this->actingAs($this->user)
            ->withSession(['coupon' => ['code' => 'NOPE', 'type' => 'percent', 'value' => 50]])
            ->post('/checkout', $this->checkoutPayload());

        $response->assertRedirect(route('checkout.success'));

        $order = Order::first();
        $this->assertSame(0.0, (float) $order->discount_amount);
        $this->assertNull($order->coupon_code);
    }

    public function test_valid_coupon_discounts_and_increments_used_count_once(): void
    {
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'type' => 'percent',
            'value' => 10,
            'usage_limit' => 10,
            'used_count' => 0,
            'expires_at' => now()->addMonth(),
        ]);
        $this->addToCart(2);

        $this->actingAs($this->user)->post('/coupon/apply', ['coupon_code' => 'SAVE10']);

        $response = $this->actingAs($this->user)->post('/checkout', $this->checkoutPayload());

        $response->assertRedirect(route('checkout.success'));

        $order = Order::first();
        $this->assertSame(20.0, (float) $order->discount_amount); // 10% of 200
        $this->assertSame('SAVE10', $order->coupon_code);
        $this->assertSame(230.0, (float) $order->total_amount); // 200 - 20 + 50
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_finalize_called_twice_decrements_stock_and_counts_coupon_once(): void
    {
        Mail::fake();
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'type' => 'fixed',
            'value' => 10,
            'usage_limit' => 10,
            'used_count' => 0,
            'expires_at' => now()->addMonth(),
        ]);
        $this->addToCart(2);

        $this->actingAs($this->user)->post('/coupon/apply', ['coupon_code' => 'SAVE10']);
        $this->actingAs($this->user)->post('/checkout', $this->checkoutPayload());

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $finalizedAt = $order->fresh()->finalized_at;

        // Callback + webhook both finalising must be a no-op the
        // second time: no double stock decrement, no double coupon
        // count, no second confirmation mail.
        app(OrderService::class)->finalize($order->fresh());

        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertEquals($finalizedAt, $order->fresh()->finalized_at);
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_admin_can_delete_coupon(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $coupon = Coupon::create([
            'code' => 'OLDCODE',
            'type' => 'fixed',
            'value' => 15,
            'usage_limit' => 5,
            'used_count' => 0,
            'expires_at' => now()->addMonth(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.coupons.destroy', $coupon->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(Coupon::find($coupon->id));
    }
}
