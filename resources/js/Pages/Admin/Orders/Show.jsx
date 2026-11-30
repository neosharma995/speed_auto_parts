import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { useCurrency } from '@/Context/CurrencyContext';
import { ArrowLeft, Save, Truck, CheckCircle2, AlertTriangle, Printer, Package, Send } from 'lucide-react';

export default function AdminOrderShow({ order }) {
    const { formatAdminPrice } = useCurrency();
    const [deliveryStatus, setDeliveryStatus] = useState(order.delivery_status);
    const [paymentStatus, setPaymentStatus] = useState(order.payment_status);
    const [trackingNumber, setTrackingNumber] = useState(order.tracking_number || '');
    const [trackingCarrier, setTrackingCarrier] = useState(order.tracking_carrier || 'Aramex Express UAE');
    const [trackingUrl, setTrackingUrl] = useState(order.tracking_url || '');
    const [submitting, setSubmitting] = useState(false);

    const [pkgEdits, setPkgEdits] = useState(() => {
        const init = {};
        (order.shipments || []).forEach((s) => {
            init[s.id] = {
                carrier_name: s.carrier_name || 'Aramex Express UAE',
                tracking_number: s.tracking_number || '',
                tracking_url: s.tracking_url || '',
                status: s.status || 'pending',
                notes: s.notes || '',
            };
        });
        return init;
    });

    const [txEdits, setTxEdits] = useState(() => {
        const init = {};
        (order.supplier_transmissions || []).forEach((tx) => {
            init[tx.id] = {
                status: tx.status || 'manual_pending',
                external_order_reference: tx.external_order_reference || '',
                notes: tx.notes || '',
            };
        });
        return init;
    });

    const handleSaveShipment = (shipmentId) => {
        const data = pkgEdits[shipmentId];
        if (!data) return;
        router.put(`/admin/orders/${order.id}/shipments/${shipmentId}`, data, { preserveScroll: true });
    };

    const handleConsolidate = () => {
        if (!confirm('Consolidate all unshipped packages for this order into a single outbound shipment?')) return;
        router.post(`/admin/orders/${order.id}/shipments/consolidate`, {}, { preserveScroll: true });
    };

    const handleSaveTransmission = (txId) => {
        const data = txEdits[txId];
        if (!data) return;
        router.put(`/admin/orders/${order.id}/transmissions/${txId}`, data, { preserveScroll: true });
    };

    const handleUpdateStatus = (e) => {
        e.preventDefault();
        setSubmitting(true);
        router.put(`/admin/orders/${order.id}`, {
            delivery_status: deliveryStatus,
            payment_status: paymentStatus,
            tracking_number: trackingNumber,
            tracking_carrier: trackingCarrier,
            tracking_url: trackingUrl,
        }, {
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <AdminLayout title={`Order #${order.order_number}`}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '20px' }}>
                <Link href="/admin/orders" className="btn btn-outline btn-sm">
                    <ArrowLeft size={14} /> Back to Orders
                </Link>
                <button type="button" onClick={() => window.print()} className="btn btn-outline btn-sm">
                    <Printer size={14} /> Print Invoice
                </button>
            </div>

            <div style={{ display: 'grid', gridTemplateColumns: '1.5fr 1fr', gap: '24px' }}>
                {/* Left: Items & Customer Details */}
                <div style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Ordered Automotive Parts ({order.items?.length || 0})</h3>
                        </div>
                        <div className="admin-card-body" style={{ padding: 0 }}>
                            <table className="admin-table">
                                <thead>
                                    <tr>
                                        <th>Part</th>
                                        <th>Fulfillment</th>
                                        <th>Price</th>
                                        <th>Qty</th>
                                        <th>Tax (UAE VAT)</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {order.items?.map((item, idx) => (
                                        <tr key={idx}>
                                            <td>
                                                <strong>{item.product_name}</strong>
                                                {item.variation_name && (
                                                    <small style={{ display: 'block', color: '#666' }}>{item.variation_name}</small>
                                                )}
                                                {item.part_number && (
                                                    <small style={{ display: 'block', color: '#888', fontFamily: 'monospace' }}>Part #: {item.part_number}</small>
                                                )}
                                            </td>
                                            <td>
                                                {item.fulfillment_model === 'supplier_dropship' ? (
                                                    <div>
                                                        <span className="badge badge-warning">Supplier Dropship</span>
                                                        {item.fulfilled_by_supplier?.name && (
                                                            <small style={{ display: 'block', color: '#475569', marginTop: '4px' }}>
                                                                {item.fulfilled_by_supplier.name}
                                                            </small>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="badge badge-info">Warehouse</span>
                                                )}
                                            </td>
                                            <td>{formatAdminPrice(item.unit_price)}</td>
                                            <td>{item.quantity}</td>
                                            <td>{formatAdminPrice(item.tax_amount)}</td>
                                            <td><strong>{formatAdminPrice(item.total)}</strong></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="admin-card">
                        <div className="admin-card-header" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '10px', flexWrap: 'wrap' }}>
                            <h3 style={{ margin: 0, display: 'flex', alignItems: 'center', gap: '8px' }}>
                                <Package size={16} color="#F36B16" /> Order Packages &amp; Consolidation ({order.shipments?.length || 0})
                            </h3>
                            {(order.shipments?.length || 0) > 1 && (
                                <button type="button" className="btn btn-dark btn-sm" onClick={handleConsolidate}>
                                    Consolidate Open Packages
                                </button>
                            )}
                        </div>
                        <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                            {(!order.shipments || order.shipments.length === 0) ? (
                                <p style={{ fontSize: '13px', color: '#64748B', margin: 0 }}>
                                    Single standard shipment (no split packages).
                                </p>
                            ) : (
                                order.shipments.map((pkg) => {
                                    const ed = pkgEdits[pkg.id] || {
                                        carrier_name: pkg.carrier_name || '',
                                        tracking_number: pkg.tracking_number || '',
                                        status: pkg.status || 'pending',
                                    };
                                    return (
                                        <div key={pkg.id} style={{ border: '1px solid #E2E8F0', borderRadius: '6px', padding: '12px' }}>
                                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '10px', flexWrap: 'wrap', gap: '8px' }}>
                                                <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                                                    <strong style={{ fontFamily: 'monospace', fontSize: '13px' }}>{pkg.package_number}</strong>
                                                    <span className={`badge ${pkg.fulfillment_model === 'supplier_dropship' ? 'badge-warning' : 'badge-info'}`}>
                                                        {pkg.fulfillment_model === 'supplier_dropship' ? `Dropship: ${pkg.supplier?.name || 'Supplier'}` : 'Warehouse'}
                                                    </span>
                                                    <span className="badge badge-neutral">{pkg.consolidation_status}</span>
                                                </div>
                                                <button type="button" className="btn btn-primary btn-sm" onClick={() => handleSaveShipment(pkg.id)}>
                                                    <Save size={13} /> Save Package
                                                </button>
                                            </div>
                                            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 140px', gap: '8px' }}>
                                                <input
                                                    type="text"
                                                    className="form-input"
                                                    placeholder="Carrier..."
                                                    value={ed.carrier_name}
                                                    onChange={(e) => setPkgEdits((prev) => ({ ...prev, [pkg.id]: { ...ed, carrier_name: e.target.value } }))}
                                                />
                                                <input
                                                    type="text"
                                                    className="form-input"
                                                    placeholder="Tracking / AWB..."
                                                    value={ed.tracking_number}
                                                    onChange={(e) => setPkgEdits((prev) => ({ ...prev, [pkg.id]: { ...ed, tracking_number: e.target.value } }))}
                                                />
                                                <select
                                                    className="form-select"
                                                    value={ed.status}
                                                    onChange={(e) => setPkgEdits((prev) => ({ ...prev, [pkg.id]: { ...ed, status: e.target.value } }))}
                                                >
                                                    <option value="pending">Pending</option>
                                                    <option value="packed">Packed</option>
                                                    <option value="dispatched">Dispatched</option>
                                                    <option value="in_transit">In Transit</option>
                                                    <option value="delivered">Delivered</option>
                                                </select>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {order.supplier_transmissions && order.supplier_transmissions.length > 0 && (
                        <div className="admin-card">
                            <div className="admin-card-header">
                                <h3 style={{ margin: 0, display: 'flex', alignItems: 'center', gap: '8px' }}>
                                    <Send size={16} color="#F36B16" /> Supplier Order Transmissions ({order.supplier_transmissions.length})
                                </h3>
                            </div>
                            <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                                {order.supplier_transmissions.map((tx) => {
                                    const ed = txEdits[tx.id] || {
                                        status: tx.status || 'manual_pending',
                                        external_order_reference: tx.external_order_reference || '',
                                        notes: tx.notes || '',
                                    };
                                    return (
                                        <div key={tx.id} style={{ border: '1px solid #E2E8F0', borderRadius: '6px', padding: '12px' }}>
                                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '8px', flexWrap: 'wrap', gap: '8px' }}>
                                                <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                                                    <strong>{tx.supplier?.name || `Supplier #${tx.supplier_id}`}</strong>
                                                    <span className={`badge ${tx.transmission_mode === 'api' ? 'badge-success' : 'badge-warning'}`}>
                                                        {String(tx.transmission_mode || 'manual').toUpperCase()}
                                                    </span>
                                                    <span className="badge badge-info">{tx.status}</span>
                                                </div>
                                                <button type="button" className="btn btn-outline btn-sm" onClick={() => handleSaveTransmission(tx.id)}>
                                                    <Save size={13} /> Update PO
                                                </button>
                                            </div>
                                            <div style={{ display: 'grid', gridTemplateColumns: '160px 1fr', gap: '8px' }}>
                                                <select
                                                    className="form-select"
                                                    value={ed.status}
                                                    onChange={(e) => setTxEdits((prev) => ({ ...prev, [tx.id]: { ...ed, status: e.target.value } }))}
                                                >
                                                    <option value="manual_pending">Manual Pending</option>
                                                    <option value="manually_sent">Manually Sent</option>
                                                    <option value="transmitted">API Transmitted</option>
                                                    <option value="acknowledged">Acknowledged</option>
                                                    <option value="failed">Failed</option>
                                                </select>
                                                <input
                                                    type="text"
                                                    className="form-input"
                                                    placeholder="Supplier PO Reference..."
                                                    value={ed.external_order_reference}
                                                    onChange={(e) => setTxEdits((prev) => ({ ...prev, [tx.id]: { ...ed, external_order_reference: e.target.value } }))}
                                                />
                                            </div>
                                            {tx.notes && (
                                                <small style={{ display: 'block', marginTop: '6px', color: '#64748B' }}>{tx.notes}</small>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Customer & Delivery Address</h3>
                        </div>
                        <div className="admin-card-body">
                            <p style={{ fontSize: '14px', lineHeight: 1.6 }}>
                                <strong>{order.customer_name}</strong><br />
                                Email: {order.customer_email}<br />
                                Phone: {order.customer_phone}<br />
                                Address: {order.shipping_address}<br />
                                {order.apartment && <>{order.apartment}<br /></>}
                                {order.city}, {order.state} - {order.pincode}<br />
                                Country: {order.country}
                            </p>
                            {order.order_notes && (
                                <div style={{ marginTop: '16px', padding: '12px', backgroundColor: '#F8FAFC', borderRadius: '4px', fontSize: '13px' }}>
                                    <strong>Customer Notes:</strong> {order.order_notes}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Right: Status Management & Financials */}
                <div style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Fulfillment & Status Update</h3>
                        </div>
                        <div className="admin-card-body">
                            <form onSubmit={handleUpdateStatus} style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
                                <div className="form-group">
                                    <label className="form-label">Delivery Status</label>
                                    <select 
                                        className="form-select"
                                        value={deliveryStatus}
                                        onChange={e => setDeliveryStatus(e.target.value)}
                                    >
                                        <option value="pending">Pending</option>
                                        <option value="processing">Processing & Packing</option>
                                        <option value="shipped">Shipped</option>
                                        <option value="delivered">Delivered</option>
                                        <option value="cancelled">Cancelled & Restock</option>
                                    </select>
                                </div>

                                <div className="form-group">
                                    <label className="form-label">Payment Status</label>
                                    <select 
                                        className="form-select"
                                        value={paymentStatus}
                                        onChange={e => setPaymentStatus(e.target.value)}
                                    >
                                        <option value="paid">Paid</option>
                                        <option value="pending">Pending</option>
                                        <option value="failed">Failed</option>
                                        <option value="refunded">Refunded</option>
                                    </select>
                                </div>

                                <div className="form-group">
                                    <label className="form-label">Freight Carrier</label>
                                    <input 
                                        type="text" 
                                        className="form-input" 
                                        value={trackingCarrier} 
                                        onChange={e => setTrackingCarrier(e.target.value)} 
                                    />
                                </div>

                                <div className="form-group">
                                    <label className="form-label">Tracking / AWB Number</label>
                                    <input 
                                        type="text" 
                                        className="form-input" 
                                        value={trackingNumber} 
                                        onChange={e => setTrackingNumber(e.target.value)} 
                                        placeholder="e.g. ARAMEX-1234567AE"
                                    />
                                </div>

                                <button type="submit" className="btn btn-primary btn-full" disabled={submitting}>
                                    <Save size={16} /> {submitting ? 'Updating...' : 'Update Order Status'}
                                </button>
                            </form>
                        </div>
                    </div>

                    <div className="admin-card">
                        <div className="admin-card-header">
                            <h3>Financial Breakdown</h3>
                        </div>
                        <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '8px', fontSize: '13px' }}>
                            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                                <span>Subtotal</span>
                                <strong>{formatAdminPrice(order.subtotal)}</strong>
                            </div>
                            {Number(order.discount_amount) > 0 && (
                                <div style={{ display: 'flex', justifyContent: 'space-between', color: '#168A35' }}>
                                    <span>Discount ({order.coupon_code || 'Promo'})</span>
                                    <span>-{formatAdminPrice(order.discount_amount)}</span>
                                </div>
                            )}
                            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                                <span>Shipping Fee</span>
                                <span>{formatAdminPrice(order.shipping_cost)}</span>
                            </div>
                            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                                <span>UAE VAT (5%)</span>
                                <span>{formatAdminPrice(order.tax_amount)}</span>
                            </div>
                            <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: '16px', fontWeight: 800, color: '#F36B16', paddingTop: '10px', borderTop: '1px solid #EEE' }}>
                                <span>Grand Total</span>
                                <span>{formatAdminPrice(order.total_amount)}</span>
                            </div>
                            <div style={{ marginTop: '8px', fontSize: '12px', color: '#666' }}>
                                Gateway: <strong style={{ textTransform: 'uppercase' }}>{order.payment_method}</strong> ({order.stripe_payment_intent_id || order.stripe_session_id || 'COD'})
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
