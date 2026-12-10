<?php

namespace App\Providers;

use App\Listeners\MergeGuestCart;
use App\Models\Category;
use App\Models\Favorite;
use App\Services\CartService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        // Move a guest session cart into the DB cart on any login.
        Event::listen(Login::class, MergeGuestCart::class);

        View::composer('*', function ($view) {
            $navCategories = cache()->remember('nav_categories', now()->addMinutes(30), fn () => Category::orderBy('name_en')->get());

            $user = Auth::user();
            $cartCount = app(CartService::class)->count($user);
            $favCount = $user ? Favorite::where('user_id', $user->id)->count() : 0;

            $view->with([
                'navCategories' => $navCategories,
                'cartCount' => $cartCount,
                'favCount' => $favCount,
            ]);
        });
    }
}
