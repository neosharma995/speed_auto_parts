import React, { useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { User, Mail, Phone, Lock, Eye, EyeOff, ArrowRight, ShieldCheck, ArrowLeft, RefreshCw } from 'lucide-react';
import { useLanguage } from '@/Context/LanguageContext';
import axios from 'axios';

export default function Register() {
    const { t } = useLanguage();
    const [step, setStep] = useState('details'); // 'details' | 'otp'
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);
    const [sendingOtp, setSendingOtp] = useState(false);
    const [otpMessage, setOtpMessage] = useState('');
    const [localErrors, setLocalErrors] = useState({});
    const [resendCooldown, setResendCooldown] = useState(0);

    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
        otp: '',
    });

    useEffect(() => {
        return () => {
            reset('password', 'password_confirmation', 'otp');
        };
    }, []);

    useEffect(() => {
        if (resendCooldown <= 0) return undefined;
        const timer = setTimeout(() => setResendCooldown((prev) => prev - 1), 1000);
        return () => clearTimeout(timer);
    }, [resendCooldown]);

    const mergedErrors = { ...localErrors, ...errors };

    const handleSendOtp = async (e) => {
        if (e) e.preventDefault();
        setLocalErrors({});
        setOtpMessage('');
        setSendingOtp(true);

        try {
            const res = await axios.post('/register/send-otp', {
                name: data.name,
                email: data.email,
                phone: data.phone,
                password: data.password,
                password_confirmation: data.password_confirmation,
            });

            if (res.data.success) {
                setOtpMessage(res.data.message || 'Verification OTP sent to your email.');
                setStep('otp');
                setResendCooldown(30);
            }
        } catch (err) {
            if (err.response?.status === 422 && err.response?.data?.errors) {
                const flat = {};
                Object.entries(err.response.data.errors).forEach(([k, v]) => {
                    flat[k] = Array.isArray(v) ? v[0] : v;
                });
                setLocalErrors(flat);
            } else {
                setLocalErrors({
                    general: err.response?.data?.message || 'Unable to send verification OTP. Please try again.',
                });
            }
        } finally {
            setSendingOtp(false);
        }
    };

    const handleVerifyAndRegister = (e) => {
        e.preventDefault();
        setLocalErrors({});
        post('/register');
    };

    return (
        <GuestLayout mode="register">
            <Head title={`${t('auth_customer_sign_up')} | SPEED AUTOS PARTS`} />

            <div className="auth-form-card-header">
                <h2 className="auth-form-card-title">
                    {step === 'otp' ? t('auth_verify_email') : t('auth_customer_sign_up')}
                </h2>
                <p className="auth-form-card-subtitle">
                    {step === 'otp'
                        ? `${t('auth_otp_sent_to')} ${data.email}`
                        : t('auth_customer_sign_up_sub')}
                </p>
            </div>

            {mergedErrors.general && (
                <div style={{ backgroundColor: '#FFF1F2', color: '#D93025', border: '1px solid #FECDD3', borderRadius: '6px', padding: '10px 12px', fontSize: '12px', fontWeight: 600, marginBottom: '14px' }}>
                    {mergedErrors.general}
                </div>
            )}

            {otpMessage && step === 'otp' && (
                <div style={{ backgroundColor: '#ECFDF5', color: '#065F46', border: '1px solid #A7F3D0', borderRadius: '6px', padding: '10px 12px', fontSize: '12px', fontWeight: 600, marginBottom: '14px' }}>
                    {otpMessage}
                </div>
            )}

            {step === 'details' ? (
                <form onSubmit={handleSendOtp}>
                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><User size={16} /></span>
                            <input
                                type="text"
                                name="name"
                                placeholder={t('auth_full_name_placeholder')}
                                value={data.name}
                                className={`auth-input auth-input--no-action ${mergedErrors.name ? 'auth-input--error' : ''}`}
                                autoComplete="name"
                                required
                                onChange={(e) => setData('name', e.target.value)}
                            />
                        </div>
                        {mergedErrors.name && <span className="auth-form-error">{mergedErrors.name}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><Mail size={16} /></span>
                            <input
                                type="email"
                                name="email"
                                placeholder={`${t('auth_email_placeholder')} *`}
                                value={data.email}
                                className={`auth-input auth-input--no-action ${mergedErrors.email ? 'auth-input--error' : ''}`}
                                autoComplete="username"
                                required
                                onChange={(e) => setData('email', e.target.value)}
                            />
                        </div>
                        {mergedErrors.email && <span className="auth-form-error">{mergedErrors.email}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><Phone size={16} /></span>
                            <input
                                type="tel"
                                name="phone"
                                placeholder={t('auth_phone_optional_placeholder')}
                                value={data.phone}
                                className={`auth-input auth-input--no-action ${mergedErrors.phone ? 'auth-input--error' : ''}`}
                                autoComplete="tel"
                                onChange={(e) => setData('phone', e.target.value)}
                            />
                        </div>
                        {mergedErrors.phone && <span className="auth-form-error">{mergedErrors.phone}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><Lock size={16} /></span>
                            <input
                                type={showPassword ? 'text' : 'password'}
                                name="password"
                                placeholder={`${t('auth_password_placeholder')} *`}
                                value={data.password}
                                className={`auth-input ${mergedErrors.password ? 'auth-input--error' : ''}`}
                                autoComplete="new-password"
                                required
                                onChange={(e) => setData('password', e.target.value)}
                            />
                            <button type="button" className="auth-input-action" onClick={() => setShowPassword(!showPassword)}>
                                {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                            </button>
                        </div>
                        {mergedErrors.password && <span className="auth-form-error">{mergedErrors.password}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><Lock size={16} /></span>
                            <input
                                type={showConfirmPassword ? 'text' : 'password'}
                                name="password_confirmation"
                                placeholder={t('auth_confirm_password_placeholder')}
                                value={data.password_confirmation}
                                className={`auth-input ${mergedErrors.password_confirmation ? 'auth-input--error' : ''}`}
                                autoComplete="new-password"
                                required
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                            />
                            <button type="button" className="auth-input-action" onClick={() => setShowConfirmPassword(!showConfirmPassword)}>
                                {showConfirmPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                            </button>
                        </div>
                        {mergedErrors.password_confirmation && <span className="auth-form-error">{mergedErrors.password_confirmation}</span>}
                    </div>

                    <button type="submit" className="auth-submit-btn" disabled={sendingOtp} style={{ marginTop: '8px' }}>
                        <Mail size={17} />
                        <span>{sendingOtp ? t('auth_sending_otp') : t('auth_send_otp')}</span>
                    </button>

                    <div className="auth-footer-prompt" style={{ marginTop: '20px' }}>
                        {t('auth_already_customer_account')}{' '}
                        <Link href="/login">
                            {t('auth_customer_sign_in')} <ArrowRight size={13} />
                        </Link>
                    </div>

                    <div style={{ marginTop: '14px', paddingTop: '14px', borderTop: '1px solid #E5E7EB', textAlign: 'center', fontSize: '13px', color: '#64748B' }}>
                        {t('auth_want_to_sell_supplier')}{' '}
                        <Link href="/supplier/register" style={{ color: '#F36B16', fontWeight: 700 }}>
                            {t('auth_supplier_sign_up')} →
                        </Link>
                    </div>
                </form>
            ) : (
                <form onSubmit={handleVerifyAndRegister}>
                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon"><ShieldCheck size={16} /></span>
                            <input
                                type="text"
                                name="otp"
                                inputMode="numeric"
                                maxLength={6}
                                placeholder={t('auth_otp_input_placeholder')}
                                value={data.otp}
                                className={`auth-input auth-input--no-action ${mergedErrors.otp ? 'auth-input--error' : ''}`}
                                style={{ letterSpacing: '6px', fontWeight: 700, fontSize: '16px' }}
                                required
                                autoFocus
                                onChange={(e) => setData('otp', e.target.value.replace(/\D/g, '').slice(0, 6))}
                            />
                        </div>
                        {mergedErrors.otp && <span className="auth-form-error">{mergedErrors.otp}</span>}
                    </div>

                    <button type="submit" className="auth-submit-btn" disabled={processing || data.otp.length !== 6} style={{ marginTop: '8px' }}>
                        <ArrowRight size={18} />
                        <span>{processing ? t('auth_creating_account') : t('auth_verify_create_customer')}</span>
                    </button>

                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: '16px', fontSize: '13px' }}>
                        <button
                            type="button"
                            onClick={() => { setStep('details'); setLocalErrors({}); }}
                            style={{ background: 'none', border: 'none', color: '#64748B', cursor: 'pointer', display: 'inline-flex', alignItems: 'center', gap: '5px', fontWeight: 600 }}
                        >
                            <ArrowLeft size={14} /> {t('auth_edit_details')}
                        </button>
                        <button
                            type="button"
                            disabled={sendingOtp || resendCooldown > 0}
                            onClick={handleSendOtp}
                            style={{ background: 'none', border: 'none', color: resendCooldown > 0 ? '#94A3B8' : '#F36B16', cursor: resendCooldown > 0 ? 'not-allowed' : 'pointer', display: 'inline-flex', alignItems: 'center', gap: '5px', fontWeight: 700 }}
                        >
                            <RefreshCw size={13} />
                            {resendCooldown > 0 ? `${t('auth_resend_otp')} (${resendCooldown}s)` : t('auth_resend_otp')}
                        </button>
                    </div>
                </form>
            )}
        </GuestLayout>
    );
}
