<?php

use App\Http\Controllers\Auth\SmsLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/login/sms-otp', SmsLoginController::class)->middleware('guest:web');
