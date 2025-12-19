<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'seller_id',
        'quantity',
        'price',
        'subtotal',
        'status',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the order this item belongs to
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the product in this order item
     */
    public function product()
    {
        return $this->belongsTo(Vegetable::class, 'product_id');
    }

    /**
     * Get the seller of this product
     */
    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * Convert to array for API response
     */
    public function toApiArray()
    {
        return [
            'id' => $this->id,
            'product' => $this->product ? $this->product->toApiArray() : null,
            'seller' => $this->seller ? [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
                'username' => $this->seller->username,
            ] : null,
            'quantity' => (float) $this->quantity,
            'price' => (float) $this->price,
            'subtotal' => (float) $this->subtotal,
            'status' => $this->status,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
