<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;

/**
 * Google OAuth login. Moved unchanged out of the route closures in
 * routes/web.php so the route file only declares routes.
 */
class GoogleAuthController extends Controller
{
    // توجيه العميل لجوجل
    public function login(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    // استقبال بيانات العميل من جوجل بعد ما يوافق
    public function callback(): RedirectResponse
    {
        $googleUser = Socialite::driver('google')->stateless()->user();

        // هل العميل ده متسجل قبل كده؟ لو لأ، اعمله حساب جديد
        $user = User::updateOrCreate(
            ['email' => $googleUser->email],
            [
                'name' => $googleUser->name,
                'google_id' => $googleUser->id,
                'password' => Hash::make(uniqid()), // بنعمل باسورد عشوائي عشان الداتا بيز
            ]
        );

        Auth::login($user);

        return redirect()->route('home')->with('success', 'تم تسجيل الدخول بنجاح!');
    }
}
