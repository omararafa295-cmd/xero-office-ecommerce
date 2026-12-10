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
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $customer;

    protected Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->customer = User::factory()->create();

        $governorate = Governorate::create([
            'name_ar' => 'القاهرة',
            'name_en' => 'Cairo',
            'shipping_cost' => 50,
        ]);
        $product = Product::create([
            'name_ar' => 'طابعة اختبار',
            'name_en' => 'Test Printer',
            'slug' => 'test-printer',
            'price' => 100,
            'stock' => 10,
            'is_active' => true,
        ]);

        $cart = Cart::create(['user_id' => $this->customer->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => $product->price,
        ]);

        // A real order via the service, so the row is valid
        // end-to-end (the enum migration runs under RefreshDatabase).
        $this->order = app(OrderService::class)->createFromCart($this->customer, [
            'phone' => '01000000000',
            'governorate' => $governorate->id,
            'address' => 'شارع الاختبار 1',
            'payment_method' => 'cash',
        ], null);
    }

    public function test_admin_can_update_order_status_to_delivered(): void
    {
        $response = $this->actingAs($this->admin)
            ->put(route('admin.orders.update_status', $this->order->id), [
                'status' => 'delivered',
            ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertSame('delivered', $this->order->fresh()->status);
    }

    public function test_completed_is_no_longer_an_accepted_status(): void
    {
        $response = $this->actingAs($this->admin)
            ->put(route('admin.orders.update_status', $this->order->id), [
                'status' => 'completed',
            ]);

        $response->assertSessionHasErrors('status');
        $this->assertSame('pending', $this->order->fresh()->status);
    }

    public function test_non_admin_cannot_update_order_status(): void
    {
        $response = $this->actingAs($this->customer)
            ->put(route('admin.orders.update_status', $this->order->id), [
                'status' => 'delivered',
            ]);

        $response->assertRedirect(route('home'));
        $this->assertSame('pending', $this->order->fresh()->status);
    }
}
