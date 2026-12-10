<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cart_merges_into_db_cart_on_login(): void
    {
        $user = User::factory()->create();
        $product = Product::create([
            'name_ar' => 'طابعة اختبار',
            'name_en' => 'Test Printer',
            'slug' => 'test-printer',
            'price' => 100,
            'stock' => 10,
            'is_active' => true,
        ]);

        // Guest adds 2 units to the session cart.
        $this->post('/cart/add/'.$product->id, ['quantity' => 2])
            ->assertRedirect();

        $this->assertSame(2, session('cart')[$product->id]['quantity'] ?? 0);

        // Logging in must move the session cart into the DB cart.
        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $cart = Cart::where('user_id', $user->id)->first();
        $this->assertNotNull($cart);
        $this->assertSame(2, (int) $cart->items()->sum('quantity'));
        $this->assertSame($product->id, (int) $cart->items()->first()->product_id);
        $response->assertSessionMissing('cart');
    }

    public function test_guest_cart_quantities_sum_with_existing_db_cart_on_login(): void
    {
        $user = User::factory()->create();
        $product = Product::create([
            'name_ar' => 'طابعة اختبار',
            'name_en' => 'Test Printer',
            'slug' => 'test-printer',
            'price' => 100,
            'stock' => 10,
            'is_active' => true,
        ]);

        // User already has 1 unit in the DB cart (from an earlier
        // logged-in session), then as a guest adds 2 more.
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 100,
        ]);

        $this->post('/cart/add/'.$product->id, ['quantity' => 2]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertSame(3, (int) $user->fresh()->cart->items()->sum('quantity'));
    }
}
