<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierOrderTransmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'order_shipment_id',
        'supplier_id',
        'connector_id',
        'transmission_mode',
        'status',
        'external_order_reference',
        'request_payload',
        'response_payload',
        'notes',
        'transmitted_at',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'transmitted_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderShipment::class, 'order_shipment_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(SupplierConnector::class, 'connector_id');
    }
}
