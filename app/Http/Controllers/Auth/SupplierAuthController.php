<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\SupplierProfile;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class SupplierAuthController extends Controller
{
    public function __construct(
        protected EmailOtpService $otpService
    ) {}

    public function showLogin(): Response
    {
        return Inertia::render('Auth/SupplierLogin', [
            'status' => session('status'),
            'canResetPassword' => true,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $request->session()->regenerate();
        $user = Auth::user();

        if (($user->status ?? 'active') === 'suspended') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Your supplier account has been suspended. Please contact the administrator.',
            ]);
        }

        if (! $user->isSupplier()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This sign-in page is for Supplier accounts only. Customers and staff should use the main Sign In page.',
            ]);
        }

        return redirect()->intended(route('supplier.dashboard'));
    }

    public function showRegister(): Response
    {
        return Inertia::render('Auth/SupplierRegister');
    }

    public function sendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone' => ['required', 'string', 'max:25'],
            'country_code' => ['nullable', 'string', 'max:5'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        try {
            $this->otpService->sendOtp(
                email: $validated['email'],
                purpose: 'supplier_register',
                recipientName: $validated['name']
            );
        } catch (\Throwable $e) {
            Log::error('Supplier registration OTP email failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Could not send verification OTP email. Please verify your SMTP mail settings in .env.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'A 6-digit verification OTP has been sent to ' . $validated['email'] . '.',
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone' => ['required', 'string', 'max:25'],
            'country_code' => ['nullable', 'string', 'max:5'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $this->otpService->verifyOtp(
            email: $validated['email'],
            purpose: 'supplier_register',
            code: (string) $validated['otp'],
            consume: true
        );

        if (! $verification['valid']) {
            throw ValidationException::withMessages([
                'otp' => $verification['message'],
            ]);
        }

        $user = User::create([
            'name' => $validated['name'],
            'company_name' => $validated['company_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        $supplierRole = Role::firstOrCreate(['name' => UserRole::Supplier->value, 'guard_name' => 'web']);
        $user->assignRole($supplierRole);

        $countryCode = strtoupper(trim((string) ($validated['country_code'] ?? 'AE')));
        $countryNames = [
            'AE' => 'United Arab Emirates',
            'SA' => 'Saudi Arabia',
            'DE' => 'Germany',
            'FR' => 'France',
            'US' => 'United States',
            'GB' => 'United Kingdom',
        ];

        SupplierProfile::create([
            'user_id' => $user->id,
            'approval_status' => 'pending',
            'country_code' => $countryCode,
            'country_name' => $countryNames[$countryCode] ?? $countryCode,
            'tax_id' => $validated['tax_id'] ?? null,
            'address' => $validated['address'] ?? null,
            'currency_code' => 'AED',
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('supplier.dashboard'))->with(
            'success',
            'Supplier account created! Your business profile is pending admin approval.'
        );
    }
}
