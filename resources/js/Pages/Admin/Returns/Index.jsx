import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminDataTable from '@/Components/Admin/AdminDataTable';
import { useCurrency } from '@/Context/CurrencyContext';
import { Search, Eye, Save, Globe } from 'lucide-react';

export default function AdminReturnsIndex({ returns = [], countryRules = [], filters = {} }) {
    const { formatAdminPrice } = useCurrency();
    const rows = Array.isArray(returns) ? returns : (returns?.data || []);
    const totalCount = Array.isArray(returns) ? returns.length : (returns?.total ?? rows.length);

    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || '');
    const [rulesState, setRulesState] = useState(() =>
        countryRules.map((r) => ({
            id: r.id,
            country_code: r.country_code,
            country_name: r.country_name,
            return_window_days: r.return_window_days ?? 14,
            restocking_fee_percent: r.restocking_fee_percent ?? 0,
            return_shipping_paid_by: r.return_shipping_paid_by || 'defective_only_merchant',
            allow_exchanges: r.allow_exchanges !== false,
            allow_credit_notes: r.allow_credit_notes !== false,
            return_address: r.return_address || '',
            return_instructions: r.return_instructions || '',
        }))
    );
    const [savingRuleId, setSavingRuleId] = useState(null);

    const handleFilter = (e) => {
        e.preventDefault();
        router.get(
            '/admin/returns',
            { search: search || undefined, status: statusFilter || undefined },
            { preserveState: true }
        );
    };

    const updateRuleField = (id, field, val) => {
        setRulesState((prev) => prev.map((r) => (r.id === id ? { ...r, [field]: val } : r)));
    };

    const handleSaveRule = (rule) => {
        setSavingRuleId(rule.id);
        router.put(`/admin/returns/country-rules/${rule.id}`, rule, {
            preserveScroll: true,
            onFinish: () => setSavingRuleId(null),
        });
    };

    const statusBadgeClass = (s) => {
        if (['refunded', 'exchanged', 'closed'].includes(s)) return 'badge-success';
        if (['authorized', 'received', 'inspected'].includes(s)) return 'badge-info';
        if (s === 'rejected') return 'badge-danger';
        return 'badge-warning';
    };

    const columns = [
        {
            key: 'rma_number',
            label: 'RMA & Order',
            render: (r) => (
                <div>
                    <strong style={{ display: 'block', fontFamily: 'monospace' }}>{r.rma_number}</strong>
                    <small style={{ color: '#64748B' }}>Order #{r.order?.order_number || r.order_id}</small>
                </div>
            ),
        },
        {
            key: 'customer',
            label: 'Customer',
            render: (r) => (
                <div>
                    <strong style={{ display: 'block' }}>{r.customer_name}</strong>
                    <small style={{ color: '#64748B' }}>{r.country_code} · {r.customer_email}</small>
                </div>
            ),
        },
        {
            key: 'reason',
            label: 'Reason & Resolution',
            render: (r) => (
                <div>
                    <span style={{ display: 'block', textTransform: 'capitalize', fontWeight: 600 }}>
                        {String(r.reason || '').replace(/_/g, ' ')} (Qty {r.quantity})
                    </span>
                    <small style={{ color: '#64748B', textTransform: 'capitalize' }}>
                        {String(r.resolution_type || '').replace(/_/g, ' ')}
                    </small>
                </div>
            ),
        },
        {
            key: 'refund_amount',
            label: 'Amount / Credit',
            render: (r) => (
                <div>
                    <strong>{formatAdminPrice(r.refund_amount)}</strong>
                    {r.credit_note_code && (
                        <small style={{ display: 'block', color: '#168A35', fontFamily: 'monospace' }}>
                            CN: {r.credit_note_code}
                        </small>
                    )}
                </div>
            ),
        },
        {
            key: 'supplier_claim_status',
            label: 'Supplier Claim',
            render: (r) => (
                <span className={`badge ${r.supplier_claim_status === 'none' ? 'badge-neutral' : r.supplier_claim_status === 'resolved' ? 'badge-success' : 'badge-warning'}`}>
                    {String(r.supplier_claim_status || 'none').toUpperCase()}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'RMA Status',
            render: (r) => (
                <span className={`badge ${statusBadgeClass(r.status)}`}>
                    {String(r.status || 'requested').toUpperCase()}
                </span>
            ),
        },
        {
            key: 'actions',
            label: 'Manage',
            render: (r) => (
                <Link href={`/admin/returns/${r.id}`} className="btn btn-outline btn-sm">
                    <Eye size={14} /> Manage
                </Link>
            ),
        },
    ];

    return (
        <AdminLayout title="Returns, Refunds & RMAs">
            <div style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
                <AdminDataTable
                    title="Customer Return Requests (RMA)"
                    count={totalCount}
                    actions={
                        <form onSubmit={handleFilter} style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                            <input
                                type="text"
                                className="form-input"
                                placeholder="Search RMA, order, customer..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{ width: '210px', height: '34px', fontSize: '13px' }}
                            />
                            <select
                                className="form-select"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                                style={{ width: '150px', height: '34px', fontSize: '13px' }}
                            >
                                <option value="">All Statuses</option>
                                <option value="requested">Requested</option>
                                <option value="authorized">Authorized</option>
                                <option value="received">Received</option>
                                <option value="inspected">Inspected</option>
                                <option value="refunded">Refunded</option>
                                <option value="exchanged">Exchanged</option>
                                <option value="rejected">Rejected</option>
                                <option value="closed">Closed</option>
                            </select>
                            <button type="submit" className="btn btn-dark btn-sm">
                                <Search size={14} /> Filter
                            </button>
                        </form>
                    }
                    columns={columns}
                    rows={rows}
                    pagination={Array.isArray(returns) ? null : returns}
                    itemLabel="return requests"
                    emptyMessage="No customer return requests submitted yet."
                />

                {/* Configurable Country Return Rules */}
                <div className="admin-card">
                    <div className="admin-card-header" style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                        <Globe size={18} color="#F36B16" />
                        <h3 style={{ margin: 0 }}>Configurable Return Rules by Country</h3>
                    </div>
                    <div className="admin-card-body" style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
                        {rulesState.map((rule) => (
                            <div
                                key={rule.id}
                                style={{
                                    border: '1px solid #E2E8F0',
                                    borderRadius: '8px',
                                    padding: '16px',
                                    backgroundColor: '#FFFFFF',
                                }}
                            >
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '12px', flexWrap: 'wrap', gap: '8px' }}>
                                    <strong style={{ fontSize: '15px', color: '#151515' }}>
                                        {rule.country_name} ({rule.country_code})
                                    </strong>
                                    <button
                                        type="button"
                                        className="btn btn-primary btn-sm"
                                        disabled={savingRuleId === rule.id}
                                        onClick={() => handleSaveRule(rule)}
                                    >
                                        <Save size={14} /> {savingRuleId === rule.id ? 'Saving...' : 'Save Rule'}
                                    </button>
                                </div>

                                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: '12px', marginBottom: '12px' }}>
                                    <div className="form-group">
                                        <label className="form-label">Return Window (Days)</label>
                                        <input
                                            type="number"
                                            min="0"
                                            max="365"
                                            className="form-input"
                                            value={rule.return_window_days}
                                            onChange={(e) => updateRuleField(rule.id, 'return_window_days', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="form-group">
                                        <label className="form-label">Restocking Fee (%)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="100"
                                            className="form-input"
                                            value={rule.restocking_fee_percent}
                                            onChange={(e) => updateRuleField(rule.id, 'restocking_fee_percent', e.target.value)}
                                        />
                                    </div>
                                    <div className="form-group">
                                        <label className="form-label">Return Shipping Paid By</label>
                                        <select
                                            className="form-select"
                                            value={rule.return_shipping_paid_by}
                                            onChange={(e) => updateRuleField(rule.id, 'return_shipping_paid_by', e.target.value)}
                                        >
                                            <option value="defective_only_merchant">Merchant (Defective/Wrong Part Only)</option>
                                            <option value="merchant">Always Merchant</option>
                                            <option value="customer">Always Customer</option>
                                        </select>
                                    </div>
                                    <div style={{ display: 'flex', flexDirection: 'column', justifyContent: 'center', gap: '8px', paddingTop: '14px' }}>
                                        <label style={{ display: 'flex', alignItems: 'center', gap: '8px', fontSize: '12px', cursor: 'pointer' }}>
                                            <input
                                                type="checkbox"
                                                checked={rule.allow_exchanges}
                                                onChange={(e) => updateRuleField(rule.id, 'allow_exchanges', e.target.checked)}
                                            />
                                            <span>Allow Exchanges</span>
                                        </label>
                                        <label style={{ display: 'flex', alignItems: 'center', gap: '8px', fontSize: '12px', cursor: 'pointer' }}>
                                            <input
                                                type="checkbox"
                                                checked={rule.allow_credit_notes}
                                                onChange={(e) => updateRuleField(rule.id, 'allow_credit_notes', e.target.checked)}
                                            />
                                            <span>Allow Credit Notes</span>
                                        </label>
                                    </div>
                                </div>

                                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' }}>
                                    <div className="form-group">
                                        <label className="form-label">Return Hub Address</label>
                                        <input
                                            type="text"
                                            className="form-input"
                                            placeholder="Speed Autos Parts Returns Hub, Dubai..."
                                            value={rule.return_address}
                                            onChange={(e) => updateRuleField(rule.id, 'return_address', e.target.value)}
                                        />
                                    </div>
                                    <div className="form-group">
                                        <label className="form-label">Return Instructions</label>
                                        <input
                                            type="text"
                                            className="form-input"
                                            placeholder="Pack in original box with RMA #..."
                                            value={rule.return_instructions}
                                            onChange={(e) => updateRuleField(rule.id, 'return_instructions', e.target.value)}
                                        />
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
