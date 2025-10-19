<?php

use Illuminate\Support\Facades\Route;

Route::get('/amocrm/get_token', [App\Http\Controllers\AmoCRMController::class, 'get_token'])->name('amocrm.integrate');

Route::get('/hello', function () {
    return response()->json(['message' => 'hello']);
});
