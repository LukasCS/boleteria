<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Staff\DoorController;
use App\Http\Controllers\Staff\EventAdminController;
use Illuminate\Support\Facades\Route;

Route::get('/', [EventController::class, 'index'])->name('home');
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
Route::post('/events/{event}/orders', [OrderController::class, 'store'])
    ->middleware('throttle:orders')->name('orders.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
});
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [EventAdminController::class, 'index'])->name('index');
    Route::get('/events/{event}', [EventAdminController::class, 'show'])->name('events.show');
    Route::get('/door/{event}', [DoorController::class, 'show'])->name('door');
    Route::post('/door/{event}/scan', [DoorController::class, 'scan'])->name('door.scan');

    Route::middleware('can:admin')->group(function () {
        Route::get('/new-event', [EventAdminController::class, 'create'])->name('events.create');
        Route::post('/events', [EventAdminController::class, 'store'])->name('events.store');
        Route::post('/tickets/{ticket}/void', [EventAdminController::class, 'void'])->name('tickets.void');
    });
});
