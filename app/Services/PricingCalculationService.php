<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use App\Models\SupplierOffer;
use Illuminate\Support\Facades\Schema;

class PricingCalculationService
{
    public function __construct(
        protected RegionalPricingService $regionalPricingService
    ) {}

    public function getDefaultMarginPercent(): float
    {
        if (! Schema::hasTable('settings')) {
            return 30.0;
        }

        $raw = Setting::get('supplier_selection_rules');
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        if (is_array($decoded) && isset($decoded['default_margin_percent'])) {
            return max(0.0, min(300.0, (float) $decoded['default_margin_percent']));
        }

        return 30.0;
    }

    /**
     * Calculate automated public selling price breakdown from supplier cost, margin, shipping buffer,
     * and country-specific regional pricing & tax rules.
     *
     * @return array{
     *     landed_cost: float,
     *     shipping_buffer: float,
     *     target_margin_percent: float,
     *     base_selling_price: float,
     *     country_code: string,
     *     regional_margin_percent: float,
     *     country_selling_price: float,
     *     tax_rate_percent: float,
     *     estimated_tax_amount: float,
     *     estimated_gross_price: float
     * }
     */
    public function calculatePublicSellingPrice(
        Product $product,
        ?SupplierOffer $offer = null,
        ?string $countryCode = null
    ): array {
        $activeOffer = $offer ?? $product->selectedSupplierOffer()->first();

        $landedCost = $activeOffer
            ? $activeOffer->effective_landed_cost
            : (float) ($product->cost_price ?: $product->supplier_price ?: 0.0);

        $shippingBuffer = max(0.0, (float) ($product->estimated_shipping_buffer ?? 0.0));
        $targetMargin = $product->target_margin_percent !== null
            ? max(0.0, (float) $product->target_margin_percent)
            : $this->getDefaultMarginPercent();

        $costBasis = $landedCost + $shippingBuffer;
        $baseSellingPrice = $costBasis > 0
            ? round($costBasis * (1 + ($targetMargin / 100)), 2)
            : round((float) $product->base_price, 2);

        $rule = $this->regionalPricingService->resolveRule($countryCode);
        $countrySellingPrice = $this->regionalPricingService->applyRegionalMargin($baseSellingPrice, $rule);
        $taxRate = $rule ? (float) $rule->tax_rate_percent : 5.0;
        $estimatedTax = round($countrySellingPrice * ($taxRate / 100), 2);
        $estimatedGross = round($countrySellingPrice + $estimatedTax, 2);

        return [
            'landed_cost' => round($landedCost, 2),
            'shipping_buffer' => round($shippingBuffer, 2),
            'target_margin_percent' => round($targetMargin, 2),
            'base_selling_price' => $baseSellingPrice,
            'country_code' => $rule?->country_code ?? 'AE',
            'regional_margin_percent' => $rule ? (float) $rule->margin_percent : 0.0,
            'country_selling_price' => $countrySellingPrice,
            'tax_rate_percent' => $taxRate,
            'estimated_tax_amount' => $estimatedTax,
            'estimated_gross_price' => $estimatedGross,
        ];
    }

    /**
     * Recalculate and persist product.base_price when automated pricing is enabled (or forced).
     */
    public function syncProductPublicPrice(Product $product, ?SupplierOffer $offer = null, bool $force = false): ?float
    {
        if (! $force && ! $product->auto_pricing_enabled) {
            return null;
        }

        $calc = $this->calculatePublicSellingPrice($product, $offer);
        if ($calc['base_selling_price'] <= 0) {
            return null;
        }

        $product->base_price = $calc['base_selling_price'];
        $product->save();

        return $calc['base_selling_price'];
    }
}
