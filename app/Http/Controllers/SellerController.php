<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Vegetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SellerController extends Controller
{
    /**
     * Get seller dashboard summary
     */
    public function dashboard(Request $request)
    {
        try {
            $user = $request->user();

            // Only sellers can access dashboard
            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can access dashboard'
                    ]
                ], 403);
            }

            // Get statistics
            $totalProducts = Vegetable::where('created_by', $user->id)->count();
            $activeProducts = Vegetable::where('created_by', $user->id)
                                      ->where('status', 'active')
                                      ->where('stock_quantity', '>', 0)
                                      ->count();
            $soldOutProducts = Vegetable::where('created_by', $user->id)
                                      ->where('status', 'sold_out')
                                      ->count();

            // Order statistics
            $totalOrders = OrderItem::where('seller_id', $user->id)
                                   ->distinct('order_id')
                                   ->count('order_id');
            
            $pendingOrders = OrderItem::where('seller_id', $user->id)
                                     ->where('status', 'pending')
                                     ->count();
            
            $processingOrders = OrderItem::where('seller_id', $user->id)
                                        ->where('status', 'processing')
                                        ->count();
            
            $shippedOrders = OrderItem::where('seller_id', $user->id)
                                     ->where('status', 'shipped')
                                     ->count();
            
            $deliveredOrders = OrderItem::where('seller_id', $user->id)
                                       ->where('status', 'delivered')
                                       ->count();

            // Revenue statistics
            $totalRevenue = OrderItem::where('seller_id', $user->id)
                                    ->where('status', '!=', 'cancelled')
                                    ->sum('subtotal');
            
            $todayRevenue = OrderItem::where('seller_id', $user->id)
                                    ->where('status', '!=', 'cancelled')
                                    ->whereDate('created_at', today())
                                    ->sum('subtotal');
            
            $thisMonthRevenue = OrderItem::where('seller_id', $user->id)
                                        ->where('status', '!=', 'cancelled')
                                        ->whereMonth('created_at', now()->month)
                                        ->whereYear('created_at', now()->year)
                                        ->sum('subtotal');

            // Recent orders (last 5)
            $recentOrders = OrderItem::where('seller_id', $user->id)
                                    ->with(['order.customer', 'product'])
                                    ->orderBy('created_at', 'desc')
                                    ->limit(5)
                                    ->get()
                                    ->map(function ($item) {
                                        return [
                                            'id' => $item->id,
                                            'order_number' => $item->order->order_number,
                                            'product_name' => $item->product->name,
                                            'quantity' => $item->quantity,
                                            'subtotal' => (float) $item->subtotal,
                                            'status' => $item->status,
                                            'customer_name' => $item->order->customer->name,
                                            'created_at' => $item->created_at->toISOString(),
                                        ];
                                    });

            return response()->json([
                'summary' => [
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
                    ],
                    'revenue' => [
                        'total' => (float) $totalRevenue,
                        'today' => (float) $todayRevenue,
                        'this_month' => (float) $thisMonthRevenue,
                    ],
                ],
                'recent_orders' => $recentOrders,
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load seller dashboard: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load dashboard'
                ]
            ], 500);
        }
    }

    /**
     * Get seller analytics
     */
    public function analytics(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can access analytics'
                    ]
                ], 403);
            }

            // Sales over last 30 days
            $salesData = OrderItem::where('seller_id', $user->id)
                                  ->where('status', '!=', 'cancelled')
                                  ->where('created_at', '>=', now()->subDays(30))
                                  ->select(
                                      DB::raw('DATE(created_at) as date'),
                                      DB::raw('COUNT(*) as order_count'),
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

            // Top selling products
            $topProducts = OrderItem::where('seller_id', $user->id)
                                   ->where('status', '!=', 'cancelled')
                                   ->select(
                                       'product_id',
                                       DB::raw('SUM(quantity) as total_quantity'),
                                       DB::raw('SUM(subtotal) as total_revenue'),
                                       DB::raw('COUNT(*) as order_count')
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
            $revenueByStatus = OrderItem::where('seller_id', $user->id)
                                       ->select(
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
                'top_products' => $topProducts,
                'revenue_by_status' => $revenueByStatus,
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load seller analytics: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load analytics'
                ]
            ], 500);
        }
    }

    /**
     * Get seller products with statistics
     */
    public function products(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can access products'
                    ]
                ], 403);
            }

            $products = Vegetable::where('created_by', $user->id)
                                ->orderBy('created_at', 'desc')
                                ->get()
                                ->map(function ($product) {
                                    // Get sales statistics for this product
                                    $salesStats = OrderItem::where('product_id', $product->id)
                                                          ->where('status', '!=', 'cancelled')
                                                          ->select(
                                                              DB::raw('SUM(quantity) as total_sold'),
                                                              DB::raw('SUM(subtotal) as total_revenue'),
                                                              DB::raw('COUNT(*) as order_count')
                                                          )
                                                          ->first();

                                    $productData = $product->toApiArray();
                                    $productData['sales'] = [
                                        'total_sold' => (int) ($salesStats->total_sold ?? 0),
                                        'total_revenue' => (float) ($salesStats->total_revenue ?? 0),
                                        'order_count' => (int) ($salesStats->order_count ?? 0),
                                    ];
                                    return $productData;
                                });

            return response()->json($products);

        } catch (\Exception $e) {
            \Log::error('Failed to load seller products: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load products'
                ]
            ], 500);
        }
    }

    /**
     * Get seller orders with filtering
     */
    public function orders(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can access orders'
                    ]
                ], 403);
            }

            $query = OrderItem::where('seller_id', $user->id)
                             ->with(['order.customer', 'product']);

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Search by product name or order number
            if ($request->has('search')) {
                $search = $request->search;
                $query->whereHas('product', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                })->orWhereHas('order', function ($q) use ($search) {
                    $q->where('order_number', 'like', "%{$search}%");
                });
            }

            $orderItems = $query->orderBy('created_at', 'desc')
                              ->paginate($request->get('per_page', 15));

            $formattedOrders = $orderItems->map(function ($item) {
                return [
                    'id' => $item->id,
                    'order_id' => $item->order_id,
                    'order_number' => $item->order->order_number,
                    'product' => $item->product->toApiArray(),
                    'quantity' => $item->quantity,
                    'price' => (float) $item->price,
                    'subtotal' => (float) $item->subtotal,
                    'status' => $item->status,
                    'customer' => [
                        'id' => $item->order->customer->id,
                        'name' => $item->order->customer->name,
                        'email' => $item->order->customer->email,
                    ],
                    'created_at' => $item->created_at->toISOString(),
                    'updated_at' => $item->updated_at->toISOString(),
                ];
            });

            return response()->json([
                'data' => $formattedOrders,
                'pagination' => [
                    'current_page' => $orderItems->currentPage(),
                    'last_page' => $orderItems->lastPage(),
                    'per_page' => $orderItems->perPage(),
                    'total' => $orderItems->total(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load seller orders: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load orders'
                ]
            ], 500);
        }
    }
}
