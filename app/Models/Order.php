<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    // status, payment_status and qr_token are set by the server only.
    protected $fillable = ['user_id', 'order_type', 'pickup_at', 'payment_method', 'total_amount'];

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'total_amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Cancels the order and puts the items back in stock.
     * Call it inside a DB transaction.
     */
    public function cancelAndRestock(string $paymentStatus = 'failed'): void
    {
        $this->loadMissing('items');

        foreach ($this->items as $item) {
            MenuItem::whereKey($item->menu_item_id)->increment('stock', $item->quantity);
        }

        $this->status         = 'cancelled';
        $this->payment_status = $paymentStatus;
        $this->save();
    }
}