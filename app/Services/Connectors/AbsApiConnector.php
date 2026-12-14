<?php

declare(strict_types=1);

namespace App\Services\Connectors;

use App\Models\Product;
use App\Models\SupplierConnector;
use App\Models\SupplierOffer;
use App\Services\AbsApiService;

class AbsApiConnector implements SupplierConnectorInterface
{
    public function driver(): string
    {
        return 'abs_api';
    }

    public function label(): string
    {
        return 'ABS All Brake Systems API v2';
    }

    public function testConnection(SupplierConnector $connector): array
    {
        try {
            $client = AbsApiService::forConnector($connector);
            $payload = $client->getInventoryList(pageSize: 1, page: 1);

            $company = (string) ($payload['company'] ?? 'ABS');
            $total = (int) ($payload['pagination']['total_count'] ?? count($payload['callback'] ?? []));
            $used = $payload['rateLimits']['inventory/list']['used'] ?? null;
            $limit = $payload['rateLimits']['inventory/list']['limit'] ?? null;
            $rateText = ($used !== null && $limit !== null) ? " (Rate limit: {$used}/{$limit})" : '';

            return [
                'ok' => true,
                'message' => "Connected to ABS API v2 as '{$company}'. Catalog reports {$total} article(s).{$rateText}",
                'sample_count' => $total,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function fetchOffers(SupplierConnector $connector): array
    {
        $client = AbsApiService::forConnector($connector);
        $mapping = $connector->field_mapping_json ?? [];
        $language = (string) ($mapping['language'] ?? config('services.abs.language', 'en'));
        $pageSize = max(1, min(200, (int) ($mapping['page_size'] ?? 50)));
        $maxPages = max(1, min(50, (int) ($mapping['max_pages'] ?? 5)));

        // If explicit article numbers are configured or supplier already has linked offers/products, query those directly
        $targetArticles = [];
        if (! empty($mapping['article_numbers']) && is_array($mapping['article_numbers'])) {
            $targetArticles = array_values(array_filter(array_map('strval', $mapping['article_numbers'])));
        } else {
            $existingOfferSkus = SupplierOffer::query()
                ->where('supplier_id', $connector->supplier_id)
                ->whereNotNull('supplier_sku')
                ->pluck('supplier_sku')
                ->all();

            $existingProductParts = Product::query()
                ->where('supplier_id', $connector->supplier_id)
                ->whereNotNull('part_number')
                ->pluck('part_number')
                ->all();

            $targetArticles = array_values(array_unique(array_filter(array_merge($existingOfferSkus, $existingProductParts))));
        }

        $rawItems = [];

        if (! empty($targetArticles)) {
            foreach (array_chunk($targetArticles, 500) as $chunk) {
                $response = $client->getInventoryList(
                    articleNumbers: $chunk,
                    language: $language,
                    pageSize: min(500, count($chunk)),
                    page: 1
                );

                $items = $response['callback'] ?? [];
                if (is_array($items)) {
                    foreach ($items as $item) {
                        if (is_array($item)) {
                            $rawItems[] = $item;
                        }
                    }
                }
            }
        } else {
            $page = 1;
            do {
                $response = $client->getInventoryList(
                    articleNumbers: [],
                    language: $language,
                    pageSize: $pageSize,
                    page: $page
                );

                $items = $response['callback'] ?? [];
                if (is_array($items)) {
                    foreach ($items as $item) {
                        if (is_array($item)) {
                            $rawItems[] = $item;
                        }
                    }
                }

                $hasMore = (bool) ($response['pagination']['has_more'] ?? false);
                $page++;
            } while ($hasMore && $page <= $maxPages);
        }

        return array_values(array_map(function (array $item) use ($mapping) {
            $articleNumber = trim((string) ($item['article_number'] ?? ''));
            $netPrice = isset($item['net_price']) ? (float) $item['net_price'] : 0.0;
            $grossPrice = isset($item['price']) ? (float) $item['price'] : 0.0;
            $purchasePrice = $netPrice > 0 ? $netPrice : $grossPrice;

            return [
                'sku' => $articleNumber,
                'part_number' => $articleNumber,
                'supplier_sku' => $articleNumber,
                'ean_code' => (string) ($item['ean_code'] ?? ''),
                'name' => trim((string) ($item['description'] ?? "ABS Part {$articleNumber}")),
                'purchase_price' => $purchasePrice,
                'currency_code' => strtoupper((string) ($mapping['currency_code'] ?? 'EUR')),
                'stock_quantity' => max(0, (int) ($item['stock'] ?? 0)),
                'sold_by_amount' => max(1, (int) ($item['sold_by_amount'] ?? 1)),
                'preparation_days' => (int) ($mapping['preparation_days'] ?? 1),
                'delivery_days' => (int) ($mapping['delivery_days'] ?? 3),
                'shipping_cost' => (float) ($mapping['shipping_cost'] ?? 0),
                'commercial_discount_percent' => (float) ($mapping['commercial_discount_percent'] ?? 0),
            ];
        }, $rawItems));
    }
}
