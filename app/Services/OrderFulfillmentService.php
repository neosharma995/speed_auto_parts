<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\SupplierConnector;
use App\Models\SupplierOrderTransmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OrderFulfillmentService
{
    /**
     * Split an order into fulfillment packages (Warehouse + per-supplier Dropship packages)
     * and trigger automatic supplier order transmission (with manual fallback).
     */
    public function initializeOrderPackagesAndTransmissions(Order $order): void
    {
        $order->loadMissing('items');
        if ($order->items->isEmpty()) {
            return;
        }

        // Group items by fulfillment source: 'warehouse' or 'supplier:{id}'
        $groups = [];
        foreach ($order->items as $item) {
            if ($item->fulfillment_model === 'supplier_dropship' && $item->fulfilled_by_supplier_id) {
                $key = 'supplier:' . $item->fulfilled_by_supplier_id;
            } else {
                $key = 'warehouse';
            }
            $groups[$key][] = $item;
        }

        $pkgIndex = 1;
        foreach ($groups as $key => $groupItems) {
            $isSupplier = str_starts_with($key, 'supplier:');
            $supplierId = $isSupplier ? (int) substr($key, 9) : null;

            $shipment = OrderShipment::create([
                'order_id' => $order->id,
                'package_number' => $order->order_number . '-PKG' . $pkgIndex,
                'fulfillment_model' => $isSupplier ? 'supplier_dropship' : 'warehouse',
                'supplier_id' => $supplierId,
                'consolidation_status' => count($groups) > 1 ? 'standalone' : 'consolidated',
                'carrier_name' => $order->tracking_carrier ?: 'Aramex Express UAE',
                'status' => 'pending',
            ]);

            OrderItem::whereIn('id', array_map(fn (OrderItem $i) => $i->id, $groupItems))
                ->update(['order_shipment_id' => $shipment->id]);

            if ($isSupplier && $supplierId) {
                $this->transmitToSupplier($order, $shipment, $groupItems);
            }

            $pkgIndex++;
        }
    }

    /**
     * Automatically transmit a supplier dropship package via the supplier's active API connector,
     * falling back cleanly to manual processing if no API connector is available or if transmission fails.
     *
     * @param  array<int, OrderItem>|null  $items
     */
    public function transmitToSupplier(Order $order, OrderShipment $shipment, ?array $items = null): SupplierOrderTransmission
    {
        $supplierId = (int) $shipment->supplier_id;
        $lineItems = $items ?? $shipment->items()->get()->all();

        $payload = [
            'order_number' => $order->order_number,
            'package_number' => $shipment->package_number,
            'shipping_destination' => [
                'name' => $order->customer_name,
                'phone' => $order->customer_phone,
                'address' => $order->shipping_address,
                'city' => $order->city,
                'state' => $order->state,
                'country' => $order->country,
                'pincode' => $order->pincode,
            ],
            'items' => array_map(fn (OrderItem $i) => [
                'sku' => $i->sku,
                'part_number' => $i->part_number,
                'product_name' => $i->product_name,
                'quantity' => $i->quantity,
            ], $lineItems),
        ];

        $connector = SupplierConnector::query()
            ->where('supplier_id', $supplierId)
            ->where('is_active', true)
            ->first();

        if (! $connector) {
            return SupplierOrderTransmission::create([
                'order_id' => $order->id,
                'order_shipment_id' => $shipment->id,
                'supplier_id' => $supplierId,
                'connector_id' => null,
                'transmission_mode' => 'manual',
                'status' => 'manual_pending',
                'request_payload' => $payload,
                'notes' => 'No active B2B API connector configured for this supplier; queued for manual PO dispatch.',
            ]);
        }

        // Mock B2B connector simulates instant API dispatch
        if ($connector->driver === 'mock_b2b') {
            $extRef = 'PO-' . strtoupper(Str::random(7));

            return SupplierOrderTransmission::create([
                'order_id' => $order->id,
                'order_shipment_id' => $shipment->id,
                'supplier_id' => $supplierId,
                'connector_id' => $connector->id,
                'transmission_mode' => 'api',
                'status' => 'transmitted',
                'external_order_reference' => $extRef,
                'request_payload' => $payload,
                'response_payload' => ['accepted' => true, 'reference' => $extRef, 'driver' => 'mock_b2b'],
                'notes' => 'Automatically transmitted via Mock B2B Connector.',
                'transmitted_at' => now(),
            ]);
        }

        // ABS All Brake Systems API v2 order/create integration with graceful manual fallback
        if ($connector->driver === 'abs_api') {
            return $this->transmitViaAbsApi($order, $shipment, $connector, $lineItems, $payload);
        }

        // REST JSON API attempt with graceful manual fallback
        if ($connector->driver === 'rest_json' && ! empty($connector->endpoint_url)) {
            try {
                $http = Http::timeout(10)->acceptJson();
                if (! empty($connector->api_key)) {
                    $http = $http->withToken($connector->api_key);
                }
                $response = $http->post($connector->endpoint_url, $payload);

                if ($response->successful()) {
                    $body = $response->json() ?? ['raw' => $response->body()];
                    $extRef = (string) ($body['order_reference'] ?? $body['reference'] ?? $body['id'] ?? ('API-' . strtoupper(Str::random(6))));

                    return SupplierOrderTransmission::create([
                        'order_id' => $order->id,
                        'order_shipment_id' => $shipment->id,
                        'supplier_id' => $supplierId,
                        'connector_id' => $connector->id,
                        'transmission_mode' => 'api',
                        'status' => 'transmitted',
                        'external_order_reference' => $extRef,
                        'request_payload' => $payload,
                        'response_payload' => is_array($body) ? $body : ['body' => (string) $body],
                        'notes' => 'Automatically transmitted via REST JSON API.',
                        'transmitted_at' => now(),
                    ]);
                }

                return SupplierOrderTransmission::create([
                    'order_id' => $order->id,
                    'order_shipment_id' => $shipment->id,
                    'supplier_id' => $supplierId,
                    'connector_id' => $connector->id,
                    'transmission_mode' => 'manual',
                    'status' => 'manual_pending',
                    'request_payload' => $payload,
                    'response_payload' => ['http_status' => $response->status()],
                    'notes' => "API returned HTTP {$response->status()}; fell back to manual processing.",
                ]);
            } catch (\Throwable $e) {
                return SupplierOrderTransmission::create([
                    'order_id' => $order->id,
                    'order_shipment_id' => $shipment->id,
                    'supplier_id' => $supplierId,
                    'connector_id' => $connector->id,
                    'transmission_mode' => 'manual',
                    'status' => 'manual_pending',
                    'request_payload' => $payload,
                    'response_payload' => ['error' => $e->getMessage()],
                    'notes' => 'API transmission error; fell back to manual processing.',
                ]);
            }
        }

        // XML / other connectors fall back cleanly to manual dispatch
        return SupplierOrderTransmission::create([
            'order_id' => $order->id,
            'order_shipment_id' => $shipment->id,
            'supplier_id' => $supplierId,
            'connector_id' => $connector->id,
            'transmission_mode' => 'manual',
            'status' => 'manual_pending',
            'request_payload' => $payload,
            'notes' => "Connector driver '{$connector->driver}' does not support push orders; queued for manual PO dispatch.",
        ]);
    }

    /**
     * Transmit an order shipment to ABS All Brake Systems API v2 (POST order/create).
     *
     * @param  array<int, OrderItem>  $lineItems
     * @param  array<string, mixed>  $basePayload
     */
    protected function transmitViaAbsApi(
        Order $order,
        OrderShipment $shipment,
        SupplierConnector $connector,
        array $lineItems,
        array $basePayload
    ): SupplierOrderTransmission {
        $products = array_values(array_map(fn (OrderItem $i) => [
            'article_number' => (string) ($i->part_number ?: $i->sku),
            'quantity' => max(1, (int) $i->quantity),
        ], $lineItems));

        $mapping = $connector->field_mapping_json ?? [];
        $addressId = $mapping['address_id'] ?? config('services.abs.default_address_id');

        if (! empty($addressId)) {
            $delivery = [
                'address_id' => is_numeric($addressId) ? (int) $addressId : $addressId,
                'express_delivery' => (bool) ($mapping['express_delivery'] ?? false),
            ];
        } else {
            $nameParts = preg_split('/\s+/', trim((string) $order->customer_name), 2) ?: ['Customer'];
            $firstName = $nameParts[0] ?? 'Customer';
            $lastName = $nameParts[1] ?? $firstName;

            $delivery = array_filter([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'address' => (string) $order->shipping_address,
                'zipcode' => (string) $order->pincode,
                'city' => (string) $order->city,
                'country' => strtoupper((string) $order->country),
                'phone_number' => (string) ($order->customer_phone ?? ''),
                'express_delivery' => (bool) ($mapping['express_delivery'] ?? false),
            ], fn ($v) => $v !== null && $v !== '');
        }

        $absRequestPayload = [
            'products' => $products,
            'reference' => $shipment->package_number,
            'email_address' => $order->customer_email,
            'delivery' => $delivery,
        ];

        try {
            $client = AbsApiService::forConnector($connector);
            $response = $client->createOrder(
                products: $products,
                delivery: $delivery,
                reference: $shipment->package_number,
                emailAddress: $order->customer_email ?: null
            );

            $callback = is_array($response['callback'] ?? null) ? $response['callback'] : [];
            $extRef = (string) ($callback['order_id'] ?: ($callback['order_number'] ?? ('ABS-' . strtoupper(Str::random(6)))));

            return SupplierOrderTransmission::create([
                'order_id' => $order->id,
                'order_shipment_id' => $shipment->id,
                'supplier_id' => (int) $shipment->supplier_id,
                'connector_id' => $connector->id,
                'transmission_mode' => 'api',
                'status' => 'transmitted',
                'external_order_reference' => $extRef,
                'request_payload' => $absRequestPayload,
                'response_payload' => $response,
                'notes' => "Automatically transmitted to ABS API v2 (ABS Order #{$extRef}).",
                'transmitted_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return SupplierOrderTransmission::create([
                'order_id' => $order->id,
                'order_shipment_id' => $shipment->id,
                'supplier_id' => (int) $shipment->supplier_id,
                'connector_id' => $connector->id,
                'transmission_mode' => 'manual',
                'status' => 'manual_pending',
                'request_payload' => $absRequestPayload,
                'response_payload' => ['error' => $e->getMessage()],
                'notes' => 'ABS API v2 transmission failed; fell back to manual processing: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Sync tracking & packing slip details for an ABS shipment via GET packingslip/list.
     *
     * @return array{ok: bool, updated: bool, message: string, data?: array<string, mixed>}
     */
    public function syncAbsPackingSlip(OrderShipment $shipment): array
    {
        $connector = SupplierConnector::query()
            ->where('supplier_id', $shipment->supplier_id)
            ->where('driver', 'abs_api')
            ->where('is_active', true)
            ->first();

        if (! $connector) {
            return ['ok' => false, 'updated' => false, 'message' => 'No active ABS API connector found for this supplier.'];
        }

        try {
            $client = AbsApiService::forConnector($connector);
            $response = $client->getPackingSlips(['order_reference' => $shipment->package_number]);
            $slips = $response['callback'] ?? [];

            if (! is_array($slips) || empty($slips)) {
                return ['ok' => true, 'updated' => false, 'message' => 'No packing slip available yet from ABS.'];
            }

            $slip = $slips[0];
            $container = $slip['containers'][0] ?? null;
            $tracking = is_array($container['tracking'] ?? null) ? $container['tracking'] : [];
            $trackingNumber = (string) ($tracking['tracking_number'] ?? $tracking['tracking_code'] ?? '');
            $trackingUrl = (string) ($tracking['tracking_url'] ?? '');

            $updates = [];
            if ($trackingNumber !== '') {
                $updates['tracking_number'] = $trackingNumber;
                $updates['status'] = 'shipped';
            }
            if ($trackingUrl !== '') {
                $updates['tracking_url'] = $trackingUrl;
            }
            if (! empty($updates)) {
                $shipment->update($updates);
            }

            return [
                'ok' => true,
                'updated' => ! empty($updates),
                'message' => ! empty($updates)
                    ? "Synced ABS packing slip {$slip['packing_slip']} (Tracking: {$trackingNumber})."
                    : 'Packing slip found, awaiting tracking number.',
                'data' => $slip,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'updated' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Consolidate multiple unshipped packages of a single order into one consolidated package.
     */
    public function consolidatePackages(Order $order, ?string $carrierName = null, ?string $notes = null): OrderShipment
    {
        return DB::transaction(function () use ($order, $carrierName, $notes) {
            $openShipments = $order->shipments()
                ->whereIn('status', ['pending', 'packed'])
                ->get();

            $consolidated = OrderShipment::create([
                'order_id' => $order->id,
                'package_number' => $order->order_number . '-CONSOL',
                'fulfillment_model' => 'warehouse',
                'supplier_id' => null,
                'consolidation_status' => 'consolidated',
                'carrier_name' => $carrierName ?: ($order->tracking_carrier ?: 'Aramex Express UAE'),
                'status' => 'packed',
                'notes' => $notes ?: 'Consolidated multi-source items into a single outbound shipment.',
            ]);

            if ($openShipments->isNotEmpty()) {
                $openIds = $openShipments->pluck('id')->all();
                OrderItem::whereIn('order_shipment_id', $openIds)
                    ->update(['order_shipment_id' => $consolidated->id]);

                OrderShipment::whereIn('id', $openIds)->delete();
            } else {
                $order->items()->whereNull('order_shipment_id')
                    ->update(['order_shipment_id' => $consolidated->id]);
            }

            return $consolidated->fresh(['items']);
        });
    }
}
