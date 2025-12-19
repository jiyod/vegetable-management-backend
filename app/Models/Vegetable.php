<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Vegetable extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'price',
        'description',
        'image',
        'created_by',
        'stock_quantity',
        'status',
        'category_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'price' => 'decimal:2',
        'stock_quantity' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user who created this vegetable
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Validation rules for vegetable
     */
    public static function validationRules()
    {
        return [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'description' => 'required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120', // 5MB max
            'stock_quantity' => 'nullable|integer|min:0',
            'status' => 'nullable|in:active,inactive,sold_out',
            'category_id' => 'nullable|exists:categories,id',
        ];
    }

    /**
     * Get vegetables for a specific user
     */
    public static function getByUser($userId)
    {
        return self::where('created_by', $userId)->orderBy('created_at', 'desc')->get();
    }

    /**
     * Find vegetable by ID and user
     */
    public static function findByIdAndUser($id, $userId)
    {
        return self::where('id', $id)->where('created_by', $userId)->first();
    }

    /**
     * Get the image URL
     */
    public function getImageUrlAttribute()
    {
        if ($this->image) {
            $url = Storage::disk('public')->url($this->image);
            
            // If the URL is relative, make it absolute
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                $baseUrl = config('app.url', 'https://vegetable.bytevortexz.com');
                $baseUrl = rtrim($baseUrl, '/');
                $url = $baseUrl . $url;
            }
            
            return $url;
        }
        
        // For default image, also make it absolute if needed
        $defaultUrl = asset('images/default-vegetable.svg');
        if (!filter_var($defaultUrl, FILTER_VALIDATE_URL)) {
            $baseUrl = config('app.url', 'https://vegetable.bytevortexz.com');
            $baseUrl = rtrim($baseUrl, '/');
            $defaultUrl = $baseUrl . $defaultUrl;
        }
        
        return $defaultUrl;
    }

    /**
     * Check if product is available for purchase
     */
    public function isAvailable()
    {
        return $this->status === 'active' && $this->stock_quantity > 0;
    }

    /**
     * Check if product is active
     */
    public function isActive()
    {
        return $this->status === 'active';
    }

    /**
     * Get the seller (user who created this product)
     */
    public function seller()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Convert to array for API response
     */
    public function toApiArray()
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price' => (float) $this->price,
            'description' => $this->description,
            'image' => $this->image_url,
            'stock_quantity' => (float) ($this->stock_quantity ?? 0),
            'status' => $this->status ?? 'active',
            'is_available' => $this->isAvailable(),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
