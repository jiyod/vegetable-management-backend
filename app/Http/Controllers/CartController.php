<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Vegetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    /**
     * Get all cart items for the authenticated user
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Only customers can view cart
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can view cart'
                    ]
                ], 403);
            }

            $cartItems = Cart::where('user_id', $user->id)
                            ->with('product')
                            ->orderBy('created_at', 'desc')
                            ->get();

            $total = $cartItems->sum(function ($item) {
                return $item->product ? ($item->product->price * $item->quantity) : 0;
            });

            return response()->json([
                'items' => $cartItems->map(function ($item) {
                    return $item->toApiArray();
                }),
                'total' => (float) $total,
                'item_count' => $cartItems->count()
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to load cart: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load cart'
                ]
            ], 500);
        }
    }

    /**
     * Add product to cart
     */
    public function store(Request $request)
    {
        // Log incoming request for debugging
        \Log::info('Cart add request:', [
            'product_id' => $request->product_id,
            'quantity' => $request->quantity,
            'all_data' => $request->all()
        ]);
        
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer|exists:vegetables,id',
            'quantity' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            \Log::error('Cart validation failed:', $validator->errors()->all());
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first(),
                    'errors' => $validator->errors()->toArray()
                ]
            ], 400);
        }

        try {
            $user = $request->user();

            // Only customers can add to cart
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can add items to cart'
                    ]
                ], 403);
            }

            $product = Vegetable::find($request->product_id);

            // Check if product is available
            if (!$product || !$product->isAvailable()) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Product is not available'
                    ]
                ], 400);
            }

            // Check if quantity exceeds stock
            if ($request->quantity > $product->stock_quantity) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Requested quantity exceeds available stock'
                    ]
                ], 400);
            }

            // Check if item already exists in cart
            $existingCartItem = Cart::where('user_id', $user->id)
                                   ->where('product_id', $request->product_id)
                                   ->first();

            if ($existingCartItem) {
                // Update quantity (but don't exceed stock)
                $newQuantity = $existingCartItem->quantity + $request->quantity;
                if ($newQuantity > $product->stock_quantity) {
                    return response()->json([
                        'error' => [
                            'type' => 'BAD_REQUEST',
                            'description' => 'Total quantity would exceed available stock'
                        ]
                    ], 400);
                }
                $existingCartItem->quantity = $newQuantity;
                $existingCartItem->save();

                return response()->json($existingCartItem->toApiArray());
            }

            // Create new cart item
            $cartItem = new Cart();
            $cartItem->user_id = $user->id;
            $cartItem->product_id = $request->product_id;
            $cartItem->quantity = $request->quantity;
            $cartItem->save();

            $cartItem->load('product');

            return response()->json($cartItem->toApiArray(), 201);

        } catch (\Exception $e) {
            \Log::error('Failed to add to cart: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to add item to cart'
                ]
            ], 500);
        }
    }

    /**
     * Update cart item quantity
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'quantity' => 'required|numeric|min:0.01',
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

            // Only customers can update cart
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can update cart'
                    ]
                ], 403);
            }

            $cartItem = Cart::where('id', $id)
                           ->where('user_id', $user->id)
                           ->first();

            if (!$cartItem) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Cart item not found'
                    ]
                ], 404);
            }

            $cartItem->load('product');
            $product = $cartItem->product;

            // Check if product is still available
            if (!$product || !$product->isAvailable()) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Product is no longer available'
                    ]
                ], 400);
            }

            // Check if quantity exceeds stock
            if ($request->quantity > $product->stock_quantity) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Quantity exceeds available stock'
                    ]
                ], 400);
            }

            $cartItem->quantity = $request->quantity;
            $cartItem->save();

            return response()->json($cartItem->toApiArray());

        } catch (\Exception $e) {
            \Log::error('Failed to update cart: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update cart item'
                ]
            ], 500);
        }
    }

    /**
     * Remove item from cart
     */
    public function destroy(Request $request, $id)
    {
        try {
            $user = $request->user();

            // Only customers can remove from cart
            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can remove items from cart'
                    ]
                ], 403);
            }

            $cartItem = Cart::where('id', $id)
                           ->where('user_id', $user->id)
                           ->first();

            if (!$cartItem) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Cart item not found'
                    ]
                ], 404);
            }

            $cartItemData = $cartItem->toApiArray();
            $cartItem->delete();

            return response()->json([
                'message' => 'Item removed from cart',
                'item' => $cartItemData
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to remove from cart: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to remove item from cart'
                ]
            ], 500);
        }
    }
}
