import React, { useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Mail, Lock, Eye, EyeOff, ArrowRight, Truck } from 'lucide-react';

export default function SupplierLogin({ status, canResetPassword = true }) {
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    useEffect(() => {
        return () => {
            reset('password');
        };
    }, []);

    const submit = (e) => {
        e.preventDefault();
        post('/supplier/login');
    };

    return (
        <GuestLayout mode="login">
            <Head title="Supplier Sign In | SPEED AUTOS PARTS" />

            <div className="auth-form-card-header">
                <div
                    style={{
                        display: 'inline-flex',
                        alignItems: 'center',
                        gap: '6px',
                        padding: '4px 10px',
                        borderRadius: '999px',
                        backgroundColor: '#FFF7ED',
                        color: '#C2410C',
                        fontSize: '11px',
                        fontWeight: 800,
                        textTransform: 'uppercase',
                        letterSpacing: '0.05em',
                        marginBottom: '8px',
                    }}
                >
                    <Truck size={13} /> Supplier Partner Portal
                </div>
                <h2 className="auth-form-card-title">Supplier Sign In</h2>
                <p className="auth-form-card-subtitle">
                    Access your B2B supplier inventory, stock lots, and pricing portal
                </p>
            </div>

            {status && (
                <div style={{ color: '#168A35', fontSize: '13px', marginBottom: '16px', fontWeight: 600 }}>
                    {status}
                </div>
            )}

            <form onSubmit={submit}>
                <div className="auth-form-group">
                    <div className="auth-input-wrap">
                        <span className="auth-input-icon">
                            <Mail size={16} />
                        </span>
                        <input
                            type="email"
                            name="email"
                            placeholder="Business Email Address"
                            value={data.email}
                            className={`auth-input auth-input--no-action ${errors.email ? 'auth-input--error' : ''}`}
                            autoComplete="username"
                            required
                            onChange={(e) => setData('email', e.target.value)}
                        />
                    </div>
                    {errors.email && <span className="auth-form-error">{errors.email}</span>}
                </div>

                <div className="auth-form-group">
                    <div className="auth-input-wrap">
                        <span className="auth-input-icon">
                            <Lock size={16} />
                        </span>
                        <input
                            type={showPassword ? 'text' : 'password'}
                            name="password"
                            placeholder="Password"
                            value={data.password}
                            className={`auth-input ${errors.password ? 'auth-input--error' : ''}`}
                            autoComplete="current-password"
                            required
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <button
                            type="button"
                            className="auth-input-action"
                            onClick={() => setShowPassword(!showPassword)}
                            title={showPassword ? 'Hide password' : 'Show password'}
                            aria-label={showPassword ? 'Hide password' : 'Show password'}
                        >
                            {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                        </button>
                    </div>
                    {errors.password && <span className="auth-form-error">{errors.password}</span>}
                </div>

                <div className="auth-meta-row">
                    <label className="auth-checkbox-label">
                        <input
                            type="checkbox"
                            name="remember"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                        />
                        <span>Remember me</span>
                    </label>

                    {canResetPassword && (
                        <Link href="/forgot-password" className="auth-form-link">
                            Forgot Password?
                        </Link>
                    )}
                </div>

                <button
                    type="submit"
                    className="auth-submit-btn"
                    disabled={processing}
                >
                    <ArrowRight size={18} />
                    <span>{processing ? 'Signing In...' : 'Sign In to Supplier Portal'}</span>
                </button>

                <div className="auth-footer-prompt" style={{ marginTop: '20px' }}>
                    New automotive supplier?{' '}
                    <Link href="/supplier/register">
                        Supplier Sign Up <ArrowRight size={13} />
                    </Link>
                </div>

                <div
                    style={{
                        marginTop: '14px',
                        paddingTop: '14px',
                        borderTop: '1px solid #E5E7EB',
                        textAlign: 'center',
                        fontSize: '13px',
                        color: '#64748B',
                    }}
                >
                    Shopping for spare parts?{' '}
                    <Link href="/login" style={{ color: '#151515', fontWeight: 700 }}>
                        Customer Sign In →
                    </Link>
                </div>
            </form>
        </GuestLayout>
    );
}
