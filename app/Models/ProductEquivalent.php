<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductEquivalent extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'equivalent_product_id',
        'equivalence_type',
        'reference_code',
        'notes',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function equivalentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'equivalent_product_id');
    }
}
