import React, { useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import {
    Building2,
    User,
    Mail,
    Phone,
    Globe,
    FileText,
    Lock,
    Eye,
    EyeOff,
    ArrowRight,
    ShieldCheck,
    ArrowLeft,
    RefreshCw,
    Truck,
} from 'lucide-react';
import axios from 'axios';

export default function SupplierRegister() {
    const [step, setStep] = useState('details'); // 'details' | 'otp'
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);
    const [sendingOtp, setSendingOtp] = useState(false);
    const [otpMessage, setOtpMessage] = useState('');
    const [localErrors, setLocalErrors] = useState({});
    const [resendCooldown, setResendCooldown] = useState(0);

    const { data, setData, post, processing, errors, reset } = useForm({
        company_name: '',
        name: '',
        email: '',
        phone: '',
        country_code: 'AE',
        tax_id: '',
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
            const res = await axios.post('/supplier/register/send-otp', {
                company_name: data.company_name,
                name: data.name,
                email: data.email,
                phone: data.phone,
                country_code: data.country_code,
                tax_id: data.tax_id,
                password: data.password,
                password_confirmation: data.password_confirmation,
            });

            if (res.data.success) {
                setOtpMessage(res.data.message || 'Verification OTP sent to your business email.');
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
        post('/supplier/register');
    };

    return (
        <GuestLayout mode="register">
            <Head title="Supplier Sign Up | SPEED AUTOS PARTS" />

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
                    <Truck size={13} /> Supplier Partner Onboarding
                </div>
                <h2 className="auth-form-card-title">
                    {step === 'otp' ? 'Verify Business Email' : 'Supplier Sign Up'}
                </h2>
                <p className="auth-form-card-subtitle">
                    {step === 'otp'
                        ? `Enter the 6-digit OTP sent to ${data.email}`
                        : 'Register your company to supply spare parts on SpeedAutoParts'}
                </p>
            </div>

            {mergedErrors.general && (
                <div
                    style={{
                        backgroundColor: '#FFF1F2',
                        color: '#D93025',
                        border: '1px solid #FECDD3',
                        borderRadius: '6px',
                        padding: '10px 12px',
                        fontSize: '12px',
                        fontWeight: 600,
                        marginBottom: '14px',
                    }}
                >
                    {mergedErrors.general}
                </div>
            )}

            {otpMessage && step === 'otp' && (
                <div
                    style={{
                        backgroundColor: '#ECFDF5',
                        color: '#065F46',
                        border: '1px solid #A7F3D0',
                        borderRadius: '6px',
                        padding: '10px 12px',
                        fontSize: '12px',
                        fontWeight: 600,
                        marginBottom: '14px',
                    }}
                >
                    {otpMessage}
                </div>
            )}

            {step === 'details' ? (
                <form onSubmit={handleSendOtp}>
                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <Building2 size={16} />
                            </span>
                            <input
                                type="text"
                                name="company_name"
                                placeholder="Company / Legal Business Name *"
                                value={data.company_name}
                                className={`auth-input auth-input--no-action ${mergedErrors.company_name ? 'auth-input--error' : ''}`}
                                required
                                onChange={(e) => setData('company_name', e.target.value)}
                            />
                        </div>
                        {mergedErrors.company_name && <span className="auth-form-error">{mergedErrors.company_name}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <User size={16} />
                            </span>
                            <input
                                type="text"
                                name="name"
                                placeholder="Primary Contact Full Name *"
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
                            <span className="auth-input-icon">
                                <Mail size={16} />
                            </span>
                            <input
                                type="email"
                                name="email"
                                placeholder="Business Email Address *"
                                value={data.email}
                                className={`auth-input auth-input--no-action ${mergedErrors.email ? 'auth-input--error' : ''}`}
                                autoComplete="username"
                                required
                                onChange={(e) => setData('email', e.target.value)}
                            />
                        </div>
                        {mergedErrors.email && <span className="auth-form-error">{mergedErrors.email}</span>}
                    </div>

                    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '10px' }}>
                        <div className="auth-form-group">
                            <div className="auth-input-wrap">
                                <span className="auth-input-icon">
                                    <Phone size={16} />
                                </span>
                                <input
                                    type="tel"
                                    name="phone"
                                    placeholder="Business Phone *"
                                    value={data.phone}
                                    className={`auth-input auth-input--no-action ${mergedErrors.phone ? 'auth-input--error' : ''}`}
                                    autoComplete="tel"
                                    required
                                    onChange={(e) => setData('phone', e.target.value)}
                                />
                            </div>
                            {mergedErrors.phone && <span className="auth-form-error">{mergedErrors.phone}</span>}
                        </div>

                        <div className="auth-form-group">
                            <div className="auth-input-wrap">
                                <span className="auth-input-icon">
                                    <Globe size={16} />
                                </span>
                                <select
                                    name="country_code"
                                    value={data.country_code}
                                    className="auth-input auth-input--no-action"
                                    onChange={(e) => setData('country_code', e.target.value)}
                                >
                                    <option value="AE">UAE (AE)</option>
                                    <option value="SA">Saudi Arabia (SA)</option>
                                    <option value="DE">Germany (DE)</option>
                                    <option value="FR">France (FR)</option>
                                    <option value="GB">United Kingdom (GB)</option>
                                    <option value="US">United States (US)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <FileText size={16} />
                            </span>
                            <input
                                type="text"
                                name="tax_id"
                                placeholder="Tax / VAT / Trade License ID (Optional)"
                                value={data.tax_id}
                                className="auth-input auth-input--no-action"
                                onChange={(e) => setData('tax_id', e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <Lock size={16} />
                            </span>
                            <input
                                type={showPassword ? 'text' : 'password'}
                                name="password"
                                placeholder="Password *"
                                value={data.password}
                                className={`auth-input ${mergedErrors.password ? 'auth-input--error' : ''}`}
                                autoComplete="new-password"
                                required
                                onChange={(e) => setData('password', e.target.value)}
                            />
                            <button
                                type="button"
                                className="auth-input-action"
                                onClick={() => setShowPassword(!showPassword)}
                                title={showPassword ? 'Hide password' : 'Show password'}
                            >
                                {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                            </button>
                        </div>
                        {mergedErrors.password && <span className="auth-form-error">{mergedErrors.password}</span>}
                    </div>

                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <Lock size={16} />
                            </span>
                            <input
                                type={showConfirmPassword ? 'text' : 'password'}
                                name="password_confirmation"
                                placeholder="Confirm Password *"
                                value={data.password_confirmation}
                                className={`auth-input ${mergedErrors.password_confirmation ? 'auth-input--error' : ''}`}
                                autoComplete="new-password"
                                required
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                            />
                            <button
                                type="button"
                                className="auth-input-action"
                                onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                                title={showConfirmPassword ? 'Hide password' : 'Show password'}
                            >
                                {showConfirmPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                            </button>
                        </div>
                        {mergedErrors.password_confirmation && (
                            <span className="auth-form-error">{mergedErrors.password_confirmation}</span>
                        )}
                    </div>

                    <button
                        type="submit"
                        className="auth-submit-btn"
                        disabled={sendingOtp}
                        style={{ marginTop: '8px' }}
                    >
                        <Mail size={17} />
                        <span>{sendingOtp ? 'Sending OTP...' : 'Send Business Verification OTP'}</span>
                    </button>

                    <div className="auth-footer-prompt" style={{ marginTop: '20px' }}>
                        Already registered as a supplier?{' '}
                        <Link href="/supplier/login">
                            Supplier Sign In <ArrowRight size={13} />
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
                        Looking to buy spare parts?{' '}
                        <Link href="/register" style={{ color: '#151515', fontWeight: 700 }}>
                            Customer Sign Up →
                        </Link>
                    </div>
                </form>
            ) : (
                <form onSubmit={handleVerifyAndRegister}>
                    <div className="auth-form-group">
                        <div className="auth-input-wrap">
                            <span className="auth-input-icon">
                                <ShieldCheck size={16} />
                            </span>
                            <input
                                type="text"
                                name="otp"
                                inputMode="numeric"
                                maxLength={6}
                                placeholder="Enter 6-Digit Email OTP *"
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

                    <button
                        type="submit"
                        className="auth-submit-btn"
                        disabled={processing || data.otp.length !== 6}
                        style={{ marginTop: '8px' }}
                    >
                        <ArrowRight size={18} />
                        <span>{processing ? 'Creating Supplier Account...' : 'Verify OTP & Complete Supplier Sign Up'}</span>
                    </button>

                    <div
                        style={{
                            display: 'flex',
                            justifyContent: 'space-between',
                            alignItems: 'center',
                            marginTop: '16px',
                            fontSize: '13px',
                        }}
                    >
                        <button
                            type="button"
                            onClick={() => {
                                setStep('details');
                                setLocalErrors({});
                            }}
                            style={{
                                background: 'none',
                                border: 'none',
                                color: '#64748B',
                                cursor: 'pointer',
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: '5px',
                                fontWeight: 600,
                            }}
                        >
                            <ArrowLeft size={14} /> Edit Details
                        </button>

                        <button
                            type="button"
                            disabled={sendingOtp || resendCooldown > 0}
                            onClick={handleSendOtp}
                            style={{
                                background: 'none',
                                border: 'none',
                                color: resendCooldown > 0 ? '#94A3B8' : '#F36B16',
                                cursor: resendCooldown > 0 ? 'not-allowed' : 'pointer',
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: '5px',
                                fontWeight: 700,
                            }}
                        >
                            <RefreshCw size={13} />
                            {resendCooldown > 0 ? `Resend OTP (${resendCooldown}s)` : 'Resend OTP'}
                        </button>
                    </div>
                </form>
            )}
        </GuestLayout>
    );
}
