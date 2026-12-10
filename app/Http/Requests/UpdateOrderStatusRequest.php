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
     * NOTE: 'delivered' is accepted here (as before) even though the
     * orders.status enum migration only lists
     * pending/processing/shipped/completed/cancelled. That mismatch
     * predates this refactor; do not "fix" it by silently changing
     * the accepted statuses — see the refactor report.
     */
    public function rules(): array
    {
        return [
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
        ];
    }
}
