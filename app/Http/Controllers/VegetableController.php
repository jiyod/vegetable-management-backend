<?php

namespace App\Http\Controllers;

use App\Models\Vegetable;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class VegetableController extends Controller
{
    /**
     * Display a listing of vegetables based on user role
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $vegetables = collect();

            // Customers see all active products from approved sellers only
            // Products with 0 stock are shown but marked as out of stock
            if ($user->isCustomer()) {
                $vegetables = Vegetable::where(function($query) {
                                        $query->where('status', 'active')
                                              ->orWhereNull('status'); // Include products without status set (default to active)
                                      })
                                      ->whereHas('creator', function ($query) {
                                          $query->where('role', 'seller')
                                                ->where('seller_status', 'approved');
                                      })
                                      ->orderBy('created_at', 'desc')
                                      ->get();
            }
            // Sellers see their own products (all statuses) - they can see their products even if not approved
            elseif ($user->isSeller()) {
                $vegetables = Vegetable::where('created_by', $user->id)
                                      ->orderBy('created_at', 'desc')
                                      ->get();
            }
            // Admins see all products from all sellers (including unapproved sellers for management)
            elseif ($user->isAdmin()) {
                $vegetables = Vegetable::with('creator')
                                      ->orderBy('created_at', 'desc')
                                      ->get();
            }
            // Fallback: if role not set, default to seller behavior (backward compatibility)
            else {
                $vegetables = Vegetable::where('created_by', $user->id)
                                      ->orderBy('created_at', 'desc')
                                      ->get();
            }
            
            return response()->json(
                $vegetables->map(function ($vegetable) use ($user) {
                    $data = $vegetable->toApiArray();
                    // Include seller info for admins
                    if ($user->isAdmin() && $vegetable->creator) {
                        $data['seller'] = [
                            'id' => $vegetable->creator->id,
                            'name' => $vegetable->creator->name,
                            'username' => $vegetable->creator->username,
                            'seller_status' => $vegetable->creator->seller_status,
                        ];
                    }
                    // Include created_by for sellers to check ownership
                    if ($user->isSeller() || $user->isAdmin()) {
                        $data['created_by'] = $vegetable->created_by;
                    }
                    return $data;
                })
            );
        } catch (\Exception $e) {
            \Log::error('Failed to load vegetables: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load vegetables'
                ]
            ], 500);
        }
    }

    /**
     * Store a newly created vegetable
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), Vegetable::validationRules());

        if ($validator->fails()) {
            $firstError = $validator->errors()->first();
            $firstField = $validator->errors()->keys()[0] ?? 'unknown';
            
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => ucfirst($firstField) . ': ' . $firstError,
                    'errors' => $validator->errors()->toArray(),
                    'debug' => [
                        'request_all' => $request->all(),
                        'request_input' => $request->input(),
                        'parsed_data' => $data,
                        'has_image' => $request->hasFile('image')
                    ]
                ]
            ], 400);
        }

        try {
            $user = $request->user();
            
            // Only sellers and admins can create products
            if (!$user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers and admins can create products'
                    ]
                ], 403);
            }
            
            // Sellers must be approved before they can add products
            // Check if seller status is not 'approved' (includes pending, rejected, suspended, or null)
            if ($user->isSeller() && $user->seller_status !== 'approved') {
                $statusMessage = $user->seller_status === 'pending' 
                    ? 'Your seller account is pending approval. Please wait for admin approval before adding products.'
                    : 'Your seller account must be approved before you can add products. Please wait for admin approval.';
                
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => $statusMessage
                    ]
                ], 403);
            }

            $vegetable = new Vegetable();
            $vegetable->name = $request->name;
            $vegetable->price = $request->price;
            $vegetable->description = $request->description;
            $vegetable->created_by = $user->id; // Database uses created_by column
            $vegetable->stock_quantity = (float) $request->input('stock_quantity', 0);
            $vegetable->status = $request->input('status', 'active');
            $vegetable->category_id = $request->input('category_id');

            // Handle image upload
            if ($request->hasFile('image')) {
                $imagePath = $this->handleImageUpload($request->file('image'));
                $vegetable->image = $imagePath;
            }

            $vegetable->save();

            return response()->json($vegetable->toApiArray(), 201);

        } catch (\Exception $e) {
            \Log::error('Failed to create vegetable: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to create vegetable: ' . $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * Display the specified vegetable
     */
    public function show(Request $request, $id)
    {
        try {
            $user = $request->user();
            $vegetable = Vegetable::find($id);

            if (!$vegetable) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Vegetable not found'
                    ]
                ], 404);
            }

            // Customers can see active products from approved sellers only, sellers can see their own, admins can see all
            if ($user->isCustomer()) {
                if (!$vegetable->isAvailable()) {
                    return response()->json([
                        'error' => [
                            'type' => 'RESOURCE_NOT_FOUND',
                            'description' => 'Product not available'
                        ]
                    ], 404);
                }
                // Check if seller is approved
                $seller = $vegetable->creator;
                if (!$seller || $seller->role !== 'seller' || $seller->seller_status !== 'approved') {
                    return response()->json([
                        'error' => [
                            'type' => 'RESOURCE_NOT_FOUND',
                            'description' => 'Product not available'
                        ]
                    ], 404);
                }
            } elseif ($user->isSeller()) {
                if ($vegetable->created_by !== $user->id) {
                    return response()->json([
                        'error' => [
                            'type' => 'UNAUTHORIZED',
                            'description' => 'You can only view your own products'
                        ]
                    ], 403);
                }
            }
            // Admins can see everything, no check needed

            return response()->json($vegetable->toApiArray());

        } catch (\Exception $e) {
            \Log::error('Failed to load vegetable: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to load vegetable'
                ]
            ], 500);
        }
    }

    /**
     * Update the specified vegetable
     */
    public function update(Request $request, $id)
    {
        // For PUT requests with FormData, we need to get data differently
        $data = [
            'name' => $request->input('name'),
            'price' => $request->input('price'),
            'description' => $request->input('description'),
        ];
        
        // Debug: Log what we're receiving
        \Log::info('Update vegetable request data:', [
            'all' => $request->all(),
            'input' => $request->input(),
            'data' => $data,
            'has_file' => $request->hasFile('image')
        ]);
        
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'description' => 'required|string',
        ]);
        
        // Validate image separately if present
        if ($request->hasFile('image')) {
            $imageValidator = Validator::make($request->all(), [
                'image' => 'image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            ]);
            if ($imageValidator->fails()) {
                return response()->json([
                    'error' => [
                        'type' => 'VALIDATION_ERROR',
                        'description' => $imageValidator->errors()->first(),
                        'errors' => $imageValidator->errors()->toArray()
                    ]
                ], 400);
            }
        }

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
            $vegetable = Vegetable::find($id);

            if (!$vegetable) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Vegetable not found'
                    ]
                ], 404);
            }

            // Sellers can only update their own products, admins can update any
            if ($user->isSeller() && $vegetable->created_by !== $user->id) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'You can only update your own products'
                    ]
                ], 403);
            }

            if (!$user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers and admins can update products'
                    ]
                ], 403);
            }

            $vegetable->name = $data['name'];
            $vegetable->price = $data['price'];
            $vegetable->description = $data['description'];
            
            // Update new fields if provided
            if ($request->has('stock_quantity')) {
                $vegetable->stock_quantity = (float) $request->input('stock_quantity');
            }
            if ($request->has('status')) {
                $vegetable->status = $request->input('status');
            }
            if ($request->has('category_id')) {
                $vegetable->category_id = $request->input('category_id');
            }

            // Handle image upload
            if ($request->hasFile('image')) {
                // Delete old image if exists
                if ($vegetable->image) {
                    Storage::disk('public')->delete($vegetable->image);
                }
                
                $imagePath = $this->handleImageUpload($request->file('image'));
                $vegetable->image = $imagePath;
            }

            $vegetable->save();

            return response()->json($vegetable->toApiArray());

        } catch (\Exception $e) {
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update vegetable'
                ]
            ], 500);
        }
    }

    /**
     * Remove the specified vegetable
     */
    public function destroy(Request $request, $id)
    {
        try {
            $user = $request->user();
            $vegetable = Vegetable::find($id);

            if (!$vegetable) {
                return response()->json([
                    'error' => [
                        'type' => 'RESOURCE_NOT_FOUND',
                        'description' => 'Vegetable not found'
                    ]
                ], 404);
            }

            // Sellers can only delete their own products, admins can delete any
            if ($user->isSeller() && $vegetable->created_by !== $user->id) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'You can only delete your own products'
                    ]
                ], 403);
            }

            if (!$user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'error' => [
                        'type' => 'UNAUTHORIZED',
                        'description' => 'Only sellers and admins can delete products'
                    ]
                ], 403);
            }

            $vegetableData = $vegetable->toApiArray();

            // Delete image if exists
            if ($vegetable->image) {
                Storage::disk('public')->delete($vegetable->image);
            }

            $vegetable->delete();

            return response()->json([
                'message' => 'Vegetable deleted successfully',
                'vegetable' => $vegetableData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to delete vegetable'
                ]
            ], 500);
        }
    }

    /**
     * Handle image upload
     */
    private function handleImageUpload($file)
    {
        $filename = time() . '-' . uniqid() . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('vegetables', $filename, 'public');
        return $path;
    }
}
