<?php

use App\Http\Controllers\Auth\AccountEmailVerificationController;
use App\Http\Controllers\Auth\SmsLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/login/sms-otp', SmsLoginController::class)->middleware('guest:web');

Route::get('/email/verify/{id}/{hash}', [AccountEmailVerificationController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:10,1,email-verification-link')->name('verification.verify');
