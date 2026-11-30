<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\ReturnWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReturnController extends Controller
{
    public function __construct(
        protected ReturnWorkflowService $returnWorkflowService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $returns = ReturnRequest::query()
            ->where('user_id', $user->id)
            ->with(['order', 'orderItem'])
            ->latest()
            ->get();

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->where('delivery_status', '!=', 'cancelled')
            ->with(['items'])
            ->latest()
            ->get();

        return Inertia::render('Customer/Returns', [
            'returns' => $returns,
            'orders' => $orders,
            'defaultRule' => $this->returnWorkflowService->resolveReturnRule('AE'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'order_item_id' => ['nullable', 'exists:order_items,id'],
            'reason' => ['required', 'in:damaged,wrong_part,defective,not_compatible,changed_mind,other'],
            'resolution_type' => ['required', 'in:full_refund,partial_refund,credit_note,exchange'],
            'quantity' => ['required', 'integer', 'min:1'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'country_code' => ['nullable', 'string', 'max:5'],
        ]);

        $order = Order::query()
            ->where('id', $validated['order_id'])
            ->where('user_id', $user->id)
            ->firstOrFail();

        $return = $this->returnWorkflowService->createCustomerReturn($order, $validated, $user);

        return back()->with('success', "Return request {$return->rma_number} submitted. Our team will review and send authorization.");
    }
}
