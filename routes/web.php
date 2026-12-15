<?php

use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\SessionController;
use App\Http\Middleware\RestrictCrmDemo;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('crm.dashboard');
    }

    return view('crm.login');
})->name('login');

Route::get('/crm/login', fn () => redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::post('/crm/login', [SessionController::class, 'store'])->name('crm.login.store');
});

Route::middleware(['auth', RestrictCrmDemo::class])->group(function () {
    Route::view('/dashboard', 'crm.dashboard')->name('crm.dashboard');
    Route::post('/crm/logout', [SessionController::class, 'destroy'])->name('crm.logout');
});

Route::prefix('crm')->middleware(['auth', RestrictCrmDemo::class])->name('crm.')->group(function () {
    Route::get('/', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
});

Route::middleware(['auth', RestrictCrmDemo::class])
    ->prefix('api/crm/v1')
    ->name('crm.api.')
    ->group(function () {
        Route::get('/customers', [CustomerController::class, 'apiIndex'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'apiShow'])->name('customers.show');
    });

