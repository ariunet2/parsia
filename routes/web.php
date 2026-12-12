<?php

use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\SessionController;
use App\Http\Middleware\RestrictCrmDemo;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('crm')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::view('/login', 'crm.login')->name('login');
        Route::post('/login', [SessionController::class, 'store'])->name('crm.login.store');
    });

    Route::middleware(['auth', RestrictCrmDemo::class])->name('crm.')->group(function () {
        Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
        Route::get('/', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });
});

Route::middleware(['auth', RestrictCrmDemo::class])
    ->prefix('api/crm/v1')
    ->name('crm.api.')
    ->group(function () {
        Route::get('/customers', [CustomerController::class, 'apiIndex'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'apiShow'])->name('customers.show');
    });
