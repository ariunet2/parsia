<?php

namespace App\Http\Controllers\Crm;

use App\Support\ActivityAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PasswordController
{
    public function edit()
    {
        return view('crm.password');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', 'different:current_password',
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72) {
                        $fail('رمز عبور از حداکثر طول مجاز بیشتر است.');
                    }
                }],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($user, $data): void {
            $user->update(['password' => $data['password']]);

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $user->getKey())
                    ->delete();
            }

            ActivityAudit::record('account.password_changed', 'User', $user->getKey());
        });
        $request->session()->regenerate(true);

        return back()->with('status', 'رمز عبور تغییر کرد.');
    }
}
