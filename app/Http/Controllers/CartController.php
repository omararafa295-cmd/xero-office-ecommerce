<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartController extends Controller
{
    public function __construct(protected CartService $cartService) {}

    // عرض صفحة السلة
    public function index()
    {
        ['items' => $cartItems, 'total' => $total] = $this->cartService->itemsForDisplay(Auth::user());

        return view('cart', compact('cartItems', 'total'));
    }

    public function addToCart(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        $quantity = (int) $request->input('quantity', 1);

        $cartCount = $this->cartService->add(Auth::user(), $product, $quantity);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم إضافة المنتج للسلة بنجاح!', // Success message
                'cart_count' => $cartCount, // Get total quantity of items in the cart
            ]);
        }

        if ($request->has('buy_now')) {
            return redirect()->route('checkout.index'); // يروح لصفحة الدفع فوراً
        }

        return redirect()->back()->with('success', 'تم إضافة المنتج للسلة بنجاح!');
    }

    // حذف منتج من السلة
    public function removeFromCart($id)
    {
        $this->cartService->remove(Auth::user(), (int) $id);

        return redirect()->back()->with('success', 'تم حذف المنتج من السلة!');
    }
}
