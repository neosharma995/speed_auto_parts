import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { useCurrency } from '@/Context/CurrencyContext';
import { ArrowLeft, Save } from 'lucide-react';

export default function AdminReturnShow({ returnRequest, countryRule }) {
    const { formatAdminPrice } = useCurrency();

    const [status, setStatus] = useState(returnRequest.status || 'requested');
    const [resolutionType, setResolutionType] = useState(returnRequest.resolution_type || 'full_refund');
    const [returnAddress, setReturnAddress] = useState(returnRequest.return_address || countryRule?.return_address || '');
    const [returnInstructions, setReturnInstructions] = useState(returnRequest.return_instructions || countryRule?.return_instructions || '');
    const [returnTrackingNumber, setReturnTrackingNumber] = useState(returnRequest.return_tracking_number || '');
    const [inspectionStatus, setInspectionStatus] = useState(returnRequest.inspection_status || 'pending');
    const [inspectionNotes, setInspectionNotes] = useState(returnRequest.inspection_notes || '');
    const [refundAmount, setRefundAmount] = useState(returnRequest.refund_amount ?? 0);
    const [supplierClaimStatus, setSupplierClaimStatus] = useState(returnRequest.supplier_claim_status || 'none');
    const [supplierClaimNotes, setSupplierClaimNotes] = useState(returnRequest.supplier_claim_notes || '');
    const [submitting, setSubmitting] = useState(false);

    const handleSave = (e) => {
        e.preventDefault();
        setSubmitting(true);
        router.put(
            `/admin/returns/${returnRequest.id}`,
            {
                status,
                resolution_type: resolutionType,
                return_address: returnAddress,
                return_instructions: returnInstructions,
                return_tracking_number: returnTrackingNumber,
                inspection_status: inspectionStatus,
                inspection_notes: inspectionNotes,
                refund_amount: refundAmount,
                supplier_claim_status: supplierClaimStatus,
                supplier_claim_notes: supplierClaimNotes,
            },
            { onFinish: () => setSubmitting(false) }
        );
    };

    return (
        <AdminLayout title={`Return ${returnRequest.rma_number}`}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '20px', flexWrap: 'wrap', gap: '10px' }}>
                <Link href="/admin/returns" className="btn btn-outline btn-sm">
                    <ArrowLeft size={14} /> Back to Returns
                </Link>
                {returnRequest.order && (
                    <Link href={`/admin/orders/${returnRequest.order.id}`} className="btn btn-outline btn-sm">
                        View Order #{returnRequest.order.order_number}
                    </Link>
                )}
            </div>

            <form onSubmit={handleSave} style={{ display: 'grid', gridTemplateColumns: '1.3fr 1fr', gap: '24px' }}>
                <div style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>RMA Summary — {returnRequest.rma_number}</h3>
                        </div>
                        <div className="admin-card-body" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px', fontSize: '13px' }}>
                            <div><strong>Customer:</strong> {returnRequest.customer_name}</div>
                            <div><strong>Email:</strong> {returnRequest.customer_email}</div>
                            <div><strong>Order #:</strong> {returnRequest.order?.order_number}</div>
                            <div><strong>Country Rule:</strong> {returnRequest.country_code} ({countryRule?.return_window_days} days window)</div>
                            <div><strong>Item:</strong> {returnRequest.order_item?.product_name || 'Full Order'} (Qty {returnRequest.quantity})</div>
                            <div><strong>Reason:</strong> <span style={{ textTransform: 'capitalize' }}>{String(returnRequest.reason || '').replace(/_/g, ' ')}</span></div>
                            {returnRequest.customer_notes && (
                                <div style={{ gridColumn: '1 / -1', padding: '10px', backgroundColor: '#F8FAFC', borderRadius: '6px' }}>
                                    <strong>Customer Notes:</strong> {returnRequest.customer_notes}
                                </div>
                            )}
                            {returnRequest.credit_note_code && (
                                <div style={{ gridColumn: '1 / -1', padding: '10px', backgroundColor: '#ECFDF5', borderRadius: '6px', color: '#065F46' }}>
                                    <strong>Generated Store Credit Note Code:</strong>{' '}
                                    <span style={{ fontFamily: 'monospace', fontWeight: 800 }}>{returnRequest.credit_note_code}</span> ({formatAdminPrice(returnRequest.refund_amount)})
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Return Address, Instructions &amp; Inspection</h3>
                        </div>
                        <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
                            <div className="form-group">
                                <label className="form-label">Return Hub Address</label>
                                <textarea className="form-textarea" style={{ minHeight: '70px' }} value={returnAddress} onChange={(e) => setReturnAddress(e.target.value)} />
                            </div>
                            <div className="form-group">
                                <label className="form-label">Return Packing &amp; Dispatch Instructions</label>
                                <textarea className="form-textarea" style={{ minHeight: '70px' }} value={returnInstructions} onChange={(e) => setReturnInstructions(e.target.value)} />
                            </div>
                            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '14px' }}>
                                <div className="form-group">
                                    <label className="form-label">Return Tracking Number</label>
                                    <input type="text" className="form-input" value={returnTrackingNumber} onChange={(e) => setReturnTrackingNumber(e.target.value)} placeholder="Customer return AWB..." />
                                </div>
                                <div className="form-group">
                                    <label className="form-label">Product Inspection Outcome</label>
                                    <select className="form-select" value={inspectionStatus} onChange={(e) => setInspectionStatus(e.target.value)}>
                                        <option value="pending">Pending Inspection</option>
                                        <option value="passed">Passed — Resellable Condition</option>
                                        <option value="defective_confirmed">Defective / Damaged Confirmed</option>
                                        <option value="damaged_by_customer">Damaged by Customer</option>
                                    </select>
                                </div>
                            </div>
                            <div className="form-group">
                                <label className="form-label">Inspection Notes</label>
                                <textarea className="form-textarea" style={{ minHeight: '70px' }} value={inspectionNotes} onChange={(e) => setInspectionNotes(e.target.value)} />
                            </div>
                        </div>
                    </div>
                </div>

                <div style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Authorization, Refund &amp; Credit Note</h3>
                        </div>
                        <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
                            <div className="form-group">
                                <label className="form-label">RMA Workflow Status</label>
                                <select className="form-select" value={status} onChange={(e) => setStatus(e.target.value)}>
                                    <option value="requested">Requested</option>
                                    <option value="authorized">Authorized (RMA Approved)</option>
                                    <option value="received">Received at Returns Hub</option>
                                    <option value="inspected">Inspected</option>
                                    <option value="refunded">Refunded / Credit Note Issued</option>
                                    <option value="exchanged">Exchanged</option>
                                    <option value="rejected">Rejected</option>
                                    <option value="closed">Closed</option>
                                </select>
                            </div>
                            <div className="form-group">
                                <label className="form-label">Resolution Type</label>
                                <select className="form-select" value={resolutionType} onChange={(e) => setResolutionType(e.target.value)}>
                                    <option value="full_refund">Full Refund</option>
                                    <option value="partial_refund">Partial Refund</option>
                                    <option value="credit_note">Store Credit Note (Auto-Generates Coupon)</option>
                                    <option value="exchange">Product Exchange</option>
                                </select>
                            </div>
                            <div className="form-group">
                                <label className="form-label">Refund / Credit Note Amount (AED)</label>
                                <input type="number" step="0.01" min="0" className="form-input" value={refundAmount} onChange={(e) => setRefundAmount(e.target.value)} />
                            </div>
                        </div>
                    </div>

                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Supplier Claim &amp; Dispute</h3>
                        </div>
                        <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
                            <div style={{ fontSize: '13px', color: '#475569' }}>
                                Linked Supplier: <strong>{returnRequest.supplier?.name || 'Internal Warehouse'}</strong>
                            </div>
                            <div className="form-group">
                                <label className="form-label">Supplier Claim Status</label>
                                <select className="form-select" value={supplierClaimStatus} onChange={(e) => setSupplierClaimStatus(e.target.value)}>
                                    <option value="none">No Supplier Claim</option>
                                    <option value="opened">Claim Opened with Supplier</option>
                                    <option value="disputed">Under Supplier Dispute</option>
                                    <option value="resolved">Claim Resolved / Credited</option>
                                    <option value="rejected">Claim Rejected by Supplier</option>
                                </select>
                            </div>
                            <div className="form-group">
                                <label className="form-label">Supplier Claim / Dispute Notes</label>
                                <textarea className="form-textarea" style={{ minHeight: '80px' }} value={supplierClaimNotes} onChange={(e) => setSupplierClaimNotes(e.target.value)} />
                            </div>
                            <button type="submit" className="btn btn-primary btn-full" disabled={submitting}>
                                <Save size={15} /> {submitting ? 'Saving...' : 'Save Return Workflow'}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </AdminLayout>
    );
}
