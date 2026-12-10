<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReleaseStaleReservationsTest extends TestCase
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

    /**
     * Create an online (card) order directly via the service, as if
     * the customer had been redirected to Paymob and never came
     * back: stock is reserved and the cart is cleared, the order is
     * not finalised.
     */
    protected function createAbandonedCardOrder(int $quantity = 2): Order
    {
        $cart = Cart::create(['user_id' => $this->user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $this->product->id,
            'quantity' => $quantity,
            'price' => $this->product->price,
        ]);

        $order = app(OrderService::class)->createFromCart($this->user, [
            'phone' => '01000000000',
            'governorate' => $this->governorate->id,
            'address' => 'شارع الاختبار 1',
            'payment_method' => 'card',
        ], null);

        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertNull(Cart::where('user_id', $this->user->id)->first());

        return $order;
    }

    public function test_releases_stale_abandoned_online_order(): void
    {
        $order = $this->createAbandonedCardOrder();
        $order->update(['created_at' => now()->subHours(2)]);

        $this->artisan('orders:release-stale-reservations')
            ->assertExitCode(0);

        $order = $order->fresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('failed', $order->payment_status);
        $this->assertNotNull($order->reservation_released_at);
        $this->assertSame(10, $this->product->fresh()->stock);

        $cart = Cart::where('user_id', $this->user->id)->first();
        $this->assertNotNull($cart);
        $this->assertSame(2, (int) $cart->items()->first()->quantity);
    }

    public function test_fresh_online_order_is_untouched(): void
    {
        $order = $this->createAbandonedCardOrder();

        $this->artisan('orders:release-stale-reservations')
            ->assertExitCode(0);

        $order = $order->fresh();
        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertNull($order->reservation_released_at);
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertNull(Cart::where('user_id', $this->user->id)->first());
    }

    public function test_running_the_command_twice_restores_stock_only_once(): void
    {
        $order = $this->createAbandonedCardOrder();
        $order->update(['created_at' => now()->subHours(2)]);

        $this->artisan('orders:release-stale-reservations')->assertExitCode(0);
        $this->artisan('orders:release-stale-reservations')->assertExitCode(0);

        $this->assertSame(10, $this->product->fresh()->stock);

        $cart = Cart::where('user_id', $this->user->id)->first();
        $this->assertNotNull($cart);
        $this->assertSame(1, $cart->items()->count());
        $this->assertSame(2, (int) $cart->items()->first()->quantity);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_finalised_order_is_untouched(): void
    {
        Mail::fake();

        $order = $this->createAbandonedCardOrder();
        app(OrderService::class)->finalize($order->fresh());
        $order->update(['created_at' => now()->subHours(2)]);

        $this->artisan('orders:release-stale-reservations')
            ->assertExitCode(0);

        $order = $order->fresh();
        $this->assertNotNull($order->finalized_at);
        $this->assertSame('pending', $order->status);
        $this->assertNull($order->reservation_released_at);
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertNull(Cart::where('user_id', $this->user->id)->first());
    }

    public function test_released_order_is_no_longer_payable(): void
    {
        $order = $this->createAbandonedCardOrder();
        $this->assertTrue($order->isPayable());

        $order->update(['created_at' => now()->subHours(2)]);
        $this->artisan('orders:release-stale-reservations')->assertExitCode(0);

        $order = $order->fresh();
        $this->assertFalse($order->isPayable());

        $this->actingAs($this->user)
            ->get(route('payments.paymob.retry', $order))
            ->assertRedirect(route('my.orders'))
            ->assertSessionHas('error');
    }
}
