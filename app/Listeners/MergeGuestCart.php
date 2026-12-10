<?php

namespace App\Listeners;

use App\Services\CartService;
use Illuminate\Auth\Events\Login;

/**
 * Moves a guest's session cart into their DB cart on every login.
 *
 * Registered in AppServiceProvider::boot() against the Login event,
 * so it covers password login, Google login and registration
 * (all go through Auth::login()/Auth::attempt()), with no changes
 * needed in each controller. Previously a guest cart was simply
 * lost on login — there was no merge anywhere.
 */
class MergeGuestCart
{
    public function __construct(protected CartService $cartService) {}

    public function handle(Login $event): void
    {
        $this->cartService->mergeGuestIntoUser($event->user);
    }
}
