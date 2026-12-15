<?php

namespace App\Http\Controllers\Crm;

use App\Http\Middleware\RestrictCrmDemo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['login' => $request->input('login', $request->input('email'))]);
        $input = $request->validate([
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $login = Str::lower(trim($input['login']));
        $field = str_contains($login, '@') ? 'email' : 'username';
        $credentials = [$field => $login, 'password' => $input['password']];
        $key = 'crm-login:'.hash('sha256', $login.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'تعداد تلاش‌ها زیاد است. یک دقیقه دیگر دوباره امتحان کنید.',
            ]);
        }

        if (! Auth::attemptWhen($credentials, fn (User $user): bool => $user->hasPermission('crm.access')
            && (! $user->is_demo || RestrictCrmDemo::isLocalRequest($request)))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'login' => 'ورود انجام نشد. نام کاربری یا ایمیل و رمز عبور را بررسی کنید.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->route('crm.dashboard');
    }

   public function destroy(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
{
    \Illuminate\Support\Facades\Auth::logout();

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
}
}
