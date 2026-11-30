<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\SupplierOrderTransmission;
use App\Services\InventoryService;
use App\Services\OrderFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Order::query()->with(['items', 'user'])->withCount('shipments');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('delivery_status', $status);
        }

        if ($payment = $request->query('payment')) {
            $query->where('payment_status', $payment);
        }

        $orders = $query->latest()->paginate(10)->withQueryString();

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $orders,
            'filters' => (object) $request->only(['search', 'status', 'payment']),
        ]);
    }

    public function show(Order $order): Response
    {
        $order->load([
            'items.fulfilledBySupplier',
            'items.shipment',
            'shipments.items',
            'shipments.supplier',
            'supplierTransmissions.supplier',
            'supplierTransmissions.connector',
            'returnRequests',
            'user',
        ]);

        return Inertia::render('Admin/Orders/Show', [
            'order' => $order,
        ]);
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_status' => ['required', 'string'],
            'payment_status' => ['required', 'string'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'tracking_carrier' => ['nullable', 'string', 'max:100'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
        ]);

        $previousStatus = $order->delivery_status;

        $updates = [
            'delivery_status' => $validated['delivery_status'],
            'payment_status' => $validated['payment_status'],
            'tracking_number' => $validated['tracking_number'],
            'tracking_carrier' => $validated['tracking_carrier'],
            'tracking_url' => $validated['tracking_url'],
        ];

        if ($validated['delivery_status'] === 'shipped' && ! $order->shipped_at) {
            $updates['shipped_at'] = now();
        }
        if ($validated['delivery_status'] === 'delivered' && ! $order->delivered_at) {
            $updates['delivered_at'] = now();
        }

        $order->update($updates);

        if ($previousStatus !== 'cancelled' && $validated['delivery_status'] === 'cancelled') {
            $order->loadMissing('items');
            app(InventoryService::class)->restockOrder($order->items->toArray());
        }

        $this->notifyCustomer($order);

        return back()->with('success', "Order #{$order->order_number} status updated.");
    }

    public function storeShipment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'fulfillment_model' => ['required', 'in:warehouse,supplier_dropship'],
            'carrier_name' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:pending,packed,dispatched,in_transit,delivered'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $count = $order->shipments()->count() + 1;

        OrderShipment::create([
            'order_id' => $order->id,
            'package_number' => $order->order_number . '-PKG' . $count,
            'fulfillment_model' => $validated['fulfillment_model'],
            'consolidation_status' => 'standalone',
            'carrier_name' => $validated['carrier_name'] ?: ($order->tracking_carrier ?: 'Aramex Express UAE'),
            'tracking_number' => $validated['tracking_number'] ?? null,
            'tracking_url' => $validated['tracking_url'] ?? null,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'shipped_at' => in_array($validated['status'], ['dispatched', 'in_transit', 'delivered'], true) ? now() : null,
            'delivered_at' => $validated['status'] === 'delivered' ? now() : null,
        ]);

        return back()->with('success', "Package added to Order #{$order->order_number}.");
    }

    public function updateShipment(Request $request, Order $order, OrderShipment $shipment): RedirectResponse
    {
        if ((int) $shipment->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'carrier_name' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:pending,packed,dispatched,in_transit,delivered'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updates = [
            'carrier_name' => $validated['carrier_name'] ?? $shipment->carrier_name,
            'tracking_number' => $validated['tracking_number'] ?? $shipment->tracking_number,
            'tracking_url' => $validated['tracking_url'] ?? $shipment->tracking_url,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $shipment->notes,
        ];

        if (in_array($validated['status'], ['dispatched', 'in_transit'], true) && ! $shipment->shipped_at) {
            $updates['shipped_at'] = now();
        }
        if ($validated['status'] === 'delivered' && ! $shipment->delivered_at) {
            $updates['delivered_at'] = now();
        }

        $shipment->update($updates);

        // Keep top-level order tracking synced with latest active shipment and notify customer
        if (! empty($shipment->tracking_number) && empty($order->tracking_number)) {
            $order->update([
                'tracking_number' => $shipment->tracking_number,
                'tracking_carrier' => $shipment->carrier_name,
                'tracking_url' => $shipment->tracking_url,
            ]);
        }

        if (in_array($validated['status'], ['dispatched', 'in_transit', 'delivered'], true)) {
            $this->notifyCustomer($order->fresh());
        }

        return back()->with('success', "Package {$shipment->package_number} updated.");
    }

    public function consolidateShipments(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'carrier_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        app(OrderFulfillmentService::class)->consolidatePackages(
            $order,
            $validated['carrier_name'] ?? null,
            $validated['notes'] ?? null
        );

        return back()->with('success', "Open packages consolidated for Order #{$order->order_number}.");
    }

    public function updateTransmission(Request $request, Order $order, SupplierOrderTransmission $transmission): RedirectResponse
    {
        if ((int) $transmission->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:manual_pending,manually_sent,transmitted,acknowledged,failed'],
            'external_order_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $transmission->update([
            'status' => $validated['status'],
            'external_order_reference' => $validated['external_order_reference'] ?? $transmission->external_order_reference,
            'notes' => $validated['notes'] ?? $transmission->notes,
            'transmitted_at' => in_array($validated['status'], ['manually_sent', 'transmitted', 'acknowledged'], true)
                ? ($transmission->transmitted_at ?? now())
                : $transmission->transmitted_at,
        ]);

        return back()->with('success', 'Supplier order transmission updated.');
    }

    private function notifyCustomer(Order $order): void
    {
        if (empty($order->customer_email)) {
            return;
        }

        try {
            Mail::to($order->customer_email)->send(new OrderStatusUpdatedMail($order));
        } catch (\Throwable $e) {
            Log::warning('Order status notification email failed: ' . $e->getMessage());
        }
    }
}
