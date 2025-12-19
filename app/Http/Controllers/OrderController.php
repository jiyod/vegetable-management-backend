<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Vegetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    /**
     * Checkout - Create order from cart
     */
    public function checkout(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'shipping_address' => 'required|string',
            'shipping_city' => 'required|string|max:100',
            'shipping_state' => 'nullable|string|max:100',
            'shipping_postal_code' => 'nullable|string|max:20',
            'shipping_country' => 'nullable|string|max:100',
            'payment_method' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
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
            $user = $request->user();

            // Only customers can checkout
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can place orders'
                    ]
                ], 403);
            }

            // Get cart items
            $cartItems = Cart::where('user_id', $user->id)
                            ->with('product')
                            ->get();

            if ($cartItems->isEmpty()) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Cart is empty'
                    ]
                ], 400);
            }

            // Validate all items are still available
            foreach ($cartItems as $cartItem) {
                $product = $cartItem->product;
                if (!$product || !$product->isAvailable()) {
                    return response()->json([
                        'error' => [
                            'type' => 'BAD_REQUEST',
                            'description' => "Product '{$product->name}' is no longer available"
                        ]
                    ], 400);
                }
                if ($cartItem->quantity > $product->stock_quantity) {
                    return response()->json([
                        'error' => [
                            'type' => 'BAD_REQUEST',
                            'description' => "Insufficient stock for '{$product->name}'"
                        ]
                    ], 400);
                }
            }

            // Calculate total
            $totalAmount = $cartItems->sum(function ($item) {
                return $item->product->price * $item->quantity;
            });

            // Create order in transaction
            DB::beginTransaction();

            try {
                $order = new Order();
                $order->order_number = Order::generateOrderNumber();
                $order->customer_id = $user->id;
                $order->total_amount = $totalAmount;
                $order->status = 'pending';
                $order->shipping_address = $request->shipping_address;
                $order->shipping_city = $request->shipping_city;
                $order->shipping_state = $request->shipping_state;
                $order->shipping_postal_code = $request->shipping_postal_code;
                $order->shipping_country = $request->shipping_country ?? 'Philippines';
                $order->payment_method = $request->payment_method;
                $order->payment_status = 'pending';
                $order->notes = $request->notes;
                $order->save();

                // Create order items and update stock
                foreach ($cartItems as $cartItem) {
                    // Get fresh product instance from database to ensure we have current stock
                    $product = Vegetable::find($cartItem->product_id);
                    
                    if (!$product) {
                        DB::rollBack();
                        return response()->json([
                            'error' => [
                                'type' => 'BAD_REQUEST',
                                'description' => "Product not found"
                            ]
                        ], 400);
                    }
                    
                    $sellerId = $product->created_by;
                    $oldStock = (float) $product->stock_quantity;

                    $orderItem = new OrderItem();
                    $orderItem->order_id = $order->id;
                    $orderItem->product_id = $product->id;
                    $orderItem->seller_id = $sellerId;
                    $orderItem->quantity = $cartItem->quantity;
                    $orderItem->price = $product->price;
                    $orderItem->subtotal = $product->price * $cartItem->quantity;
                    $orderItem->status = 'pending';
                    $orderItem->save();

                    // Update product stock - use fresh instance
                    $quantityOrdered = (float) $cartItem->quantity;
                    $newStock = $oldStock - $quantityOrdered;
                    $newStock = max(0, $newStock); // Ensure stock doesn't go negative
                    
                    // Update using update() method to ensure it saves
                    $updateData = [
                        'stock_quantity' => $newStock
                    ];
                    
                    if ($newStock <= 0) {
                        $updateData['status'] = 'sold_out';
                    }
                    
                    Vegetable::where('id', $product->id)->update($updateData);
                    
                    // Refresh product to get updated values
                    $product->refresh();
                    
                    \Log::info('Stock updated', [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'old_stock' => $oldStock,
                        'quantity_ordered' => $quantityOrdered,
                        'new_stock' => $newStock,
                        'saved_stock' => $product->stock_quantity
                    ]);
                }

                // Clear cart
                Cart::where('user_id', $user->id)->delete();

                DB::commit();

                $order->load(['items.product', 'items.seller']);

                return response()->json([
                    'message' => 'Order placed successfully',
                    'order' => $order->toApiArray()
                ], 201);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            \Log::error('Checkout failed: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to place order: ' . $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * Get all orders for the authenticated customer
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Only customers can view their orders
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can view orders'
                    ]
                ], 403);
            }

            $orders = Order::where('customer_id', $user->id)
                          ->with(['items.product', 'items.seller'])
                          ->orderBy('created_at', 'desc')
                          ->get();

            // Check and update order statuses based on item statuses
            foreach ($orders as $order) {
                $order->updateStatusFromItems();
            }

            return response()->json(
                $orders->map(function ($order) {
                    // Refresh to get updated status
                    $order->refresh();
                    return $order->toApiArray();
                })
            );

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
     * Get order details
     */
    public function show(Request $request, $id)
    {
        try {
            $user = $request->user();

            $order = Order::with(['items.product', 'items.seller', 'customer'])
                         ->find($id);

            if (!$order) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Order not found'
                    ]
                ], 404);
            }

            // Customers can only see their own orders
            if ($user->isCustomer() && $order->customer_id !== $user->id) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'You can only view your own orders'
                    ]
                ], 403);
            }

            // Sellers can see orders containing their products
            if ($user->isSeller()) {
                $hasSellerItems = $order->items->contains('seller_id', $user->id);
                if (!$hasSellerItems) {
                    return response()->json([
                        'error' => [
                            'type' => 'UNAUTHORIZED',
                            'description' => 'This order does not contain your products'
                        ]
                    ], 403);
                }
            }

            // Check and update order status based on item statuses
            $order->updateStatusFromItems();
            $order->refresh();

            return response()->json($order->toApiArray());

        } catch (\Exception $e) {
            \Log::error('Failed to load order: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load order'
                ]
            ], 500);
        }
    }

    /**
     * Get orders for seller (orders containing their products)
     */
    public function sellerOrders(Request $request)
    {
        try {
            $user = $request->user();

            // Only sellers can view their orders
            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can view seller orders'
                    ]
                ], 403);
            }

            // Get order items for this seller
            $orderItems = OrderItem::where('seller_id', $user->id)
                                  ->with(['order.customer', 'product'])
                                  ->orderBy('created_at', 'desc')
                                  ->get();

            // Group by order and format
            $orders = $orderItems->groupBy('order_id')->map(function ($items) use ($user) {
                $order = $items->first()->order;
                
                // Load all items (not just seller's) to check order status
                $order->load(['items.product', 'items.seller', 'customer']);
                
                // Check and update order status based on all item statuses
                $order->updateStatusFromItems();
                $order->refresh();
                
                // Filter to only show seller's items in response
                $sellerItemIds = $items->pluck('id')->toArray();
                $sellerItems = $order->items->filter(function ($item) use ($sellerItemIds) {
                    return in_array($item->id, $sellerItemIds);
                });
                
                // Create a custom array with only seller's items
                $orderData = $order->toArray();
                $orderData['items'] = $sellerItems->map(function ($item) {
                    return $item->toApiArray();
                })->values()->toArray();
                $orderData['customer'] = $order->customer ? [
                    'id' => $order->customer->id,
                    'name' => $order->customer->name,
                    'username' => $order->customer->username,
                ] : null;
                $orderData['total_amount'] = (float) $order->total_amount;
                $orderData['status'] = $order->status; // Include updated status
                $orderData['created_at'] = $order->created_at->toISOString();
                $orderData['updated_at'] = $order->updated_at->toISOString();
                
                return $orderData;
            })->values();

            return response()->json($orders);

        } catch (\Exception $e) {
            \Log::error('Failed to load seller orders: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load seller orders'
                ]
            ], 500);
        }
    }

    /**
     * Update all order items status for a seller in an order
     */
    public function updateOrderItemsStatus(Request $request, $orderId)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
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
            $user = $request->user();

            // Only sellers can update order item status
            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can update order status'
                    ]
                ], 403);
            }

            // Get all order items for this seller in this order
            $orderItems = OrderItem::where('order_id', $orderId)
                                 ->where('seller_id', $user->id)
                                 ->get();

            if ($orderItems->isEmpty()) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'No order items found for this seller in this order'
                    ]
                ], 404);
            }

            // Update all items
            $updatedCount = OrderItem::where('order_id', $orderId)
                                   ->where('seller_id', $user->id)
                                   ->update(['status' => $request->status]);

            // Check if all items in the order are delivered and update order status
            $order = Order::find($orderId);
            $allItems = OrderItem::where('order_id', $orderId)->get();
            $allDelivered = $allItems->every(function ($item) {
                return $item->status === 'delivered';
            });
            
            if ($allDelivered && $order->status !== 'delivered') {
                $order->status = 'delivered';
                $order->save();
                \Log::info('Order status updated to delivered', [
                    'order_id' => $orderId,
                    'all_items_delivered' => true
                ]);
            }

            \Log::info('All order items status updated', [
                'order_id' => $orderId,
                'seller_id' => $user->id,
                'new_status' => $request->status,
                'items_updated' => $updatedCount,
                'order_status_updated' => $allDelivered
            ]);

            // Reload the order with updated items
            $order = Order::with(['items' => function ($query) use ($user) {
                $query->where('seller_id', $user->id);
            }, 'items.product', 'items.seller', 'customer'])->find($orderId);

            return response()->json([
                'message' => "All items in order marked as {$request->status}",
                'items_updated' => $updatedCount,
                'order' => $order ? [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'items' => $order->items->map(function ($item) {
                        return $item->toApiArray();
                    })
                ] : null
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to update order items status: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update order items status'
                ]
            ], 500);
        }
    }

    /**
     * Update order item status (for sellers)
     */
    public function updateOrderItemStatus(Request $request, $orderId, $itemId)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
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
            $user = $request->user();

            // Only sellers can update order item status
            if (!$user->isSeller()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers can update order status'
                    ]
                ], 403);
            }

            $orderItem = OrderItem::where('id', $itemId)
                                 ->where('order_id', $orderId)
                                 ->where('seller_id', $user->id)
                                 ->first();

            if (!$orderItem) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Order item not found or you do not have permission'
                    ]
                ], 404);
            }

            $oldStatus = $orderItem->status;
            $orderItem->status = $request->status;
            $orderItem->save();
            
            // Refresh to get the latest data
            $orderItem->refresh();

            // Check if all items in the order are delivered and update order status
            $order = $orderItem->order;
            $allItems = OrderItem::where('order_id', $orderId)->get();
            $allDelivered = $allItems->every(function ($item) {
                return $item->status === 'delivered';
            });
            
            if ($allDelivered && $order->status !== 'delivered') {
                $order->status = 'delivered';
                $order->save();
                \Log::info('Order status updated to delivered', [
                    'order_id' => $orderId,
                    'all_items_delivered' => true
                ]);
            }

            // Log the update to verify only this item is updated
            \Log::info('Order item status updated', [
                'order_id' => $orderId,
                'item_id' => $itemId,
                'product_id' => $orderItem->product_id,
                'product_name' => $orderItem->product ? $orderItem->product->name : 'Unknown',
                'old_status' => $oldStatus,
                'new_status' => $request->status,
                'seller_id' => $user->id,
                'all_items_in_order' => OrderItem::where('order_id', $orderId)
                    ->get(['id', 'product_id', 'status', 'seller_id'])
                    ->toArray()
            ]);

            $orderItem->load(['product', 'seller', 'order']);

            return response()->json([
                'message' => 'Order item status updated successfully',
                'order_item' => $orderItem->toApiArray()
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to update order status: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update order status'
                ]
            ], 500);
        }
    }
}
