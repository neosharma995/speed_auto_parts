import React, { useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Mail, Lock, Eye, EyeOff, ArrowRight, Truck } from 'lucide-react';
import { useLanguage } from '@/Context/LanguageContext';

export default function SupplierLogin({ status, canResetPassword = true }) {
    const { t } = useLanguage();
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
        <GuestLayout
            mode="login"
            switchText={t('auth_new_supplier')}
            switchHref="/supplier/register"
            switchLabel={t('auth_supplier_sign_up')}
        >
            <Head title={`${t('auth_supplier_sign_in')} | SPEED AUTOS PARTS`} />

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
                    <Truck size={13} /> {t('auth_supplier_portal_badge')}
                </div>
                <h2 className="auth-form-card-title">{t('auth_supplier_sign_in')}</h2>
                <p className="auth-form-card-subtitle">
                    {t('auth_supplier_sign_in_sub')}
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
                        <span className="auth-input-icon"><Mail size={16} /></span>
                        <input
                            type="email"
                            name="email"
                            placeholder={t('auth_business_email_placeholder')}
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
                        <span className="auth-input-icon"><Lock size={16} /></span>
                        <input
                            type={showPassword ? 'text' : 'password'}
                            name="password"
                            placeholder={t('auth_password_placeholder')}
                            value={data.password}
                            className={`auth-input ${errors.password ? 'auth-input--error' : ''}`}
                            autoComplete="current-password"
                            required
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <button type="button" className="auth-input-action" onClick={() => setShowPassword(!showPassword)}>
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
                        <span>{t('auth_remember_me')}</span>
                    </label>

                    {canResetPassword && (
                        <Link href="/forgot-password" className="auth-form-link">
                            {t('auth_forgot_password')}
                        </Link>
                    )}
                </div>

                <button type="submit" className="auth-submit-btn" disabled={processing}>
                    <ArrowRight size={18} />
                    <span>{processing ? t('auth_signing_in') : t('auth_supplier_sign_in_btn')}</span>
                </button>

                <div className="auth-footer-prompt" style={{ marginTop: '20px' }}>
                    {t('auth_new_supplier')}{' '}
                    <Link href="/supplier/register">
                        {t('auth_supplier_sign_up')} <ArrowRight size={13} />
                    </Link>
                </div>

                <div style={{ marginTop: '14px', paddingTop: '14px', borderTop: '1px solid #E5E7EB', textAlign: 'center', fontSize: '13px', color: '#64748B' }}>
                    {t('auth_shopping_for_parts')}{' '}
                    <Link href="/login" style={{ color: '#151515', fontWeight: 700 }}>
                        {t('auth_customer_sign_in')} →
                    </Link>
                </div>
            </form>
        </GuestLayout>
    );
}
