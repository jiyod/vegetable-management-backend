<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vegetable;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * Get list of approved sellers for customers to browse
     */
    public function sellers(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can browse sellers'
                    ]
                ], 403);
            }

            // Get all approved sellers with their product counts
            $sellers = User::where('role', 'seller')
                          ->where('seller_status', 'approved')
                          ->withCount(['vegetables' => function ($query) {
                              $query->where(function($q) {
                                  $q->where('status', 'active')
                                    ->orWhereNull('status');
                              });
                          }])
                          ->orderBy('name')
                          ->get()
                          ->map(function ($seller) {
                              return [
                                  'id' => $seller->id,
                                  'name' => $seller->name,
                                  'username' => $seller->username,
                                  'email' => $seller->email,
                                  'product_count' => $seller->vegetables_count,
                                  'created_at' => $seller->created_at->toISOString(),
                              ];
                          });

            return response()->json($sellers);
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
     * Get products from a specific seller
     */
    public function sellerProducts(Request $request, $sellerId)
    {
        try {
            $user = $request->user();

            if (!$user->isCustomer()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only customers can view seller products'
                    ]
                ], 403);
            }

            // Verify seller exists and is approved
            $seller = User::where('id', $sellerId)
                         ->where('role', 'seller')
                         ->where('seller_status', 'approved')
                         ->first();

            if (!$seller) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Seller not found or not approved'
                    ]
                ], 404);
            }

            // Get all active products from this seller
            $vegetables = Vegetable::where('created_by', $sellerId)
                                  ->where(function($query) {
                                      $query->where('status', 'active')
                                            ->orWhereNull('status');
                                  })
                                  ->orderBy('created_at', 'desc')
                                  ->get()
                                  ->map(function ($vegetable) {
                                      return $vegetable->toApiArray();
                                  });

            return response()->json([
                'seller' => [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'username' => $seller->username,
                ],
                'products' => $vegetables
            ]);
        } catch (\Exception $e) {
            \Log::error('Failed to load seller products: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load seller products'
                ]
            ], 500);
        }
    }
}

