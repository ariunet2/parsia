<?php

namespace App\Http\Controllers\Crm;

use App\Http\Middleware\RestrictCrmDemo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\UserPhone;
use Illuminate\Validation\ValidationException;

class SessionController
{
    public function store(Request $request): RedirectResponse
    {
        if (is_string($phone = $request->input('phone'))) {
            $request->merge(['phone' => UserPhone::normalize($phone)]);
        }
        $input = $request->validate([
            'phone' => ['required', 'string', 'regex:'.UserPhone::PATTERN],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $login = $input['phone'];
        $credentials = ['phone' => $login, 'password' => $input['password']];
        $key = 'crm-login:'.hash('sha256', $login.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'phone' => 'تعداد تلاش‌ها زیاد است. یک دقیقه دیگر دوباره امتحان کنید.',
            ]);
        }

        if (! Auth::attemptWhen($credentials, fn (User $user): bool => $user->disabled_at === null
            && $user->hasPermission('crm.access')
            && (! $user->is_demo || RestrictCrmDemo::isLocalRequest($request)))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'phone' => 'ورود انجام نشد. شماره همراه و رمز عبور را بررسی کنید.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $destination = $request->user()->can('viewAny', \App\Models\Customer::class)
            ? 'crm.customers.index'
            : 'crm.dashboard';

        return redirect()->intended(route($destination));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
