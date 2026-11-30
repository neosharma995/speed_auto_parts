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
