<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BidController;
use App\Http\Controllers\TenderController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('tenders.index'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::post('/auth/clerk', [AuthController::class, 'clerkLogin'])->name('login.clerk');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/tenders', [TenderController::class, 'index'])->name('tenders.index');
    Route::get('/tenders/create', [TenderController::class, 'create'])->name('tenders.create');
    Route::post('/tenders', [TenderController::class, 'store'])->name('tenders.store');

    Route::get('/tenders/{tender}/room', [TenderController::class, 'room'])->name('tenders.room');
    Route::post('/tenders/{tender}/control', [TenderController::class, 'control'])->name('tenders.control');
    Route::get('/tenders/{tender}/export', [TenderController::class, 'exportCsv'])->name('tenders.export');
    Route::post('/tenders/{tender}/bids', [BidController::class, 'store'])->name('tenders.bids.store');
});
