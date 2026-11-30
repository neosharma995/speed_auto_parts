import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerSidebar from '@/Components/CustomerSidebar';
import { useCurrency } from '@/Context/CurrencyContext';
import { useLanguage } from '@/Context/LanguageContext';
import { RotateCcw, Send } from 'lucide-react';

export default function CustomerReturns({ returns = [], orders = [], defaultRule = {} }) {
    const { errors = {} } = usePage().props;
    const { formatPrice } = useCurrency();
    const { t } = useLanguage();

    const [orderId, setOrderId] = useState(orders[0]?.id || '');
    const selectedOrder = orders.find((o) => String(o.id) === String(orderId)) || null;
    const [orderItemId, setOrderItemId] = useState(selectedOrder?.items?.[0]?.id || '');
    const [reason, setReason] = useState('defective');
    const [resolutionType, setResolutionType] = useState('full_refund');
    const [quantity, setQuantity] = useState(1);
    const [customerNotes, setCustomerNotes] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleOrderChange = (newId) => {
        setOrderId(newId);
        const found = orders.find((o) => String(o.id) === String(newId));
        setOrderItemId(found?.items?.[0]?.id || '');
        setQuantity(1);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setSubmitting(true);
        router.post(
            '/customer/returns',
            {
                order_id: orderId,
                order_item_id: orderItemId || null,
                reason,
                resolution_type: resolutionType,
                quantity,
                customer_notes: customerNotes,
            },
            {
                onSuccess: () => {
                    setCustomerNotes('');
                },
                onFinish: () => setSubmitting(false),
            }
        );
    };

    return (
        <AppLayout title={t('cust_returns')}>
            <div className="customer-portal-page">
                <div className="container">
                    <div className="customer-portal-grid">
                        <CustomerSidebar activeTab="returns" ordersCount={orders.length} />

                        <div className="customer-portal-content" style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
                            <div className="portal-card">
                                <div className="portal-card-header" style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                                    <RotateCcw size={18} color="#F36B16" />
                                    <h2 style={{ margin: 0 }}>{t('cust_returns')}</h2>
                                </div>
                                <div className="portal-card-body">
                                    <p style={{ fontSize: '13px', color: '#64748B', marginBottom: '16px' }}>
                                        Return window: <strong>{defaultRule.return_window_days || 14} days</strong>. {defaultRule.return_instructions}
                                    </p>

                                    {orders.length === 0 ? (
                                        <p style={{ color: '#64748B', fontSize: '14px' }}>
                                            You do not have any eligible orders to return yet.
                                        </p>
                                    ) : (
                                        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
                                            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: '14px' }}>
                                                <div className="form-group">
                                                    <label className="form-label">Select Order</label>
                                                    <select
                                                        className="form-select"
                                                        value={orderId}
                                                        onChange={(e) => handleOrderChange(e.target.value)}
                                                        required
                                                    >
                                                        {orders.map((o) => (
                                                            <option key={o.id} value={o.id}>
                                                                #{o.order_number} ({formatPrice(o.total_amount)})
                                                            </option>
                                                        ))}
                                                    </select>
                                                    {errors.order_id && <div className="form-error">{errors.order_id}</div>}
                                                </div>

                                                <div className="form-group">
                                                    <label className="form-label">Select Part / Item</label>
                                                    <select
                                                        className="form-select"
                                                        value={orderItemId}
                                                        onChange={(e) => setOrderItemId(e.target.value)}
                                                    >
                                                        {(selectedOrder?.items || []).map((item) => (
                                                            <option key={item.id} value={item.id}>
                                                                {item.product_name} (Qty {item.quantity})
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>

                                                <div className="form-group">
                                                    <label className="form-label">Return Reason</label>
                                                    <select className="form-select" value={reason} onChange={(e) => setReason(e.target.value)}>
                                                        <option value="defective">Defective / Not Working</option>
                                                        <option value="damaged">Damaged in Transit</option>
                                                        <option value="wrong_part">Wrong Part Delivered</option>
                                                        <option value="not_compatible">Not Compatible with Vehicle</option>
                                                        <option value="changed_mind">Changed Mind</option>
                                                        <option value="other">Other</option>
                                                    </select>
                                                </div>

                                                <div className="form-group">
                                                    <label className="form-label">Preferred Resolution</label>
                                                    <select className="form-select" value={resolutionType} onChange={(e) => setResolutionType(e.target.value)}>
                                                        <option value="full_refund">Full Refund</option>
                                                        <option value="partial_refund">Partial Refund</option>
                                                        <option value="credit_note">Store Credit Note</option>
                                                        <option value="exchange">Exchange for Replacement</option>
                                                    </select>
                                                    {errors.resolution_type && <div className="form-error">{errors.resolution_type}</div>}
                                                </div>
                                            </div>

                                            <div style={{ display: 'grid', gridTemplateColumns: '140px 1fr', gap: '14px' }}>
                                                <div className="form-group">
                                                    <label className="form-label">Quantity</label>
                                                    <input
                                                        type="number"
                                                        min="1"
                                                        className="form-input"
                                                        value={quantity}
                                                        onChange={(e) => setQuantity(Number(e.target.value) || 1)}
                                                    />
                                                </div>
                                                <div className="form-group">
                                                    <label className="form-label">Details / Notes</label>
                                                    <input
                                                        type="text"
                                                        className="form-input"
                                                        placeholder="Describe the issue or fitment note..."
                                                        value={customerNotes}
                                                        onChange={(e) => setCustomerNotes(e.target.value)}
                                                    />
                                                </div>
                                            </div>

                                            <div>
                                                <button type="submit" className="btn btn-primary" disabled={submitting}>
                                                    <Send size={15} /> {submitting ? 'Submitting...' : 'Submit Return Request'}
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </div>
                            </div>

                            <div className="portal-card">
                                <div className="portal-card-header">
                                    <h3 style={{ margin: 0 }}>My Return Requests ({returns.length})</h3>
                                </div>
                                <div className="portal-card-body">
                                    {returns.length === 0 ? (
                                        <p style={{ color: '#64748B', fontSize: '14px', margin: 0 }}>
                                            No return requests submitted yet.
                                        </p>
                                    ) : (
                                        <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                                            {returns.map((r) => (
                                                <div
                                                    key={r.id}
                                                    style={{
                                                        border: '1px solid #E2E8F0',
                                                        borderRadius: '8px',
                                                        padding: '14px',
                                                        display: 'flex',
                                                        flexDirection: 'column',
                                                        gap: '6px',
                                                    }}
                                                >
                                                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px' }}>
                                                        <strong style={{ fontFamily: 'monospace', color: '#151515' }}>
                                                            {r.rma_number} · Order #{r.order?.order_number}
                                                        </strong>
                                                        <span className="badge badge-info" style={{ textTransform: 'uppercase' }}>
                                                            {r.status}
                                                        </span>
                                                    </div>
                                                    <div style={{ fontSize: '13px', color: '#475569' }}>
                                                        {r.order_item?.product_name || 'Order Item'} (Qty {r.quantity}) ·{' '}
                                                        <span style={{ textTransform: 'capitalize' }}>{String(r.resolution_type || '').replace(/_/g, ' ')}</span> ·{' '}
                                                        <strong>{formatPrice(r.refund_amount)}</strong>
                                                    </div>
                                                    {r.return_address && (
                                                        <div style={{ fontSize: '12px', color: '#64748B' }}>
                                                            <strong>Return Address:</strong> {r.return_address}
                                                        </div>
                                                    )}
                                                    {r.credit_note_code && (
                                                        <div style={{ fontSize: '12px', color: '#168A35', fontWeight: 700 }}>
                                                            Credit Note Coupon: <span style={{ fontFamily: 'monospace' }}>{r.credit_note_code}</span>
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
