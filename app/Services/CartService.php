<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Single owner of cart logic.
 *
 * Previously the same logic lived in three places: CartController,
 * CheckoutController::index() and the AppServiceProvider view
 * composer, with guest carts faked as (object) products so the Blade
 * views could treat both cart kinds alike. Everything below returns
 * items in the shape those views already expect:
 *   ->product_id, ->quantity, ->price,
 *   ->product->name_ar, ->product->name_en, ->product->image
 * For logged-in users the items are real CartItem models (with the
 * product relation); for guests they are stdClass objects built
 * from the session cart.
 */
class CartService
{
    /**
     * Items + total for the cart/checkout views.
     *
     * @return array{items: Collection, total: float}
     */
    public function itemsForDisplay(?User $user): array
    {
        if ($user !== null) {
            $cart = $user->cart;

            if ($cart) {
                $items = $cart->items()->with('product')->get();

                return ['items' => $items, 'total' => (float) $cart->total];
            }

            return ['items' => collect(), 'total' => 0.0];
        }

        $items = collect();
        $total = 0.0;

        foreach (session()->get('cart', []) as $id => $details) {
            $items->push((object) [
                'product_id' => $id,
                'quantity' => $details['quantity'],
                'price' => $details['price'],
                'product' => (object) [
                    'name_ar' => $details['name_ar'],
                    'name_en' => $details['name_en'],
                    'image' => $details['image'],
                ],
            ]);
            $total += $details['price'] * $details['quantity'];
        }

        return ['items' => $items, 'total' => $total];
    }

    public function count(?User $user): int
    {
        if ($user !== null) {
            $cart = $user->cart;

            return $cart ? (int) $cart->items()->sum('quantity') : 0;
        }

        $sessionCart = session()->get('cart', []);

        return is_array($sessionCart) ? (int) array_sum(array_column($sessionCart, 'quantity')) : 0;
    }

    /**
     * Add a product to the caller's cart. Returns the new cart count.
     */
    public function add(?User $user, Product $product, int $quantity = 1): int
    {
        if ($user !== null) {
            $cart = $user->cart()->firstOrCreate([]);

            $cartItem = $cart->items()->where('product_id', $product->id)->first();

            if ($cartItem) {
                $cartItem->quantity += $quantity;
                $cartItem->save();
            } else {
                $cart->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'price' => $product->price,
                ]);
            }

            return (int) $cart->items()->sum('quantity');
        }

        $cart = session()->get('cart', []);
        $id = $product->id;

        if (isset($cart[$id])) {
            $cart[$id]['quantity'] += $quantity;
        } else {
            $cart[$id] = [
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'quantity' => $quantity,
                'price' => $product->price,
                'image' => $product->image,
            ];
        }

        session()->put('cart', $cart);

        return (int) array_sum(array_column($cart, 'quantity'));
    }

    public function remove(?User $user, int $productId): void
    {
        if ($user !== null) {
            $cart = $user->cart;

            if ($cart) {
                $cart->items()->where('product_id', $productId)->delete();
            }

            return;
        }

        $cart = session()->get('cart', []);

        if (isset($cart[$productId])) {
            unset($cart[$productId]);
            session()->put('cart', $cart);
        }
    }

    /**
     * Delete the user's whole DB cart (items + cart row).
     */
    public function clearForUser(User $user): void
    {
        $cart = $user->cart;

        if ($cart) {
            $cart->items()->delete();
            $cart->delete();
        }
    }

    /**
     * Move a guest session cart into the user's DB cart, summing
     * quantities where the product is already there. Products that
     * no longer exist are skipped. The session cart is forgotten.
     */
    public function mergeGuestIntoUser(User $user): void
    {
        $sessionCart = session()->get('cart', []);

        if (!is_array($sessionCart) || $sessionCart === []) {
            return;
        }

        $cart = $user->cart()->firstOrCreate([]);

        foreach ($sessionCart as $id => $details) {
            $product = Product::find($id);

            if (!$product) {
                continue;
            }

            $cartItem = $cart->items()->where('product_id', $product->id)->first();

            if ($cartItem) {
                $cartItem->quantity += (int) ($details['quantity'] ?? 1);
                $cartItem->save();
            } else {
                $cart->items()->create([
                    'product_id' => $product->id,
                    'quantity' => (int) ($details['quantity'] ?? 1),
                    'price' => $details['price'] ?? $product->price,
                ]);
            }
        }

        session()->forget('cart');
    }

    public function dbCart(User $user): ?Cart
    {
        return $user->cart()->with('items.product')->first();
    }
}
