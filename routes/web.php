<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\StorageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Home route - serve Laravel welcome page to verify Laravel framework
Route::get('/', function () {
    return view('welcome-laravel');
});

// Application route - serve the main application
Route::get('/app', function () {
    return view('welcome');
});

// Email verification route
Route::get('/verify-email', [AuthController::class, 'verifyEmail']);

// Serve static assets
Route::get('/images/{filename}', function ($filename) {
    $path = public_path('images/' . $filename);
    if (file_exists($path)) {
        return response()->file($path);
    }
    abort(404);
});

Route::get('/uploads/{filename}', function ($filename) {
    $path = storage_path('app/public/uploads/' . $filename);
    if (file_exists($path)) {
        return response()->file($path);
    }
    abort(404);
});

// Serve storage files (profiles, vegetables, etc.)
// This route ensures files are accessible even if symbolic link doesn't exist
// Using controller for better organization and to ensure it's processed by Laravel
Route::get('/storage/{path}', [StorageController::class, 'serve'])
    ->where('path', '.*')
    ->name('storage.serve');

// Test route to verify storage routing is working
Route::get('/storage-test', function() {
    return response()->json([
        'message' => 'Storage route is working!',
        'timestamp' => now()->toIso8601String(),
        'storage_path' => storage_path('app/public'),
        'profiles_path' => storage_path('app/public/profiles'),
        'profiles_exists' => is_dir(storage_path('app/public/profiles')),
    ]);
});

// Handle OPTIONS requests for CORS preflight
Route::options('/storage/{path}', function () {
    return response('', 200)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'GET, HEAD, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type')
        ->header('Access-Control-Max-Age', '86400');
})->where('path', '.*');
