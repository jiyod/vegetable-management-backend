<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    /**
     * Get the user who owns this cart item
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the product in this cart item
     */
    public function product()
    {
        return $this->belongsTo(Vegetable::class, 'product_id');
    }

    /**
     * Convert to array for API response
     */
    public function toApiArray()
    {
        return [
            'id' => $this->id,
            'product' => $this->product ? $this->product->toApiArray() : null,
            'quantity' => (float) $this->quantity,
            'subtotal' => $this->product ? (float)($this->product->price * $this->quantity) : 0,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
