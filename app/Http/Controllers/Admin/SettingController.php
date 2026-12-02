<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegionalPricingRule;
use App\Models\Setting;
use App\Models\TaxClass;
use App\Services\DynamicMailConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function __construct(
        protected DynamicMailConfigService $mailConfigService
    ) {}

    public function index(Request $request): Response
    {
        $settingsList = Setting::all()->pluck('value', 'key')->toArray();
        unset($settingsList['mail_password']);

        $taxClasses = TaxClass::query()
            ->with(['rates'])
            ->withCount('products')
            ->get();

        $regionalRules = Schema::hasTable('regional_pricing_rules')
            ? RegionalPricingRule::orderByDesc('is_default')->orderBy('country_name')->get()
            : collect();

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settingsList,
            'smtpSettings' => $this->mailConfigService->getMaskedSettingsForUi(),
            'taxClasses' => $taxClasses,
            'regionalRules' => $regionalRules,
            'initialTab' => $request->query('tab', 'store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'site_logo_file' => ['nullable', 'image', 'max:4096'],
            'footer_logo_file' => ['nullable', 'image', 'max:4096'],
        ]);

        $inputs = $request->except(['_token', 'site_logo_file', 'footer_logo_file', 'mail_password']);

        if ($request->hasFile('site_logo_file')) {
            $path = $request->file('site_logo_file')->store('branding', 'public');
            $inputs['site_logo'] = '/storage/' . $path;
        }

        if ($request->hasFile('footer_logo_file')) {
            $path = $request->file('footer_logo_file')->store('branding', 'public');
            $inputs['footer_logo'] = '/storage/' . $path;
        }

        foreach ($inputs as $key => $value) {
            Setting::set($key, $value ?? '');
        }

        return back()->with('success', 'Store configuration settings saved.');
    }

    public function saveSmtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mail_mailer' => ['required', 'in:smtp,log,sendmail'],
            'mail_host' => ['required_if:mail_mailer,smtp', 'nullable', 'string', 'max:255'],
            'mail_port' => ['required_if:mail_mailer,smtp', 'nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['required', 'string', 'max:255'],
        ]);

        $this->mailConfigService->saveSettings($validated);

        return back()->with('success', 'SMTP & Email settings saved and applied immediately.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ]);

        if (! app()->runningUnitTests()) {
            $this->mailConfigService->apply(true);
        }

        try {
            Mail::raw(
                "This is a test email from SPEED AUTOS PARTS confirming that your dashboard SMTP settings are working properly.\n\nSent at: " . now()->toDateTimeString(),
                function ($message) use ($validated) {
                    $message->to($validated['test_email'])
                        ->subject('SPEED AUTOS PARTS — SMTP Configuration Test');
                }
            );

            return back()->with('success', "Test email sent successfully to {$validated['test_email']}.");
        } catch (\Throwable $e) {
            return back()->withErrors([
                'test_email' => 'Failed to send test email: ' . $e->getMessage(),
            ]);
        }
    }
}
