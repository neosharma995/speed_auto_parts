<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'brand_id',
        'category_id',
        'tax_class_id',
        'supplier_id',
        'name',
        'slug',
        'sku',
        'part_number',
        'short_description',
        'description',
        'translations',
        'technical_specifications',
        'main_image',
        'gallery_images',
        'product_type',
        'base_price',
        'sale_price',
        'cost_price',
        'supplier_price',
        'auto_pricing_enabled',
        'target_margin_percent',
        'estimated_shipping_buffer',
        'stock_quantity',
        'supplier_stock',
        'warehouse_stock',
        'stock_status',
        'fulfillment_model',
        'weight',
        'weight_unit',
        'dimensions',
        'is_featured',
        'is_best_seller',
        'is_new_arrival',
        'status',
        'seo_title',
        'seo_description',
        'rating',
        'rating_count',
    ];

    protected $casts = [
        'translations' => 'array',
        'gallery_images' => 'array',
        'dimensions' => 'array',
        'base_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'supplier_price' => 'decimal:2',
        'auto_pricing_enabled' => 'boolean',
        'target_margin_percent' => 'decimal:2',
        'estimated_shipping_buffer' => 'decimal:2',
        'stock_quantity' => 'integer',
        'supplier_stock' => 'integer',
        'warehouse_stock' => 'integer',
        'weight' => 'decimal:2',
        'is_featured' => 'boolean',
        'is_best_seller' => 'boolean',
        'is_new_arrival' => 'boolean',
        'rating' => 'decimal:2',
        'rating_count' => 'integer',
    ];

    protected $appends = [
        'effective_price',
        'discount_percentage',
        'is_in_stock',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $product): void {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function taxClass(): BelongsTo
    {
        return $this->belongsTo(TaxClass::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function stockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class);
    }

    public function supplierOffers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    public function selectedSupplierOffer(): HasOne
    {
        return $this->hasOne(SupplierOffer::class)->where('is_selected', true);
    }

    public function equivalentLinks(): HasMany
    {
        return $this->hasMany(ProductEquivalent::class, 'product_id');
    }

    public function equivalentProducts(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'product_equivalents',
            'product_id',
            'equivalent_product_id'
        )->withPivot(['equivalence_type', 'reference_code', 'notes'])->withTimestamps();
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class);
    }

    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(ProductAttribute::class, 'product_attribute_product', 'product_id', 'attribute_id');
    }

    public function productVehicles(): HasMany
    {
        return $this->hasMany(ProductVehicle::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->where('is_approved', true);
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeBestSeller($query)
    {
        return $query->where('is_best_seller', true);
    }

    public function scopeNewArrival($query)
    {
        return $query->where('is_new_arrival', true);
    }

    public function scopeCompatibleWith($query, int $vehicleId)
    {
        return $query->whereHas('productVehicles', function ($q) use ($vehicleId) {
            $q->where('vehicle_id', $vehicleId);
        });
    }

    protected function effectivePrice(): Attribute
    {
        return Attribute::make(
            get: fn () => ($this->sale_price !== null && $this->sale_price > 0 && $this->sale_price < $this->base_price)
                ? (float) $this->sale_price
                : (float) $this->base_price
        );
    }

    protected function discountPercentage(): Attribute
    {
        return Attribute::make(
            get: function (): int {
                $regular = (float) $this->base_price;
                $selling = (float) $this->sale_price;

                if ($regular > 0 && $selling > 0 && $regular > $selling) {
                    return (int) round((($regular - $selling) / $regular) * 100);
                }

                return 0;
            }
        );
    }

    protected function isInStock(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                $model = $this->fulfillment_model ?: 'hybrid';

                $hasInternalStock = $this->product_type === 'variable'
                    ? $this->variations()->where('stock_status', 'in_stock')->where('stock_quantity', '>', 0)->exists()
                    : ($this->stock_status === 'in_stock' && $this->stock_quantity > 0);

                if ($model === 'warehouse') {
                    return $hasInternalStock;
                }

                if ($model === 'hybrid' && $hasInternalStock) {
                    return true;
                }

                // supplier_dropship or hybrid fallback: check active supplier offers with stock
                return $this->supplierOffers()
                    ->where('is_active', true)
                    ->where('stock_quantity', '>', 0)
                    ->exists();
            }
        );
    }

    /**
     * Resolve whether an order item should be fulfilled from internal warehouse stock
     * or routed via direct supplier dropship based on fulfillment_model and stock availability.
     *
     * @return array{
     *     fulfillment_model: string,
     *     fulfilled_by_supplier_id: ?int,
     *     supplier_offer_id: ?int,
     *     supplier_fulfillment_status: string
     * }
     */
    public function resolveFulfillmentSource(int $quantity = 1, ?int $variationId = null): array
    {
        $model = $this->fulfillment_model ?: 'hybrid';

        $internalAvailable = $variationId
            ? (int) ($this->variations()->where('id', $variationId)->value('stock_quantity') ?? 0)
            : (int) $this->stock_quantity;

        $useSupplierDropship = false;
        if ($model === 'supplier_dropship') {
            $useSupplierDropship = true;
        } elseif ($model === 'hybrid' && $internalAvailable < $quantity) {
            $useSupplierDropship = true;
        }

        if ($useSupplierDropship) {
            $offer = $this->supplierOffers()
                ->where('is_active', true)
                ->where('stock_quantity', '>=', $quantity)
                ->orderByDesc('is_selected')
                ->orderByDesc('calculated_score')
                ->first();

            if (! $offer) {
                $offer = $this->supplierOffers()
                    ->where('is_active', true)
                    ->where('stock_quantity', '>', 0)
                    ->orderByDesc('is_selected')
                    ->orderByDesc('calculated_score')
                    ->first();
            }

            if ($offer) {
                return [
                    'fulfillment_model' => 'supplier_dropship',
                    'fulfilled_by_supplier_id' => (int) $offer->supplier_id,
                    'supplier_offer_id' => (int) $offer->id,
                    'supplier_fulfillment_status' => 'pending_dispatch',
                ];
            }
        }

        return [
            'fulfillment_model' => 'warehouse',
            'fulfilled_by_supplier_id' => null,
            'supplier_offer_id' => null,
            'supplier_fulfillment_status' => 'not_applicable',
        ];
    }
}
