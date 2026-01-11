<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Frontend telah dihapus. Semua fungsionalitas tersedia melalui API routes.
| Lihat routes/api.php untuk endpoint yang tersedia.
*/

Route::get('/', function () {
    return response()->json([
        'message' => 'SIPANDIK API',
        'version' => '1.0.0',
        'documentation' => 'See /api/* for available endpoints',
    ]);
});
