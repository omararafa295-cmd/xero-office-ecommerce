<?php

namespace App\Http\Controllers;

use App\Exceptions\OutOfStockException;
use App\Http\Requests\CheckoutRequest;
use App\Models\Governorate;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PaymobService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        protected CartService $cartService,
        protected PricingService $pricing,
        protected OrderService $orderService,
    ) {}

    public function index(PaymobService $paymobService): View|RedirectResponse
    {
        ['items' => $cartItems, 'total' => $total] = $this->cartService->itemsForDisplay(Auth::user());

        if ($cartItems->isEmpty()) {
            return redirect()->route('home')->with('error', 'سلة التسوق فارغة.');
        }

        $governorates = Governorate::all();
        $discount = $this->pricing->discountFor($this->pricing->sessionCoupon(), $total);
        $paymobCardEnabled = $paymobService->isMethodConfigured('card');
        $paymobWalletEnabled = $paymobService->isMethodConfigured('wallet');

        return view('checkout', compact(
            'cartItems',
            'total',
            'governorates',
            'discount',
            'paymobCardEnabled',
            'paymobWalletEnabled'
        ));
    }

    public function store(CheckoutRequest $request, PaymobService $paymobService): RedirectResponse
    {
        $data = $request->validated();

        if (
            ($data['payment_method'] === 'card' && !$paymobService->isMethodConfigured('card'))
            || ($data['payment_method'] === 'wallet' && !$paymobService->isMethodConfigured('wallet'))
        ) {
            return redirect()->route('checkout.index')->withInput()->with(
                'error',
                'وسيلة الدفع المحددة غير متاحة حاليًا. يرجى اختيار وسيلة أخرى.'
            );
        }

        $user = Auth::user();
        $cart = $this->cartService->dbCart($user);

        if (!$cart || $cart->items->isEmpty()) {
            return redirect()->route('home')->with('error', 'سلة التسوق فارغة.');
        }

        try {
            $order = $this->orderService->createFromCart(
                $user,
                $data,
                $this->pricing->sessionCoupon(),
            );
        } catch (OutOfStockException $e) {
            return redirect()->route('cart.index')->with(
                'error',
                __('المنتج').' '.$e->productName.' '.__('غير متوفر بالكمية المطلوبة حاليًا.')
            );
        }

        if ($order->payment_method === 'cash') {
            $this->orderService->finalize($order);

            return redirect()->route('checkout.success')->with([
                'order_id' => $order->id,
                'payment_method_label' => $order->payment_method_label,
            ]);
        }

        try {
            $intention = $paymobService->createIntention($order);

            $order->update([
                'paymob_intention_id' => $intention['intention_id'] ?: null,
                'paymob_client_secret' => $intention['client_secret'],
                'paymob_checkout_url' => $intention['checkout_url'],
                'payment_payload' => json_encode($intention['payload'], JSON_UNESCAPED_UNICODE),
            ]);

            return redirect()->away($intention['checkout_url']);
        } catch (\Throwable $e) {
            // The order reserved stock and cleared the cart; give
            // both back so the customer can fix payment and retry.
            $this->orderService->releaseReservation($order);

            $order->update([
                'payment_status' => 'failed',
                'payment_payload' => json_encode([
                    'error' => $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE),
            ]);

            return redirect()->route('my.orders')->with('error', $this->paymobErrorMessage($e));
        }
    }

    public function success(): View|RedirectResponse
    {
        if (!session('order_id')) {
            return redirect()->route('home');
        }

        return view('checkout-success');
    }

    /**
     * Kept for PaymobPaymentController (callback + webhook), which
     * calls this after a successful payment. Delegates to
     * OrderService::finalize(), which is idempotent via finalized_at.
     */
    public function finalizeOrder(Order $order): void
    {
        $this->orderService->finalize($order);
    }

    /**
     * Kept for PaymobPaymentController: when a payment is reported
     * failed, the stock reserved at order creation and the cart
     * must be given back.
     */
    public function releaseReservation(Order $order): void
    {
        $this->orderService->releaseReservation($order);
    }

    protected function paymobErrorMessage(\Throwable $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            str_contains($message, 'integration id is missing') => 'وسيلة الدفع المحددة غير متاحة حاليًا. يرجى اختيار وسيلة أخرى.',
            str_contains($message, 'Integration ID/Name does not exist') => 'وسيلة الدفع المحددة غير متاحة حاليًا. يرجى اختيار وسيلة أخرى.',
            str_contains($message, 'public key is missing') => 'خدمة الدفع غير متاحة حاليًا. يرجى المحاولة مرة أخرى لاحقًا.',
            str_contains($message, 'secret key is missing') => 'خدمة الدفع غير متاحة حاليًا. يرجى المحاولة مرة أخرى لاحقًا.',
            str_contains($message, 'unmatched_item_prices') => 'تعذر تجهيز عملية الدفع حاليًا. يرجى المحاولة مرة أخرى.',
            default => 'تعذر بدء عملية الدفع حاليًا. يرجى المحاولة مرة أخرى.',
        };
    }
}
