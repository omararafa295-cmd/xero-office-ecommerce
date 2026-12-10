<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules copied unchanged from CheckoutController::store().
     */
    public function rules(): array
    {
        return [
            'phone' => 'required|string|max:20',
            'governorate' => 'required|exists:governorates,id',
            'address' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'payment_method' => 'required|in:cash,card,wallet',
            'wallet_number' => 'nullable|required_if:payment_method,wallet|string|max:20',
        ];
    }
}
