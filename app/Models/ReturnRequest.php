<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ReturnRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'rma_number',
        'order_id',
        'order_item_id',
        'user_id',
        'customer_name',
        'customer_email',
        'country_code',
        'reason',
        'customer_notes',
        'quantity',
        'resolution_type',
        'status',
        'return_address',
        'return_instructions',
        'return_tracking_number',
        'inspection_status',
        'inspection_notes',
        'refund_amount',
        'credit_note_code',
        'exchange_order_id',
        'supplier_id',
        'supplier_claim_status',
        'supplier_claim_notes',
        'authorized_at',
        'inspected_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'refund_amount' => 'decimal:2',
            'authorized_at' => 'datetime',
            'inspected_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReturnRequest $return): void {
            if (empty($return->rma_number)) {
                $return->rma_number = 'RMA-' . date('Ymd') . '-' . strtoupper(Str::random(5));
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function exchangeOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'exchange_order_id');
    }
}
