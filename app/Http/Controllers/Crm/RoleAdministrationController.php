<?php

namespace App\Http\Controllers\Crm;

use App\Models\Permission;
use App\Models\Role;
use App\Support\ActivityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoleAdministrationController
{
    private const FINANCIAL_PERMISSIONS = [
        'purchase_cost' => 'crm.sales.fields.purchase_cost.view',
        'profit' => 'crm.sales.fields.profit.view',
        'balance' => 'crm.sales.fields.balance.view',
    ];

    public function index(Request $request): View
    {
        $selection = $request->validate([
            'role' => ['sometimes', 'nullable', 'integer'],
            'new' => ['sometimes', 'nullable', 'boolean'],
        ]);
        $roles = Role::query()->with('permissions')->withCount('users')->orderBy('name')->get();
        $creating = (bool) ($selection['new'] ?? false);
        $selectedRole = $creating ? null : ($roles->firstWhere('id', $selection['role'] ?? null) ?? $roles->first());
        $permissions = Permission::query()->orderBy('key')->get()->groupBy(
            fn (Permission $permission): string => match (true) {
                $permission->key === 'crm.access' => 'ماژول',
                str_contains($permission->key, '.fields.') => 'فیلد',
                Str::endsWith($permission->key, ['.all', '.assigned']) => 'محدودهٔ مشتری',
                default => 'عملیات',
            }
        );

        return view('crm.administration.roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'permissionLabels' => trans('permissions', [], 'fa'),
            'salesManager' => $roles->firstWhere('key', 'sales_manager'),
            'selectedRole' => $selectedRole,
            'creating' => $creating || $selectedRole === null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validated($request);

        $createdId = null;
        DB::transaction(function () use ($input, &$createdId): void {
            $role = new Role;
            $role->forceFill(['key' => 'custom_'.Str::uuid(), 'name' => $input['name']])->save();
            $role->permissions()->sync($input['permission_ids'] ?? []);
            ActivityAudit::record('crm.role.created', 'role', $role->id);
            $createdId = $role->id;
        });

        return redirect()->route('crm.admin.roles.index', ['role' => $createdId])->with('status', 'نقش ایجاد شد.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless(str_starts_with($role->key, 'custom_'), 403);
        $input = $this->validated($request);

        DB::transaction(function () use ($role, $input): void {
            $locked = Role::query()->lockForUpdate()->findOrFail($role->id);
            $locked->forceFill(['name' => $input['name']])->save();
            $locked->permissions()->sync($input['permission_ids'] ?? []);
            ActivityAudit::record('crm.role.updated', 'role', $locked->id);
        });

        return redirect()->route('crm.admin.roles.index', ['role' => $role->id])->with('status', 'نقش به‌روزرسانی شد.');
    }

    public function salesFinancial(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'purchase_cost' => ['sometimes', 'boolean'],
            'profit' => ['sometimes', 'boolean'],
            'balance' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($input): void {
            $role = Role::query()->where('key', 'sales_manager')->lockForUpdate()->firstOrFail();
            $ids = Permission::query()->whereIn('key', array_values(self::FINANCIAL_PERMISSIONS))->pluck('id', 'key');

            foreach (self::FINANCIAL_PERMISSIONS as $field => $key) {
                $id = $ids->get($key);
                abort_if($id === null, 503);

                if ($input[$field] ?? false) {
                    $role->permissions()->syncWithoutDetaching([$id]);
                } else {
                    $role->permissions()->detach($id);
                }
            }

            ActivityAudit::record('crm.role.sales_financial_updated', 'role', $role->id);
        });

        return redirect()->route('crm.admin.roles.index')->with('status', 'دسترسی مالی مدیر فروش ذخیره شد.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['required', 'integer', 'distinct', 'exists:permissions,id'],
        ]);
    }
}
