<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReturnWorkflowService
{
    public function __construct(
        protected RegionalPricingService $regionalPricingService
    ) {}

    /**
     * Resolve configurable return rules for a country.
     *
     * @return array{
     *     country_code: string,
     *     country_name: string,
     *     return_window_days: int,
     *     restocking_fee_percent: float,
     *     return_shipping_paid_by: string,
     *     allow_exchanges: bool,
     *     allow_credit_notes: bool,
     *     return_address: string,
     *     return_instructions: string
     * }
     */
    public function resolveReturnRule(?string $countryCode = null): array
    {
        $rule = $this->regionalPricingService->resolveRule($countryCode);

        return [
            'country_code' => $rule?->country_code ?? 'AE',
            'country_name' => $rule?->country_name ?? 'United Arab Emirates',
            'return_window_days' => (int) ($rule?->return_window_days ?? 14),
            'restocking_fee_percent' => (float) ($rule?->restocking_fee_percent ?? 0.0),
            'return_shipping_paid_by' => $rule?->return_shipping_paid_by ?: 'defective_only_merchant',
            'allow_exchanges' => $rule ? (bool) $rule->allow_exchanges : true,
            'allow_credit_notes' => $rule ? (bool) $rule->allow_credit_notes : true,
            'return_address' => $rule?->return_address ?: 'Speed Autos Parts Returns Hub, Al Quoz Industrial Area 3, Dubai, UAE',
            'return_instructions' => $rule?->return_instructions ?: 'Pack the part in its original unopened/undamaged packaging and clearly write the RMA number on the outer box.',
        ];
    }

    /**
     * Create a customer return request validated against country-specific return rules.
     *
     * @param  array<string, mixed>  $data
     */
    public function createCustomerReturn(Order $order, array $data, ?User $user = null): ReturnRequest
    {
        $countryCode = $this->inferCountryCode($data['country_code'] ?? $order->country);
        $rule = $this->resolveReturnRule($countryCode);

        $referenceDate = $order->delivered_at ?? $order->created_at;
        $daysSinceOrder = $referenceDate ? $referenceDate->diffInDays(now()) : 0;

        if ($daysSinceOrder > $rule['return_window_days']) {
            throw ValidationException::withMessages([
                'order_id' => "Return window of {$rule['return_window_days']} days for {$rule['country_name']} has expired.",
            ]);
        }

        $resolution = (string) ($data['resolution_type'] ?? 'full_refund');
        if ($resolution === 'exchange' && ! $rule['allow_exchanges']) {
            throw ValidationException::withMessages([
                'resolution_type' => "Exchanges are not enabled for {$rule['country_name']}.",
            ]);
        }
        if ($resolution === 'credit_note' && ! $rule['allow_credit_notes']) {
            throw ValidationException::withMessages([
                'resolution_type' => "Credit notes are not enabled for {$rule['country_name']}.",
            ]);
        }

        $orderItem = null;
        if (! empty($data['order_item_id'])) {
            $orderItem = OrderItem::where('order_id', $order->id)
                ->where('id', (int) $data['order_item_id'])
                ->first();
        }

        $quantity = max(1, (int) ($data['quantity'] ?? $orderItem?->quantity ?? 1));
        if ($orderItem && $quantity > $orderItem->quantity) {
            $quantity = $orderItem->quantity;
        }

        $grossItemAmount = $orderItem
            ? round((float) $orderItem->unit_price * $quantity, 2)
            : (float) $order->total_amount;

        $reason = (string) ($data['reason'] ?? 'defective');
        $applyRestocking = $reason === 'changed_mind' && $rule['restocking_fee_percent'] > 0;
        $suggestedRefund = $applyRestocking
            ? round($grossItemAmount * (1 - ($rule['restocking_fee_percent'] / 100)), 2)
            : $grossItemAmount;

        $supplierId = $orderItem?->fulfilled_by_supplier_id ?? $orderItem?->product?->supplier_id;

        return ReturnRequest::create([
            'order_id' => $order->id,
            'order_item_id' => $orderItem?->id,
            'user_id' => $user?->id ?? $order->user_id,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'country_code' => $rule['country_code'],
            'reason' => $reason,
            'customer_notes' => $data['customer_notes'] ?? null,
            'quantity' => $quantity,
            'resolution_type' => $resolution,
            'status' => 'requested',
            'return_address' => $rule['return_address'],
            'return_instructions' => $rule['return_instructions'],
            'inspection_status' => 'pending',
            'refund_amount' => $suggestedRefund,
            'supplier_id' => $supplierId,
            'supplier_claim_status' => 'none',
        ]);
    }

    /**
     * Update return workflow (authorization, inspection, full/partial refund, credit note generation,
     * exchange, and supplier claim/dispute tracking).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateWorkflow(ReturnRequest $return, array $data): ReturnRequest
    {
        $newStatus = (string) ($data['status'] ?? $return->status);
        $newInspection = (string) ($data['inspection_status'] ?? $return->inspection_status);
        $resolutionType = (string) ($data['resolution_type'] ?? $return->resolution_type);
        $refundAmount = isset($data['refund_amount']) ? round((float) $data['refund_amount'], 2) : (float) $return->refund_amount;

        $updates = [
            'status' => $newStatus,
            'resolution_type' => $resolutionType,
            'return_address' => $data['return_address'] ?? $return->return_address,
            'return_instructions' => $data['return_instructions'] ?? $return->return_instructions,
            'return_tracking_number' => $data['return_tracking_number'] ?? $return->return_tracking_number,
            'inspection_status' => $newInspection,
            'inspection_notes' => $data['inspection_notes'] ?? $return->inspection_notes,
            'refund_amount' => $refundAmount,
            'supplier_claim_status' => $data['supplier_claim_status'] ?? $return->supplier_claim_status,
            'supplier_claim_notes' => $data['supplier_claim_notes'] ?? $return->supplier_claim_notes,
        ];

        if ($newStatus === 'authorized' && ! $return->authorized_at) {
            $updates['authorized_at'] = now();
        }

        if ($newInspection !== 'pending' && ! $return->inspected_at) {
            $updates['inspected_at'] = now();
        }

        if (in_array($newStatus, ['refunded', 'exchanged', 'closed'], true) && ! $return->resolved_at) {
            $updates['resolved_at'] = now();
        }

        // Automatically generate a store Credit Note coupon when resolution is credit_note
        if (
            $resolutionType === 'credit_note'
            && in_array($newStatus, ['refunded', 'closed'], true)
            && empty($return->credit_note_code)
            && $refundAmount > 0
        ) {
            $code = 'CN-' . strtoupper(Str::random(7));
            Coupon::create([
                'code' => $code,
                'description' => "Store Credit Note for {$return->rma_number}",
                'type' => 'fixed',
                'value' => $refundAmount,
                'min_order_amount' => 0,
                'max_uses' => 1,
                'max_uses_per_user' => 1,
                'times_used' => 0,
                'is_active' => true,
                'starts_at' => now(),
                'expires_at' => now()->addYear(),
            ]);
            $updates['credit_note_code'] = $code;
        }

        $return->update($updates);

        return $return->fresh(['order', 'orderItem', 'supplier']);
    }

    private function inferCountryCode(?string $country): string
    {
        $val = strtoupper(trim((string) $country));
        if (strlen($val) === 2) {
            return $val;
        }

        return match (true) {
            str_contains($val, 'SAUDI') => 'SA',
            str_contains($val, 'FRANCE') => 'FR',
            str_contains($val, 'GERMANY') => 'DE',
            str_contains($val, 'UNITED STATES') || str_contains($val, 'USA') => 'US',
            default => 'AE',
        };
    }
}
