<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegionalPricingRule;
use App\Models\ReturnRequest;
use App\Services\ReturnWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReturnController extends Controller
{
    public function __construct(
        protected ReturnWorkflowService $returnWorkflowService
    ) {}

    public function index(Request $request): Response
    {
        $query = ReturnRequest::query()->with(['order', 'orderItem', 'supplier']);

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('rma_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $returns = $query->latest()->paginate(15)->withQueryString();
        $countryRules = RegionalPricingRule::query()->orderByDesc('is_default')->orderBy('country_name')->get();

        return Inertia::render('Admin/Returns/Index', [
            'returns' => $returns,
            'countryRules' => $countryRules,
            'filters' => (object) $request->only(['search', 'status']),
        ]);
    }

    public function show(ReturnRequest $returnRequest): Response
    {
        $returnRequest->load(['order.items', 'orderItem.product', 'supplier', 'user']);

        return Inertia::render('Admin/Returns/Show', [
            'returnRequest' => $returnRequest,
            'countryRule' => $this->returnWorkflowService->resolveReturnRule($returnRequest->country_code),
        ]);
    }

    public function update(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:requested,authorized,rejected,received,inspected,refunded,exchanged,closed'],
            'resolution_type' => ['required', 'in:full_refund,partial_refund,credit_note,exchange'],
            'return_address' => ['nullable', 'string', 'max:1000'],
            'return_instructions' => ['nullable', 'string', 'max:2000'],
            'return_tracking_number' => ['nullable', 'string', 'max:120'],
            'inspection_status' => ['required', 'in:pending,passed,damaged_by_customer,defective_confirmed'],
            'inspection_notes' => ['nullable', 'string', 'max:2000'],
            'refund_amount' => ['required', 'numeric', 'min:0'],
            'supplier_claim_status' => ['required', 'in:none,opened,disputed,resolved,rejected'],
            'supplier_claim_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->returnWorkflowService->updateWorkflow($returnRequest, $validated);

        return back()->with('success', "Return {$updated->rma_number} updated successfully.");
    }

    public function updateCountryRule(Request $request, RegionalPricingRule $rule): RedirectResponse
    {
        $validated = $request->validate([
            'return_window_days' => ['required', 'integer', 'min:0', 'max:365'],
            'restocking_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'return_shipping_paid_by' => ['required', 'in:customer,merchant,defective_only_merchant'],
            'allow_exchanges' => ['boolean'],
            'allow_credit_notes' => ['boolean'],
            'return_address' => ['nullable', 'string', 'max:1000'],
            'return_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $rule->update([
            'return_window_days' => $validated['return_window_days'],
            'restocking_fee_percent' => $validated['restocking_fee_percent'],
            'return_shipping_paid_by' => $validated['return_shipping_paid_by'],
            'allow_exchanges' => (bool) ($validated['allow_exchanges'] ?? false),
            'allow_credit_notes' => (bool) ($validated['allow_credit_notes'] ?? false),
            'return_address' => $validated['return_address'] ?? null,
            'return_instructions' => $validated['return_instructions'] ?? null,
        ]);

        return back()->with('success', "Return rules updated for {$rule->country_name}.");
    }
}
