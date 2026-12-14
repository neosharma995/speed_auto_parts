<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SupplierConnector;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client for ABS All Brake Systems bv API v2.
 *
 * Dev:  https://api.abs-bv.com/v2-dev
 * Prod: https://api.abs-bv.com/v2
 */
class AbsApiService
{
    protected string $baseUrl;

    protected string $token;

    protected string $defaultLanguage;

    protected int $timeout;

    public function __construct(
        ?string $baseUrl = null,
        ?string $token = null,
        ?string $defaultLanguage = null,
        ?int $timeout = null
    ) {
        $env = (string) config('services.abs.env', 'dev');
        $configuredUrl = $env === 'prod' || $env === 'production'
            ? (string) config('services.abs.prod_url', 'https://api.abs-bv.com/v2')
            : (string) config('services.abs.dev_url', 'https://api.abs-bv.com/v2-dev');

        $this->baseUrl = rtrim($baseUrl ?: $configuredUrl, '/');
        $this->token = trim((string) ($token ?? config('services.abs.token', '')));
        $this->defaultLanguage = (string) ($defaultLanguage ?: config('services.abs.language', 'en'));
        $this->timeout = $timeout ?: (int) config('services.abs.timeout', 20);
    }

    /**
     * Create an instance configured from a SupplierConnector record, falling back to config/services.php.
     */
    public static function forConnector(SupplierConnector $connector): self
    {
        $creds = $connector->decodedCredentials();
        $token = (string) ($creds['token'] ?? $creds['api_key'] ?? config('services.abs.token', ''));
        $baseUrl = ! empty($connector->endpoint_url) ? (string) $connector->endpoint_url : null;
        $language = isset($connector->field_mapping_json['language'])
            ? (string) $connector->field_mapping_json['language']
            : null;

        return new self(
            baseUrl: $baseUrl,
            token: $token,
            defaultLanguage: $language
        );
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * GET inventory/article
     * Retrieve article information (stock, EAN, description, sold_by_amount, price, net_price).
     *
     * @return array<string, mixed>
     */
    public function getArticle(string $articleNumber, ?string $language = null): array
    {
        return $this->request('GET', 'inventory/article', [
            'article_number' => trim($articleNumber),
            'language' => $language ?: $this->defaultLanguage,
        ]);
    }

    /**
     * GET / POST inventory/list
     * Retrieve article information for a set of articles (up to 1000).
     * Automatically uses POST with article_numbers in body when more than 200 articles are requested.
     *
     * @param  array<int, string>  $articleNumbers
     * @return array<string, mixed>
     */
    public function getInventoryList(
        array $articleNumbers = [],
        ?string $language = null,
        ?int $pageSize = 50,
        ?int $page = 1
    ): array {
        $cleanNumbers = array_values(array_filter(array_map(
            fn ($n) => trim((string) $n),
            $articleNumbers
        ), fn ($n) => $n !== ''));

        if (count($cleanNumbers) > 1000) {
            throw new RuntimeException('ABS inventory/list supports a maximum of 1000 article numbers per request.');
        }

        $query = array_filter([
            'language' => $language ?: $this->defaultLanguage,
            'page_size' => $pageSize,
            'page' => $page,
        ], fn ($v) => $v !== null && $v !== '');

        if (count($cleanNumbers) > 200) {
            return $this->request('POST', 'inventory/list', $query, [
                'article_numbers' => $cleanNumbers,
            ]);
        }

        if (! empty($cleanNumbers)) {
            $query['article_numbers'] = $cleanNumbers;
        }

        return $this->request('GET', 'inventory/list', $query);
    }

    /**
     * POST order/create
     * Create an order in ABS.
     *
     * @param  array<int, array{article_number: string|int, quantity: int}>  $products
     * @param  array<string, mixed>  $delivery
     * @return array<string, mixed>
     */
    public function createOrder(
        array $products,
        array $delivery,
        ?string $reference = null,
        ?string $emailAddress = null
    ): array {
        if (empty($products)) {
            throw new RuntimeException('At least one product is required to create an ABS order.');
        }

        $body = [
            'products' => array_values($products),
            'delivery' => $delivery,
        ];

        if ($reference !== null && $reference !== '') {
            $body['reference'] = $reference;
        }

        if ($emailAddress !== null && $emailAddress !== '') {
            $body['email_address'] = $emailAddress;
        }

        return $this->request('POST', 'order/create', [], $body);
    }

    /**
     * GET order/list
     * Retrieve a list of orders (filterable by order_number, order_id, order_reference, order_references, page_size, page).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getOrders(array $filters = []): array
    {
        $allowed = ['order_number', 'order_id', 'order_reference', 'order_references', 'page_size', 'page'];
        $query = array_intersect_key($filters, array_flip($allowed));

        return $this->request('GET', 'order/list', $query);
    }

    /**
     * POST address/create
     * Create a delivery address in ABS.
     *
     * @param  array{company_name: string, address: string, zipcode: string, city: string, country: string}  $address
     * @return array<string, mixed>
     */
    public function createAddress(array $address): array
    {
        return $this->request('POST', 'address/create', [], [
            'company_name' => $address['company_name'],
            'address' => $address['address'],
            'zipcode' => $address['zipcode'],
            'city' => $address['city'],
            'country' => $address['country'],
        ]);
    }

    /**
     * GET address/list
     * Retrieve all available delivery addresses.
     *
     * @return array<string, mixed>
     */
    public function getAddresses(): array
    {
        return $this->request('GET', 'address/list');
    }

    /**
     * GET packingslip/list
     * Retrieve packing slips, containers, weights, and track & trace data.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPackingSlips(array $filters = []): array
    {
        $allowed = [
            'order_number',
            'order_id',
            'order_reference',
            'order_references',
            'order_date',
            'packing_slip',
            'page_size',
            'page',
        ];
        $query = array_intersect_key($filters, array_flip($allowed));

        return $this->request('GET', 'packingslip/list', $query);
    }

    /**
     * Execute an authenticated request against the ABS API v2.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function request(string $method, string $endpoint, array $query = [], array $body = []): array
    {
        if ($this->token === '') {
            throw new RuntimeException('ABS API token is missing. Configure ABS_API_TOKEN in .env or in the supplier connector.');
        }

        $url = $this->baseUrl . '/' . ltrim($endpoint, '/');
        $query = array_merge(['token' => $this->token], $query);

        $client = Http::timeout($this->timeout)->acceptJson();

        /** @var Response $response */
        if (strtoupper($method) === 'POST') {
            $fullUrl = $url . '?' . http_build_query($query);
            $response = $client->asJson()->post($fullUrl, $body);
        } else {
            $response = $client->get($url, $query);
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            if (! $response->successful()) {
                throw new RuntimeException("ABS API returned HTTP {$response->status()} on {$endpoint}.");
            }

            throw new RuntimeException("ABS API returned an invalid JSON response on {$endpoint}.");
        }

        if (! $response->successful() || (($payload['status'] ?? null) !== 'ok')) {
            $errors = $payload['errors'] ?? $payload['message'] ?? null;
            $detail = is_array($errors) ? implode('; ', array_map('strval', $errors)) : (string) $errors;
            $detail = $detail !== '' ? $detail : "HTTP {$response->status()}";

            throw new RuntimeException("ABS API error ({$endpoint}): {$detail}");
        }

        return $payload;
    }
}
