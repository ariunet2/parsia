<?php

use App\Support\UserPhone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['first_name', 'last_name', 'company_name', 'province', 'region'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('mobile', 11)->nullable()->unique();
            $table->text('address')->nullable();
            $table->json('profile')->nullable();
        });

        DB::table('customers')->whereNotNull('phone')->chunkById(500, function ($customers): void {
            foreach ($customers as $customer) {
                $mobile = UserPhone::normalize($customer->phone);
                if (preg_match(UserPhone::PATTERN, $mobile)) {
                    DB::table('customers')->where('id', $customer->id)->update(['mobile' => $mobile]);
                }
            }
        });

        Schema::create('customer_profile_options', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24);
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->string('field_type', 12)->nullable();
            $table->json('choices')->nullable();
            $table->boolean('is_required')->default(false);
            $table->timestamps();
            $table->unique(['kind', 'name']);
        });

        Schema::create('customer_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['customer_id', 'id']);
        });

        foreach ([
            'customer_group' => ['عمده‌فروش', 'خرده‌فروش', 'آجیل‌فروشی', 'فروشگاه زنجیره‌ای', 'سوپرمارکت', 'مشتری سازمانی', 'مصرف‌کننده نهایی'],
            'relationship_status' => ['جدید', 'در حال ارتباط', 'فعال', 'غیرفعال'],
        ] as $kind => $names) {
            foreach ($names as $name) {
                DB::table('customer_profile_options')->insert(['kind' => $kind, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        DB::table('permissions')->insert(['key' => 'crm.customers.catalog.manage']);
        foreach ([
            'crm.customers.catalog.manage' => ['executive', 'sales_manager'],
            'crm.customers.create' => ['sales_agent'],
        ] as $permission => $roles) {
            $permissionId = DB::table('permissions')->where('key', $permission)->value('id');
            foreach (DB::table('roles')->whereIn('key', $roles)->pluck('id') as $roleId) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permission_role')
            ->where('role_id', DB::table('roles')->where('key', 'sales_agent')->value('id'))
            ->where('permission_id', DB::table('permissions')->where('key', 'crm.customers.create')->value('id'))->delete();
        DB::table('permissions')->where('key', 'crm.customers.catalog.manage')->delete();
        Schema::dropIfExists('customer_notes');
        Schema::dropIfExists('customer_profile_options');
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['mobile']);
            $table->dropColumn(['first_name', 'last_name', 'company_name', 'province', 'region', 'mobile', 'address', 'profile']);
        });
    }
};
