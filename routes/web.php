<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Password reset link from email (signed, temporary)
Route::get('/password/reset/{token}/{email}', function ($token, $email) {
    return redirect('/login.html?reset=' . urlencode($token) . '&email=' . urlencode($email));
})->name('password.reset')->middleware('signed');
