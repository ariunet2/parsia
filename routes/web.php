<?php

use App\Http\Controllers\Crm\ActivityLogController;
use App\Http\Controllers\Crm\ActivityReportController;
use App\Http\Controllers\Crm\BiPageController;
use App\Http\Controllers\Crm\BiReportController;
use App\Http\Controllers\Crm\CampaignController;
use App\Http\Controllers\Crm\AiInquiryController;
use App\Http\Controllers\Crm\ApiAdministrationController;
use App\Http\Controllers\Crm\CustomerActivityController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\CustomerCatalogController;
use App\Http\Controllers\Crm\CustomerProfileController;
use App\Http\Controllers\Crm\FollowUpNotificationController;
use App\Http\Controllers\Crm\OrganizationSettingsController;
use App\Http\Controllers\Crm\PasswordController;
use App\Http\Controllers\Crm\SalesPipelineController;
use App\Http\Controllers\Crm\SavedReportController;
use App\Http\Controllers\Crm\SessionController;
use App\Http\Controllers\Crm\RoleAdministrationController;
use App\Http\Controllers\Crm\SalesAlertController;
use App\Http\Controllers\Crm\UserAdministrationController;
use App\Http\Controllers\Crm\ReportBuilderController;
use App\Http\Middleware\RequireCrmExecutive;
use App\Http\Middleware\RequireCrmApiEnabled;
use App\Http\Middleware\RestrictCrmDemo;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('crm')->group(function () {
    Route::get('/brand/logo', [OrganizationSettingsController::class, 'logo'])->name('crm.brand.logo');
    
    // Keep retired public report URLs returning 404.
    Route::get('/reports/public/{token}', [ReportBuilderController::class, 'viewPublic'])->name('reports.public');
    
    Route::middleware('guest')->group(function () {
        Route::view('/login', 'crm.login')->name('login');
        Route::post('/login', [SessionController::class, 'store'])->name('crm.login.store');
    });

    Route::middleware(['auth', RestrictCrmDemo::class])->name('crm.')->group(function () {
        Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.edit');
        Route::patch('/account/password', [PasswordController::class, 'update'])->name('password.update');
        Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
        Route::prefix('administration')->name('admin.')->middleware(RequireCrmExecutive::class)->group(function () {
            Route::get('/settings', [OrganizationSettingsController::class, 'index'])->name('settings.index');
            Route::patch('/settings', [OrganizationSettingsController::class, 'update'])->name('settings.update');
            Route::get('/api', [ApiAdministrationController::class, 'index'])->name('api.index');
            Route::patch('/api', [ApiAdministrationController::class, 'update'])->name('api.update');
            Route::patch('/api/almas', [ApiAdministrationController::class, 'updateAlmas'])->name('api.almas.update');
            Route::post('/api/almas/sync', [ApiAdministrationController::class, 'syncAlmas'])->name('api.almas.sync');
            Route::post('/api/almas/commerce/sync', [ApiAdministrationController::class, 'syncAlmasCommerce'])->name('api.almas.commerce.sync');
            Route::get('/users', [UserAdministrationController::class, 'index'])->name('users.index');
            Route::post('/users', [UserAdministrationController::class, 'store'])->name('users.store');
            Route::patch('/users/{user}', [UserAdministrationController::class, 'update'])->name('users.update');
            Route::patch('/users/{user}/disable', [UserAdministrationController::class, 'disable'])->name('users.disable');
            Route::get('/roles', [RoleAdministrationController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleAdministrationController::class, 'store'])->name('roles.store');
            Route::patch('/roles/sales-financial', [RoleAdministrationController::class, 'salesFinancial'])->name('roles.sales-financial');
            Route::patch('/roles/{role}', [RoleAdministrationController::class, 'update'])->name('roles.update');
        });
        Route::get('/pipeline', [SalesPipelineController::class, 'index'])->name('pipeline.index');
        Route::post('/pipeline', [SalesPipelineController::class, 'storePipeline'])->name('pipeline.store');
        Route::post('/pipeline/stages', [SalesPipelineController::class, 'storeStage'])->name('pipeline.stages.store');
        Route::put('/pipeline/stages/order', [SalesPipelineController::class, 'orderStages'])->name('pipeline.stages.order');
        Route::put('/pipeline/stages/{stage}', [SalesPipelineController::class, 'updateStage'])->name('pipeline.stages.update');
        Route::delete('/pipeline/stages/{stage}', [SalesPipelineController::class, 'destroyStage'])->name('pipeline.stages.destroy');
        Route::get('/opportunities', [SalesPipelineController::class, 'opportunities'])->name('opportunities.index');
        Route::post('/opportunities', [SalesPipelineController::class, 'storeOpportunity'])->name('opportunities.store');
        Route::get('/opportunities/{opportunity}', [SalesPipelineController::class, 'showOpportunity'])->name('opportunities.show');
        Route::patch('/opportunities/{opportunity}', [SalesPipelineController::class, 'updateOpportunity'])->name('opportunities.update');
        Route::patch('/opportunities/{opportunity}/move', [SalesPipelineController::class, 'moveOpportunity'])->name('opportunities.move');
        Route::get('/dashboard', [ActivityReportController::class, 'dashboard'])->name('dashboard');
        Route::get('/activity-history', [ActivityLogController::class, 'index'])->name('activity-history.index');
        Route::get('/bi', [ActivityReportController::class, 'performance'])->name('bi.index');
        Route::get('/bi/reports/sales', [BiReportController::class, 'sales'])->name('bi.reports.sales');
        Route::get('/bi/reports/purchase', [BiReportController::class, 'purchase'])->name('bi.reports.purchase');
        Route::get('/bi/reports/customers', [BiReportController::class, 'customers'])->name('bi.reports.customers');
        Route::get('/bi/reports/rfm', [BiReportController::class, 'rfm'])->name('bi.reports.rfm');
        Route::get('/bi/dashboard', [BiReportController::class, 'dashboard'])->name('bi.dashboard');
        Route::get('/bi/agents', [BiReportController::class, 'agents'])->name('bi.agents');
        Route::get('/bi/alerts', [SalesAlertController::class, 'index'])->name('bi.alerts.index');
        Route::post('/bi/alerts/{alert}/convert', [SalesAlertController::class, 'convert'])->name('bi.alerts.convert');
        Route::patch('/bi/alerts/{alert}/dismiss', [SalesAlertController::class, 'dismiss'])->name('bi.alerts.dismiss');
        Route::get('/bi/campaigns', [CampaignController::class, 'index'])->name('bi.campaigns.index');
        Route::post('/bi/campaigns', [CampaignController::class, 'store'])->name('bi.campaigns.store');
        Route::get('/bi/campaigns/{campaign}', [CampaignController::class, 'show'])->name('bi.campaigns.show');
        Route::post('/bi/saved-reports', [SavedReportController::class, 'store'])->name('saved-reports.store');
        Route::get('/bi/saved-reports/shared/{token}', [SavedReportController::class, 'showShared'])->name('saved-reports.shared');
        Route::get('/bi/saved-reports/{savedReport}', [SavedReportController::class, 'show'])->name('saved-reports.show');
        Route::get('/bi/saved-reports/{savedReport}/export', [SavedReportController::class, 'export'])->name('saved-reports.export');
        Route::post('/bi/saved-reports/{savedReport}/share', [SavedReportController::class, 'share'])->name('saved-reports.share');
        Route::post('/bi/saved-reports/{savedReport}/link', [SavedReportController::class, 'createLink'])->name('saved-reports.link.create');
        Route::delete('/bi/saved-reports/{savedReport}/link', [SavedReportController::class, 'revokeLink'])->name('saved-reports.link.revoke');
        Route::get('/bi/saved-reports/{savedReport}/open', [SavedReportController::class, 'open'])->name('saved-reports.open');
        Route::delete('/bi/saved-reports/{savedReport}', [SavedReportController::class, 'destroy'])->name('saved-reports.destroy');
        Route::get('/performance', [ActivityReportController::class, 'performance'])->name('performance.index');
        Route::get('/bi/overview', [BiPageController::class, 'overview'])->name('bi.overview');
        Route::get('/bi/ask', [AiInquiryController::class, 'create'])->name('bi.ask');
        Route::post('/bi/ask', [AiInquiryController::class, 'store'])->name('bi.ask.run');
        Route::post('/bi/ask/save', [AiInquiryController::class, 'save'])->name('bi.ask.save');
        Route::post('/bi/ask/follow-ups', [AiInquiryController::class, 'followUps'])->name('bi.ask.follow-ups');
        Route::get('/bi/sales-view', [BiPageController::class, 'sales'])->name('bi.sales');
        Route::get('/bi/purchase-view', [BiPageController::class, 'purchase'])->name('bi.purchase');
        Route::get('/bi/customers-view', [BiPageController::class, 'customers'])->name('bi.customers');
        Route::get('/bi/rfm-view', [BiPageController::class, 'rfm'])->name('bi.rfm');
        Route::get('/bi/alerts-view', [BiPageController::class, 'alerts'])->name('bi.alerts');
        Route::get('/bi/campaigns-view', [BiPageController::class, 'campaigns'])->name('bi.campaigns');
        Route::get('/bi/campaigns-view/audience', [BiPageController::class, 'campaignAudience'])->name('bi.campaigns.audience');
        Route::get('/bi/campaigns-view/{campaign}', [BiPageController::class, 'campaignShow'])->name('bi.campaigns.view');
        
        // Report Builder Routes
        Route::get('/reports', [ReportBuilderController::class, 'index'])->name('reports.index');
        Route::get('/reports/create', [ReportBuilderController::class, 'create'])->name('reports.create');
        Route::post('/reports', [ReportBuilderController::class, 'store'])->name('reports.store');
        Route::get('/reports/{report}', [ReportBuilderController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/edit', [ReportBuilderController::class, 'edit'])->name('reports.edit');
        Route::patch('/reports/{report}', [ReportBuilderController::class, 'update'])->name('reports.update');
        Route::delete('/reports/{report}', [ReportBuilderController::class, 'destroy'])->name('reports.destroy');
        Route::post('/reports/preview', [ReportBuilderController::class, 'preview'])->name('reports.preview');
        Route::get('/reports/templates/list', [ReportBuilderController::class, 'templates'])->name('reports.templates');
        Route::get('/reports/templates/{key}', [ReportBuilderController::class, 'loadTemplate'])->name('reports.templates.load');
        Route::get('/reports/{report}/export', [ReportBuilderController::class, 'export'])->name('reports.export');
        Route::get('/reports/{report}/drilldown', [ReportBuilderController::class, 'drilldown'])->name('reports.drilldown');
        Route::post('/reports/{report}/share', [ReportBuilderController::class, 'share'])->name('reports.share');
        Route::delete('/reports/{report}/share/{user}', [ReportBuilderController::class, 'revokeShare'])->name('reports.share.revoke');
        Route::post('/reports/{report}/public-link', [ReportBuilderController::class, 'createPublicLink'])->name('reports.public-link');
        Route::get('/reports/fields/{dataSource}', [ReportBuilderController::class, 'getFields'])->name('reports.fields');
        
        Route::get('/notifications', [FollowUpNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/{notification}', [FollowUpNotificationController::class, 'update'])->name('notifications.update');
        Route::get('/', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/interactions', [CustomerActivityController::class, 'interactions'])->name('interactions.index');
        Route::get('/follow-ups', [CustomerActivityController::class, 'followUps'])->name('follow-ups.index');
        Route::get('/customers/create', [CustomerProfileController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerProfileController::class, 'store'])->name('customers.store');
        Route::get('/customers/catalog', [CustomerCatalogController::class, 'index'])->name('customers.catalog.index');
        Route::post('/customers/catalog', [CustomerCatalogController::class, 'store'])->name('customers.catalog.store');
        Route::patch('/customers/catalog/{option}', [CustomerCatalogController::class, 'update'])->name('customers.catalog.update');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [CustomerProfileController::class, 'edit'])->name('customers.edit');
        Route::patch('/customers/{customer}', [CustomerProfileController::class, 'update'])->name('customers.update');
        Route::post('/customers/{customer}/notes', [CustomerProfileController::class, 'storeNote'])->name('customers.notes.store');
        Route::post('/customers/{customer}/interactions', [CustomerActivityController::class, 'storeInteraction'])->name('customers.interactions.store');
        Route::post('/customers/{customer}/follow-ups', [CustomerActivityController::class, 'storeFollowUp'])->name('customers.follow-ups.store');
        Route::patch('/customers/{customer}/follow-ups/{followUp}/complete', [CustomerActivityController::class, 'completeFollowUp'])->name('customers.follow-ups.complete');
    });
});

Route::middleware(['auth', RestrictCrmDemo::class, RequireCrmApiEnabled::class])
    ->prefix('api/crm/v1')
    ->name('crm.api.')
    ->group(function () {
        Route::get('/customers', [CustomerController::class, 'apiIndex'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'apiShow'])->name('customers.show');
    });
