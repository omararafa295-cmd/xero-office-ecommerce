<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules copied unchanged from Admin\OrderController::updateStatus().
     *
     * The orders.status enum used to list 'completed' instead of
     * 'delivered' — fixed by migration
     * 2026_12_10_100002, which makes the enum match the statuses
     * the app actually uses (and removes the dead 'completed').
     */
    public function rules(): array
    {
        return [
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
        ];
    }
}
