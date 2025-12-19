<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\VegetableController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\SellerController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CustomerController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Public info endpoint - shows Laravel framework information (for verification)
Route::get('/info', function () {
    return response()->json([
        'framework' => 'Laravel',
        'version' => app()->version(),
        'php_version' => PHP_VERSION,
        'server' => 'Hostinger',
        'application' => 'Vegetable Management System',
        'features' => [
            'Laravel Sanctum API Authentication',
            'Eloquent ORM',
            'Laravel Validation',
            'RESTful API',
            'MVC Architecture'
        ],
        'endpoints' => [
            'base_url' => url('/api'),
            'authentication' => '/api/register, /api/login',
            'products' => '/api/vegetables',
            'orders' => '/api/orders',
        ]
    ]);
});

// Test storage file access endpoint - MUST be before CORS OPTIONS catch-all
Route::get('/test-storage', function () {
    $testPath = storage_path('app/public/profiles');
    $files = [];
    
    if (is_dir($testPath)) {
        $allFiles = scandir($testPath);
        $files = array_values(array_filter($allFiles, function($file) {
            return $file !== '.' && $file !== '..';
        }));
        $files = array_slice($files, 0, 10); // Get first 10 files
    }
    
    // Check if a specific file exists
    $testFile = null;
    if (!empty($files)) {
        $testFile = $files[0];
        $testFilePath = $testPath . '/' . $testFile;
        $testFileExists = file_exists($testFilePath);
        $testFileSize = $testFileExists ? filesize($testFilePath) : 0;
    }
    
    return response()->json([
        'storage_path' => storage_path('app/public'),
        'profiles_path' => $testPath,
        'profiles_exists' => is_dir($testPath),
        'profiles_writable' => is_dir($testPath) ? is_writable($testPath) : false,
        'public_storage_link' => public_path('storage'),
        'link_exists' => file_exists(public_path('storage')),
        'link_is_link' => is_link(public_path('storage')),
        'file_count' => is_dir($testPath) ? count($files) : 0,
        'sample_files' => $files,
        'test_file' => $testFile,
        'test_file_exists' => isset($testFileExists) ? $testFileExists : null,
        'test_file_size' => isset($testFileSize) ? $testFileSize : null,
        'base_url' => config('app.url'),
        'storage_url_example' => config('app.url') . '/storage/profiles/' . ($testFile ?? 'test.jpg'),
    ]);
});

// Handle CORS preflight OPTIONS requests (must be after specific routes)
Route::options('/{any}', function (Request $request) {
    // Determine allowed origin
    $origin = $request->header('Origin');
    
    // Allow requests from:
    // 1. GitHub Pages (https://jiyod.github.io) - PRIMARY FRONTEND
    // 2. Cordova mobile apps (no Origin header or null)
    // 3. The backend server itself
    $allowedOrigins = [
        'https://jiyod.github.io',
        'https://jiyod.github.io/',
        config('app.url'),
        rtrim(config('app.url'), '/'),
    ];
    
    // Default: Use specific origin for security (GitHub Pages)
    $allowOrigin = 'https://jiyod.github.io';
    $allowCredentials = 'true';
    
    // Check if origin is in allowed list (for GitHub Pages)
    if ($origin && in_array($origin, $allowedOrigins)) {
        $allowOrigin = $origin;
        $allowCredentials = 'true';
    } 
    // For Cordova apps, Origin might be null, missing, or 'null' string
    elseif (!$origin || $origin === 'null' || $origin === 'file://' || empty($origin)) {
        // This is likely a Cordova app - allow all origins for mobile
        $allowOrigin = '*';
        $allowCredentials = 'false'; // Can't use credentials with wildcard
    }
    
    return response('', 200)
        ->header('Access-Control-Allow-Origin', $allowOrigin)
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS, PATCH')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept, Origin')
        ->header('Access-Control-Allow-Credentials', $allowCredentials)
        ->header('Access-Control-Max-Age', '86400');
})->where('any', '.*');

// Authentication routes (no middleware required)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password/request', [AuthController::class, 'requestPasswordReset']);
Route::post('/forgot-password/reset', [AuthController::class, 'resetPassword']);

// Protected routes (require Sanctum authentication)
Route::middleware('auth:sanctum')->group(function () {
    // Authentication
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/profile/image', [AuthController::class, 'updateProfileImage']);
    
    // Vegetable routes
    Route::apiResource('vegetables', VegetableController::class);
    // Allow POST for updates (with _method=PUT) for better FormData support
    Route::post('/vegetables/{vegetable}', [VegetableController::class, 'update']);
    
    // Cart routes (customer only)
    Route::apiResource('cart', CartController::class)->except(['show']);
    
    // Order routes
    Route::post('/orders/checkout', [OrderController::class, 'checkout']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    
    // Customer routes
    Route::prefix('customer')->group(function () {
        Route::get('/sellers', [CustomerController::class, 'sellers']);
        Route::get('/sellers/{sellerId}/products', [CustomerController::class, 'sellerProducts']);
    });
    
    // Seller routes
    Route::prefix('seller')->group(function () {
        // Dashboard
        Route::get('/dashboard', [SellerController::class, 'dashboard']);
        Route::get('/analytics', [SellerController::class, 'analytics']);
        Route::get('/products', [SellerController::class, 'products']);
        
        // Orders
        Route::get('/orders', [SellerController::class, 'orders']);
        Route::get('/orders/all', [OrderController::class, 'sellerOrders']); // Keep old endpoint for compatibility
        Route::put('/orders/{orderId}/items/status', [OrderController::class, 'updateOrderItemsStatus']); // Update all items in order
        Route::put('/orders/{orderId}/items/{itemId}/status', [OrderController::class, 'updateOrderItemStatus']); // Update single item
    });
    
    // Admin routes
    Route::prefix('admin')->group(function () {
        // Dashboard
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/analytics', [AdminController::class, 'analytics']);
        
        // User management
        Route::get('/users', [AdminController::class, 'users']);
        Route::get('/sellers', [AdminController::class, 'sellers']);
        Route::get('/users/{id}', [AdminController::class, 'getUser']);
        Route::put('/users/{id}/role', [AdminController::class, 'updateUserRole']);
        Route::post('/users/{id}/approve-seller', [AdminController::class, 'approveSeller']);
        Route::post('/users/{id}/reject-seller', [AdminController::class, 'rejectSeller']);
        Route::post('/users/{id}/suspend', [AdminController::class, 'suspendUser']);
        
        // Product management
        Route::get('/products', [AdminController::class, 'products']);
        
        // Order management
        Route::get('/orders', [AdminController::class, 'orders']);
    });
});
