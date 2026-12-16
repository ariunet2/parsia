<?php

namespace App\Providers;

use App\Models\AccountingSource;
use App\Models\AccountingSyncRun;
use App\Models\Customer;
use App\Models\CustomerAccountingId;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\CustomerNote;
use App\Models\CustomerProfileOption;
use App\Models\Role;
use App\Models\SalesOpportunity;
use App\Models\SalesPipeline;
use App\Models\SalesStage;
use App\Models\SavedReport;
use App\Models\User;
use App\Policies\CustomerActivityPolicy;
use App\Support\ActivityAudit;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Crm\Administration\OrganizationSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(Login::class, static function (Login $event): void {
            ActivityAudit::record('session.login', 'session', null, (int) $event->user->getAuthIdentifier());
        });
        Event::listen(Logout::class, static function (Logout $event): void {
            $actorId = $event->user?->getAuthIdentifier();
            ActivityAudit::record('session.logout', 'session', null, $actorId === null ? null : (int) $actorId);
        });

        $auditedModels = [
            Customer::class,
            User::class,
            Role::class,
            CustomerInteraction::class,
            CustomerNote::class,
            CustomerProfileOption::class,
            CustomerFollowUp::class,
            SalesPipeline::class,
            SalesStage::class,
            SalesOpportunity::class,
            SavedReport::class,
            AccountingSource::class,
            AccountingSyncRun::class,
            CustomerAccountingId::class,
        ];

        foreach ($auditedModels as $modelClass) {
            foreach (['created', 'updated', 'deleted'] as $operation) {
                $modelClass::{$operation}(static function (Model $model) use ($operation): void {
                    ActivityAudit::record(
                        'model.'.$operation,
                        class_basename($model),
                        $model->getKey() === null ? null : (int) $model->getKey(),
                    );
                });
            }
        }

        Gate::policy(CustomerInteraction::class, CustomerActivityPolicy::class);
        Gate::policy(CustomerFollowUp::class, CustomerActivityPolicy::class);
        Gate::define('crm.activity.view', [CustomerActivityPolicy::class, 'view']);
        Gate::define('crm.activity.create', [CustomerActivityPolicy::class, 'create']);
        Gate::define('crm.activity.assign', [CustomerActivityPolicy::class, 'assign']);
    }
}
