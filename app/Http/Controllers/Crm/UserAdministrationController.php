<?php

namespace App\Http\Controllers\Crm;

use App\Models\Role;
use App\Models\User;
use App\Support\ActivityAudit;
use App\Support\UserPhone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserAdministrationController
{
    public function index(Request $request): View
    {
        $this->ensureExecutive($request);

        $searchInput = $request->query('q');
        $search = is_string($searchInput) ? Str::limit(trim($searchInput), 255, '') : '';
        $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $phonePattern = '%'.strtr(UserPhone::normalize($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:all,active,disabled'],
            'role' => ['sometimes', 'nullable', 'integer'],
            'edit' => ['sometimes', 'nullable', 'integer'],
        ]);
        $status = $filters['status'] ?? 'all';
        $roleFilter = $filters['role'] ?? null;

        $users = User::query()
            ->with('roles:id,key,name')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->when($phonePattern !== '%%', fn ($query) => $query
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$phonePattern]))))
            ->when($status === 'active', fn ($query) => $query->whereNull('disabled_at'))
            ->when($status === 'disabled', fn ($query) => $query->whereNotNull('disabled_at'))
            ->when($roleFilter !== null, fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($roleFilter)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();
        $roles = Role::query()->orderBy('name')->get(['id', 'key', 'name']);
        $stats = [
            'total' => User::query()->count(),
            'active' => User::query()->whereNull('disabled_at')->count(),
            'disabled' => User::query()->whereNotNull('disabled_at')->count(),
        ];
        $editUser = isset($filters['edit']) ? User::query()->with('roles:id,key,name')->find($filters['edit']) : null;

        return view('crm.administration.users', compact('users', 'roles', 'search', 'status', 'roleFilter', 'stats', 'editUser'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureExecutive($request);
        $this->normalizeIdentifiers($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.UserPhone::PATTERN, Rule::unique('users', 'phone')],
            'password' => ['required', 'string', 'min:8', 'max:72', $this->validatePasswordBytes(...)],
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);

        $roleIds = array_map('intval', $input['role_ids']);
        $roles = Role::query()->whereKey($roleIds)->get();
        $this->rejectExecutiveAssignment($roles);

        DB::transaction(function () use ($input, $roles): void {
            $user = new User;
            $user->forceFill([
                'name' => trim($input['name']),
                'phone' => $input['phone'],
                'password' => $input['password'],
            ]);
            $user->save();
            $user->roles()->sync($roles->modelKeys());

            ActivityAudit::record('crm.user.created', User::class, $user->id);
        });

        return redirect()->route('crm.admin.users.index')->with('status', 'کاربر ایجاد شد.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureExecutive($request);
        $this->normalizeIdentifiers($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.UserPhone::PATTERN, Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:72', $this->validatePasswordBytes(...)],
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);

        $roleIds = array_map('intval', $input['role_ids']);
        $roles = Role::query()->whereKey($roleIds)->get();

        DB::transaction(function () use ($input, $user, $roles, $roleIds): void {
            $lockedUser = User::query()->with('roles')->lockForUpdate()->findOrFail($user->id);
            $hasExecutiveRole = $lockedUser->roles->contains(fn (Role $role): bool => $role->key === 'executive');

            if ($hasExecutiveRole) {
                $currentRoleIds = $lockedUser->roles->modelKeys();
                sort($currentRoleIds);
                $requestedRoleIds = $roleIds;
                sort($requestedRoleIds);

                if ($requestedRoleIds !== $currentRoleIds) {
                    throw ValidationException::withMessages([
                        'role_ids' => 'نقش مدیرعامل از این پنل قابل تغییر نیست.',
                    ]);
                }
            } else {
                $this->rejectExecutiveAssignment($roles);
            }

            $lockedUser->forceFill([
                'name' => trim($input['name']),
                'phone' => $input['phone'],
            ]);

            if (filled($input['password'] ?? null)) {
                $lockedUser->password = $input['password'];
            }

            $lockedUser->save();

            if (! $hasExecutiveRole) {
                $lockedUser->roles()->sync($roles->modelKeys());
            }

            ActivityAudit::record('crm.user.updated', User::class, $lockedUser->id);
        });

        return redirect()->route('crm.admin.users.index')->with('status', 'اطلاعات کاربر ذخیره شد.');
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $this->ensureExecutive($request);

        DB::transaction(function () use ($user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($lockedUser->roles()->where('key', 'executive')->exists(), 403);

            if ($lockedUser->disabled_at !== null) {
                return;
            }

            $lockedUser->forceFill(['disabled_at' => now()])->save();
            ActivityAudit::record('crm.user.disabled', User::class, $lockedUser->id);
        });

        return redirect()->route('crm.admin.users.index')->with('status', 'کاربر غیرفعال شد.');
    }

    private function ensureExecutive(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->roles()->where('key', 'executive')->exists(), 403);

        return $user;
    }

    private function rejectExecutiveAssignment($roles): void
    {
        if ($roles->contains(fn (Role $role): bool => $role->key === 'executive')) {
            throw ValidationException::withMessages([
                'role_ids' => 'نقش مدیرعامل از این پنل قابل واگذاری نیست.',
            ]);
        }
    }

    private function normalizeIdentifiers(Request $request): void
    {
        if (is_string($phone = $request->input('phone'))) {
            $request->merge(['phone' => UserPhone::normalize($phone)]);
        }
    }

    private function validatePasswordBytes(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && (strlen($value) > 72 || str_contains($value, chr(0)))) {
            $fail('رمز عبور باید حداکثر ۷۲ بایت باشد و نویسهٔ نامعتبر نداشته باشد.');
        }
    }
}
