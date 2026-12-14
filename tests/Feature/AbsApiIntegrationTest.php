<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SupplierConnector;
use App\Services\AbsApiService;
use App\Services\Connectors\AbsApiConnector;
use App\Services\Connectors\SupplierConnectorManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AbsApiIntegrationTest extends TestCase
{
    public function test_abs_service_fetches_single_article_and_inventory_list(): void
    {
        Http::fake([
            'api.abs-bv.com/v2-dev/inventory/article*' => Http::response([
                'status' => 'ok',
                'company' => 'Speed Autos Parts',
                'rateLimits' => ['inventory/article' => ['limit' => 200, 'used' => 1]],
                'callback' => [
                    'article_number' => '16880',
                    'ean_code' => '871710902142',
                    'description' => 'Brake Disc',
                    'stock' => 1337,
                    'sold_by_amount' => 2,
                    'price' => '53.00',
                    'net_price' => '41.50',
                ],
            ], 200),
            'api.abs-bv.com/v2-dev/inventory/list*' => Http::response([
                'status' => 'ok',
                'company' => 'Speed Autos Parts',
                'rateLimits' => ['inventory/list' => ['limit' => 200, 'used' => 2]],
                'pagination' => ['page' => 1, 'page_size' => 50, 'total_count' => 2, 'has_more' => false],
                'callback' => [
                    [
                        'article_number' => '16880',
                        'ean_code' => '871710902142',
                        'description' => 'Brake Disc',
                        'stock' => 1337,
                        'sold_by_amount' => 2,
                        'price' => '53.00',
                        'net_price' => '41.50',
                    ],
                    [
                        'article_number' => '16881',
                        'ean_code' => '871710902143',
                        'description' => 'Brake Disc',
                        'stock' => 45,
                        'sold_by_amount' => 2,
                        'price' => '53.30',
                    ],
                ],
            ], 200),
        ]);

        $service = new AbsApiService('https://api.abs-bv.com/v2-dev', 'test-token', 'en');

        $article = $service->getArticle('16880');
        $this->assertSame('ok', $article['status']);
        $this->assertSame('16880', $article['callback']['article_number']);

        $list = $service->getInventoryList(['16880', '16881']);
        $this->assertCount(2, $list['callback']);
    }

    public function test_abs_service_switches_to_post_when_more_than_200_articles(): void
    {
        Http::fake([
            'api.abs-bv.com/v2-dev/inventory/list*' => Http::response([
                'status' => 'ok',
                'company' => 'Speed Autos Parts',
                'pagination' => ['page' => 1, 'page_size' => 250, 'total_count' => 205, 'has_more' => false],
                'callback' => [],
            ], 200),
        ]);

        $articles = array_map(fn (int $i) => (string) (10000 + $i), range(1, 205));
        $service = new AbsApiService('https://api.abs-bv.com/v2-dev', 'test-token', 'en');
        $service->getInventoryList($articles);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), 'inventory/list')
                && count($request->data()['article_numbers'] ?? []) === 205;
        });
    }

    public function test_abs_service_orders_addresses_and_packingslips(): void
    {
        Http::fake([
            'api.abs-bv.com/v2-dev/address/list*' => Http::response([
                'status' => 'ok',
                'callback' => [
                    ['addressId' => '4161', 'addressCompanyName' => 'Speed Autos Parts', 'addressCountry' => 'NLD'],
                ],
            ], 200),
            'api.abs-bv.com/v2-dev/address/create*' => Http::response([
                'status' => 'ok',
                'callback' => ['address_id' => 4797, 'is_primair' => false, 'company_name' => 'Speed Autos Parts'],
            ], 200),
            'api.abs-bv.com/v2-dev/order/create*' => Http::response([
                'status' => 'ok',
                'callback' => [
                    'order_number' => 2021152960,
                    'order_id' => 'NL23093533',
                    'reference' => 'ORD-100-PKG1',
                    'status' => 'pending',
                ],
            ], 200),
            'api.abs-bv.com/v2-dev/order/list*' => Http::response([
                'status' => 'ok',
                'callback' => [
                    ['order_number' => 2021152960, 'order_id' => 'NL23093533', 'status' => 'pending'],
                ],
            ], 200),
            'api.abs-bv.com/v2-dev/packingslip/list*' => Http::response([
                'status' => 'ok',
                'callback' => [
                    [
                        'order_number' => '2021152960',
                        'packing_slip' => 'NLPS01234567',
                        'containers' => [
                            [
                                'container_id' => 'NL-CT01234567',
                                'tracking' => [
                                    'tracking_number' => 'TS654321',
                                    'tracking_url' => 'https://www.tracking.example/123456',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new AbsApiService('https://api.abs-bv.com/v2-dev', 'test-token', 'en');

        $addresses = $service->getAddresses();
        $this->assertSame('4161', $addresses['callback'][0]['addressId']);

        $createdAddr = $service->createAddress([
            'company_name' => 'Speed Autos Parts',
            'address' => 'Remway 253',
            'zipcode' => '1526',
            'city' => 'Disklemore',
            'country' => 'NLD',
        ]);
        $this->assertSame(4797, $createdAddr['callback']['address_id']);

        $order = $service->createOrder(
            products: [['article_number' => '16880', 'quantity' => 2]],
            delivery: ['address_id' => 4161],
            reference: 'ORD-100-PKG1'
        );
        $this->assertSame('NL23093533', $order['callback']['order_id']);

        $orders = $service->getOrders(['order_number' => 2021152960]);
        $this->assertCount(1, $orders['callback']);

        $slips = $service->getPackingSlips(['order_reference' => 'ORD-100-PKG1']);
        $this->assertSame('TS654321', $slips['callback'][0]['containers'][0]['tracking']['tracking_number']);
    }

    public function test_abs_service_throws_clear_error_on_invalid_token(): void
    {
        Http::fake([
            'api.abs-bv.com/v2-dev/inventory/list*' => Http::response([
                'status' => 'error',
                'errors' => ['API token is not valid.'],
            ], 403),
        ]);

        $service = new AbsApiService('https://api.abs-bv.com/v2-dev', 'bad-token', 'en');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API token is not valid.');

        $service->getInventoryList();
    }

    public function test_abs_connector_is_registered_and_normalizes_offers(): void
    {
        Http::fake([
            'api.abs-bv.com/v2-dev/inventory/list*' => Http::response([
                'status' => 'ok',
                'company' => 'Speed Autos Parts',
                'rateLimits' => ['inventory/list' => ['limit' => 200, 'used' => 1]],
                'pagination' => ['page' => 1, 'page_size' => 50, 'total_count' => 1, 'has_more' => false],
                'callback' => [
                    [
                        'article_number' => '16880',
                        'ean_code' => '871710902142',
                        'description' => 'Brake Disc',
                        'stock' => 24,
                        'sold_by_amount' => 2,
                        'price' => '53.00',
                        'net_price' => '39.90',
                    ],
                ],
            ], 200),
        ]);

        /** @var SupplierConnectorManager $manager */
        $manager = app(SupplierConnectorManager::class);
        $driver = $manager->driver('abs_api');
        $this->assertInstanceOf(AbsApiConnector::class, $driver);

        $connector = new SupplierConnector([
            'supplier_id' => 999999,
            'name' => 'ABS Dev',
            'driver' => 'abs_api',
            'endpoint_url' => 'https://api.abs-bv.com/v2-dev',
            'auth_type' => 'api_key',
            'credentials_json' => json_encode(['token' => 'test-token']),
            'field_mapping_json' => ['language' => 'en', 'max_pages' => 1],
        ]);

        $test = $driver->testConnection($connector);
        $this->assertTrue($test['ok']);
        $this->assertStringContainsString('Speed Autos Parts', $test['message']);

        $offers = $driver->fetchOffers($connector);
        $this->assertCount(1, $offers);
        $this->assertSame('16880', $offers[0]['part_number']);
        $this->assertSame(39.9, $offers[0]['purchase_price']);
        $this->assertSame(24, $offers[0]['stock_quantity']);
        $this->assertSame('EUR', $offers[0]['currency_code']);
    }
}
