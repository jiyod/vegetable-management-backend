<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'customer_id',
        'total_amount',
        'status',
        'shipping_address',
        'shipping_city',
        'shipping_state',
        'shipping_postal_code',
        'shipping_country',
        'payment_method',
        'payment_status',
        'notes',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Generate unique order number
     */
    public static function generateOrderNumber()
    {
        do {
            $orderNumber = 'ORD-' . strtoupper(Str::random(8)) . '-' . date('Ymd');
        } while (self::where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }

    /**
     * Get the customer who placed this order
     */
    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Get all items in this order
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Check and update order status based on item statuses
     */
    public function updateStatusFromItems()
    {
        $allItems = $this->items;
        
        if ($allItems->isEmpty()) {
            return;
        }
        
        // Check if all items are delivered
        $allDelivered = $allItems->every(function ($item) {
            return $item->status === 'delivered';
        });
        
        // Check if all items are cancelled
        $allCancelled = $allItems->every(function ($item) {
            return $item->status === 'cancelled';
        });
        
        // Check if any items are processing or shipped
        $hasProcessing = $allItems->contains(function ($item) {
            return in_array($item->status, ['processing', 'shipped']);
        });
        
        // Update order status based on item statuses
        if ($allDelivered && $this->status !== 'delivered') {
            $this->status = 'delivered';
            $this->save();
        } elseif ($allCancelled && $this->status !== 'cancelled') {
            $this->status = 'cancelled';
            $this->save();
        } elseif ($hasProcessing && $this->status === 'pending') {
            $this->status = 'processing';
            $this->save();
        }
    }

    /**
     * Convert to array for API response
     */
    public function toApiArray()
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'total_amount' => (float) $this->total_amount,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'shipping_address' => $this->shipping_address,
            'shipping_city' => $this->shipping_city,
            'shipping_state' => $this->shipping_state,
            'shipping_postal_code' => $this->shipping_postal_code,
            'shipping_country' => $this->shipping_country,
            'items' => $this->items->map(function ($item) {
                return $item->toApiArray();
            }),
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'username' => $this->customer->username,
            ] : null,
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
