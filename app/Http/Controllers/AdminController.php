<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vegetable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AdminController extends Controller
{
    /**
     * Get admin dashboard summary
     */
    public function dashboard(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can access dashboard'
                    ]
                ], 403);
            }

            // User statistics
            $totalUsers = User::count();
            $customers = User::where('role', 'customer')->count();
            $sellers = User::where('role', 'seller')->count();
            $admins = User::where('role', 'admin')->count();
            $pendingSellers = User::where('role', 'seller')
                                 ->where('seller_status', 'pending')
                                 ->count();

            // Product statistics
            $totalProducts = Vegetable::count();
            $activeProducts = Vegetable::where('status', 'active')
                                      ->where('stock_quantity', '>', 0)
                                      ->count();
            $soldOutProducts = Vegetable::where('status', 'sold_out')->count();

            // Order statistics
            $totalOrders = Order::count();
            $pendingOrders = Order::where('status', 'pending')->count();
            $processingOrders = Order::where('status', 'processing')->count();
            $shippedOrders = Order::where('status', 'shipped')->count();
            $deliveredOrders = Order::where('status', 'delivered')->count();
            $cancelledOrders = Order::where('status', 'cancelled')->count();

            // Revenue statistics
            $totalRevenue = OrderItem::where('status', '!=', 'cancelled')
                                    ->sum('subtotal');
            
            $todayRevenue = OrderItem::where('status', '!=', 'cancelled')
                                    ->whereDate('created_at', today())
                                    ->sum('subtotal');
            
            $thisMonthRevenue = OrderItem::where('status', '!=', 'cancelled')
                                        ->whereMonth('created_at', now()->month)
                                        ->whereYear('created_at', now()->year)
                                        ->sum('subtotal');

            // Recent activity
            $recentOrders = Order::with('customer')
                                ->orderBy('created_at', 'desc')
                                ->limit(5)
                                ->get()
                                ->map(function ($order) {
                                    return [
                                        'id' => $order->id,
                                        'order_number' => $order->order_number,
                                        'customer_name' => $order->customer->name,
                                        'total_amount' => (float) $order->total_amount,
                                        'status' => $order->status,
                                        'created_at' => $order->created_at->toISOString(),
                                    ];
                                });

            $recentSellers = User::where('role', 'seller')
                                ->where('seller_status', 'pending')
                                ->orderBy('created_at', 'desc')
                                ->limit(5)
                                ->get()
                                ->map(function ($seller) {
                                    return [
                                        'id' => $seller->id,
                                        'name' => $seller->name,
                                        'username' => $seller->username,
                                        'email' => $seller->email,
                                        'created_at' => $seller->created_at->toISOString(),
                                    ];
                                });

            return response()->json([
                'summary' => [
                    'users' => [
                        'total' => $totalUsers,
                        'customers' => $customers,
                        'sellers' => $sellers,
                        'admins' => $admins,
                        'pending_sellers' => $pendingSellers,
                    ],
                    'products' => [
                        'total' => $totalProducts,
                        'active' => $activeProducts,
                        'sold_out' => $soldOutProducts,
                    ],
                    'orders' => [
                        'total' => $totalOrders,
                        'pending' => $pendingOrders,
                        'processing' => $processingOrders,
                        'shipped' => $shippedOrders,
                        'delivered' => $deliveredOrders,
                        'cancelled' => $cancelledOrders,
                    ],
                    'revenue' => [
                        'total' => (float) $totalRevenue,
                        'today' => (float) $todayRevenue,
                        'this_month' => (float) $thisMonthRevenue,
                    ],
                ],
                'recent_orders' => $recentOrders,
                'pending_sellers' => $recentSellers,
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load admin dashboard: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load dashboard'
                ]
            ], 500);
        }
    }

    /**
     * Get all users with filtering
     */
    public function users(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can view users'
                    ]
                ], 403);
            }

            $query = User::query();

            // Filter by role
            if ($request->has('role')) {
                $query->where('role', $request->role);
            }

            // Filter by seller status
            if ($request->has('seller_status')) {
                $query->where('seller_status', $request->seller_status);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('username', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $users = $query->orderBy('created_at', 'desc')
                          ->paginate($request->get('per_page', 15));

            $formattedUsers = $users->map(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'seller_status' => $user->seller_status,
                    'email_verified' => (bool) $user->email_verified,
                    'created_at' => $user->created_at->toISOString(),
                ];
            });

            return response()->json([
                'data' => $formattedUsers,
                'pagination' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load users: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load users'
                ]
            ], 500);
        }
    }

    /**
     * Get user details
     */
    public function getUser($id)
    {
        try {
            $admin = request()->user();

            if (!$admin->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can view user details'
                    ]
                ], 403);
            }

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'User not found'
                    ]
                ], 404);
            }

            // Get additional stats based on role
            $stats = [];
            if ($user->isCustomer()) {
                $stats = [
                    'orders_count' => Order::where('customer_id', $user->id)->count(),
                    'cart_items_count' => Cart::where('user_id', $user->id)->count(),
                ];
            } elseif ($user->isSeller()) {
                $stats = [
                    'products_count' => Vegetable::where('created_by', $user->id)->count(),
                    'orders_count' => OrderItem::where('seller_id', $user->id)
                                            ->distinct('order_id')
                                            ->count('order_id'),
                    'total_revenue' => (float) OrderItem::where('seller_id', $user->id)
                                                       ->where('status', '!=', 'cancelled')
                                                       ->sum('subtotal'),
                ];
            }

            return response()->json([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'gmail' => $user->gmail,
                    'role' => $user->role,
                    'seller_status' => $user->seller_status,
                    'email_verified' => (bool) $user->email_verified,
                    'profile_image' => $user->profile_image ? (config('app.url', 'https://vegetable.bytevortexz.com') . '/storage/' . $user->profile_image) : null,
                    'created_at' => $user->created_at->toISOString(),
                    'updated_at' => $user->updated_at->toISOString(),
                ],
                'stats' => $stats,
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load user: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load user'
                ]
            ], 500);
        }
    }

    /**
     * Update user role
     */
    public function updateUserRole(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role' => 'required|in:customer,seller,admin',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first()
                ]
            ], 400);
        }

        try {
            $admin = $request->user();

            if (!$admin->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can update user roles'
                    ]
                ], 403);
            }

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'User not found'
                    ]
                ], 404);
            }

            // Prevent changing own role
            if ($user->id === $admin->id) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'You cannot change your own role'
                    ]
                ], 400);
            }

            $user->role = $request->role;
            
            // If changing to seller, set status to pending
            if ($request->role === 'seller' && !$user->seller_status) {
                $user->seller_status = 'pending';
            } elseif ($request->role !== 'seller') {
                $user->seller_status = null;
            }

            $user->save();

            return response()->json([
                'message' => 'User role updated successfully',
                'user' => [
                    'id' => $user->id,
                    'role' => $user->role,
                    'seller_status' => $user->seller_status,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to update user role: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update user role'
                ]
            ], 500);
        }
    }

    /**
     * Approve seller
     */
    public function approveSeller(Request $request, $id)
    {
        try {
            $admin = $request->user();

            if (!$admin->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can approve sellers'
                    ]
                ], 403);
            }

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'User not found'
                    ]
                ], 404);
            }

            if ($user->role !== 'seller') {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'User is not a seller'
                    ]
                ], 400);
            }

            $user->seller_status = 'approved';
            $user->save();

            return response()->json([
                'message' => 'Seller approved successfully',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'seller_status' => $user->seller_status,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to approve seller: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to approve seller'
                ]
            ], 500);
        }
    }

    /**
     * Reject seller
     */
    public function rejectSeller(Request $request, $id)
    {
        try {
            $admin = $request->user();

            if (!$admin->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can reject sellers'
                    ]
                ], 403);
            }

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'User not found'
                    ]
                ], 404);
            }

            if ($user->role !== 'seller') {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'User is not a seller'
                    ]
                ], 400);
            }

            $user->seller_status = 'rejected';
            $user->save();

            return response()->json([
                'message' => 'Seller rejected successfully',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'seller_status' => $user->seller_status,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to reject seller: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to reject seller'
                ]
            ], 500);
        }
    }

    /**
     * Suspend user
     */
    public function suspendUser(Request $request, $id)
    {
        try {
            $admin = $request->user();

            if (!$admin->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can suspend users'
                    ]
                ], 403);
            }

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'User not found'
                    ]
                ], 404);
            }

            // Prevent suspending yourself
            if ($user->id === $admin->id) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'You cannot suspend yourself'
                    ]
                ], 400);
            }

            // If seller, set status to suspended
            if ($user->isSeller()) {
                $user->seller_status = 'suspended';
            } else {
                // For other roles, we could add a 'suspended' field or use a different approach
                // For now, we'll just mark sellers as suspended
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Can only suspend sellers. Use role update for other users.'
                    ]
                ], 400);
            }

            $user->save();

            return response()->json([
                'message' => 'User suspended successfully',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'seller_status' => $user->seller_status,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to suspend user: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to suspend user'
                ]
            ], 500);
        }
    }

    /**
     * Get all sellers
     */
    public function sellers(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can view sellers'
                    ]
                ], 403);
            }

            $query = User::where('role', 'seller');

            // Filter by seller status
            if ($request->has('seller_status')) {
                $query->where('seller_status', $request->seller_status);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('username', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $sellers = $query->orderBy('created_at', 'desc')
                           ->paginate($request->get('per_page', 15));

            $formattedSellers = $sellers->map(function ($seller) {
                // Get seller stats
                $productsCount = Vegetable::where('created_by', $seller->id)->count();
                $ordersCount = OrderItem::where('seller_id', $seller->id)
                                       ->distinct('order_id')
                                       ->count('order_id');
                $totalRevenue = OrderItem::where('seller_id', $seller->id)
                                       ->where('status', '!=', 'cancelled')
                                       ->sum('subtotal');

                return [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'username' => $seller->username,
                    'email' => $seller->email,
                    'gmail' => $seller->gmail,
                    'seller_status' => $seller->seller_status,
                    'email_verified' => (bool) $seller->email_verified,
                    'profile_image' => $seller->profile_image ? (config('app.url', 'https://vegetable.bytevortexz.com') . '/storage/' . $seller->profile_image) : null,
                    'stats' => [
                        'products_count' => $productsCount,
                        'orders_count' => $ordersCount,
                        'total_revenue' => (float) $totalRevenue,
                    ],
                    'created_at' => $seller->created_at->toISOString(),
                ];
            });

            return response()->json([
                'data' => $formattedSellers,
                'pagination' => [
                    'current_page' => $sellers->currentPage(),
                    'last_page' => $sellers->lastPage(),
                    'per_page' => $sellers->perPage(),
                    'total' => $sellers->total(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load sellers: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load sellers'
                ]
            ], 500);
        }
    }

    /**
     * Get all products (admin view)
     */
    public function products(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can view all products'
                    ]
                ], 403);
            }

            $query = Vegetable::with('creator');

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by seller
            if ($request->has('seller_id')) {
                $query->where('created_by', $request->seller_id);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $products = $query->orderBy('created_at', 'desc')
                             ->paginate($request->get('per_page', 15));

            $formattedProducts = $products->map(function ($product) {
                $productData = $product->toApiArray();
                $productData['seller'] = [
                    'id' => $product->creator->id,
                    'name' => $product->creator->name,
                    'username' => $product->creator->username,
                ];
                return $productData;
            });

            return response()->json([
                'data' => $formattedProducts,
                'pagination' => [
                    'current_page' => $products->currentPage(),
                    'last_page' => $products->lastPage(),
                    'per_page' => $products->perPage(),
                    'total' => $products->total(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load products: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load products'
                ]
            ], 500);
        }
    }

    /**
     * Get all orders (admin view)
     */
    public function orders(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can view all orders'
                    ]
                ], 403);
            }

            $query = Order::with('customer');

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by customer
            if ($request->has('customer_id')) {
                $query->where('customer_id', $request->customer_id);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('order_number', 'like', "%{$search}%")
                      ->orWhereHas('customer', function ($q) use ($search) {
                          $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                      });
                });
            }

            $orders = $query->orderBy('created_at', 'desc')
                           ->paginate($request->get('per_page', 15));

            $formattedOrders = $orders->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer' => [
                        'id' => $order->customer->id,
                        'name' => $order->customer->name,
                        'email' => $order->customer->email,
                    ],
                    'total_amount' => (float) $order->total_amount,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'created_at' => $order->created_at->toISOString(),
                ];
            });

            return response()->json([
                'data' => $formattedOrders,
                'pagination' => [
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load orders: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load orders'
                ]
            ], 500);
        }
    }

    /**
     * Get platform analytics
     */
    public function analytics(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only admins can access analytics'
                    ]
                ], 403);
            }

            // Sales over last 30 days
            $salesData = OrderItem::where('status', '!=', 'cancelled')
                                  ->where('created_at', '>=', now()->subDays(30))
                                  ->select(
                                      DB::raw('DATE(created_at) as date'),
                                      DB::raw('COUNT(DISTINCT order_id) as order_count'),
                                      DB::raw('SUM(subtotal) as revenue'),
                                      DB::raw('SUM(quantity) as items_sold')
                                  )
                                  ->groupBy('date')
                                  ->orderBy('date', 'asc')
                                  ->get()
                                  ->map(function ($item) {
                                      return [
                                          'date' => $item->date,
                                          'order_count' => $item->order_count,
                                          'revenue' => (float) $item->revenue,
                                          'items_sold' => $item->items_sold,
                                      ];
                                  });

            // Top sellers
            $topSellers = OrderItem::where('status', '!=', 'cancelled')
                                  ->select(
                                      'seller_id',
                                      DB::raw('SUM(subtotal) as total_revenue'),
                                      DB::raw('SUM(quantity) as total_items_sold'),
                                      DB::raw('COUNT(DISTINCT order_id) as order_count')
                                  )
                                  ->groupBy('seller_id')
                                  ->orderBy('total_revenue', 'desc')
                                  ->limit(10)
                                  ->get()
                                  ->map(function ($item) {
                                      $seller = User::find($item->seller_id);
                                      return [
                                          'seller_id' => $item->seller_id,
                                          'seller_name' => $seller ? $seller->name : 'Unknown',
                                          'total_revenue' => (float) $item->total_revenue,
                                          'total_items_sold' => $item->total_items_sold,
                                          'order_count' => $item->order_count,
                                      ];
                                  });

            // Top products
            $topProducts = OrderItem::where('status', '!=', 'cancelled')
                                   ->select(
                                       'product_id',
                                       DB::raw('SUM(quantity) as total_quantity'),
                                       DB::raw('SUM(subtotal) as total_revenue'),
                                       DB::raw('COUNT(DISTINCT order_id) as order_count')
                                   )
                                   ->groupBy('product_id')
                                   ->orderBy('total_quantity', 'desc')
                                   ->limit(10)
                                   ->get()
                                   ->map(function ($item) {
                                       $product = Vegetable::find($item->product_id);
                                       return [
                                           'product_id' => $item->product_id,
                                           'product_name' => $product ? $product->name : 'Unknown',
                                           'total_quantity_sold' => $item->total_quantity,
                                           'total_revenue' => (float) $item->total_revenue,
                                           'order_count' => $item->order_count,
                                       ];
                                   });

            // Revenue by status
            $revenueByStatus = OrderItem::select(
                                    'status',
                                    DB::raw('SUM(subtotal) as revenue'),
                                    DB::raw('COUNT(*) as count')
                                )
                                ->groupBy('status')
                                ->get()
                                ->map(function ($item) {
                                    return [
                                        'status' => $item->status,
                                        'revenue' => (float) $item->revenue,
                                        'count' => $item->count,
                                    ];
                                });

            return response()->json([
                'sales_over_time' => $salesData,
                'top_sellers' => $topSellers,
                'top_products' => $topProducts,
                'revenue_by_status' => $revenueByStatus,
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load analytics: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load analytics'
                ]
            ], 500);
        }
    }
}
