<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class DynamicMailConfigService
{
    /**
     * Apply dashboard-saved SMTP settings to Laravel's runtime mail configuration.
     */
    public function apply(bool $force = false): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        // Preserve PHPUnit's array mailer unless explicitly forced (e.g. during explicit SMTP test/save)
        if (! $force && app()->runningUnitTests() && config('mail.default') === 'array') {
            return;
        }

        $mailer = trim((string) Setting::get('mail_mailer', ''));
        $host = trim((string) Setting::get('mail_host', ''));
        $port = trim((string) Setting::get('mail_port', ''));
        $username = trim((string) Setting::get('mail_username', ''));
        $encryptedPassword = (string) Setting::get('mail_password', '');
        $encryption = trim((string) Setting::get('mail_encryption', ''));
        $fromAddress = trim((string) Setting::get('mail_from_address', ''));
        $fromName = trim((string) Setting::get('mail_from_name', ''));

        if ($mailer === '' && $host === '' && $fromAddress === '') {
            return;
        }

        if ($mailer !== '') {
            config(['mail.default' => $mailer]);
        }

        if ($host !== '') {
            config(['mail.mailers.smtp.host' => $host]);
        }

        if ($port !== '') {
            config(['mail.mailers.smtp.port' => (int) $port]);
        }

        if ($username !== '') {
            config(['mail.mailers.smtp.username' => $username]);
        }

        if ($encryptedPassword !== '') {
            config(['mail.mailers.smtp.password' => $this->decryptPassword($encryptedPassword)]);
        }

        if ($encryption !== '') {
            $scheme = match (strtolower($encryption)) {
                'ssl', 'smtps' => 'smtps',
                'tls', 'starttls' => 'smtp',
                'none', 'null' => null,
                default => strtolower($encryption),
            };
            config([
                'mail.mailers.smtp.encryption' => strtolower($encryption) === 'none' ? null : strtolower($encryption),
                'mail.mailers.smtp.scheme' => $scheme,
            ]);
        }

        if ($fromAddress !== '') {
            config(['mail.from.address' => $fromAddress]);
        }

        if ($fromName !== '') {
            config(['mail.from.name' => $fromName]);
        }

        // Purge resolved mailer so new SMTP settings take effect immediately
        try {
            Mail::purge('smtp');
        } catch (\Throwable) {
            // Ignore if mail manager is not yet resolved
        }
    }

    /**
     * Persist SMTP settings to the settings table (encrypting password if provided).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data): void
    {
        Setting::set('mail_mailer', trim((string) ($data['mail_mailer'] ?? 'smtp')));
        Setting::set('mail_host', trim((string) ($data['mail_host'] ?? '')));
        Setting::set('mail_port', (string) ((int) ($data['mail_port'] ?? 587)));
        Setting::set('mail_username', trim((string) ($data['mail_username'] ?? '')));
        Setting::set('mail_encryption', trim((string) ($data['mail_encryption'] ?? 'tls')));
        Setting::set('mail_from_address', trim((string) ($data['mail_from_address'] ?? '')));
        Setting::set('mail_from_name', trim((string) ($data['mail_from_name'] ?? '')));

        $password = (string) ($data['mail_password'] ?? '');
        if ($password !== '') {
            Setting::set('mail_password', Crypt::encryptString($password));
        }

        $this->apply(true);
    }

    /**
     * Return safe SMTP settings for the Admin UI (never exposing raw password).
     *
     * @return array<string, mixed>
     */
    public function getMaskedSettingsForUi(): array
    {
        $savedPassword = (string) Setting::get('mail_password', '');

        return [
            'mail_mailer' => (string) (Setting::get('mail_mailer') ?: config('mail.default', 'smtp')),
            'mail_host' => (string) (Setting::get('mail_host') ?: config('mail.mailers.smtp.host', '')),
            'mail_port' => (string) (Setting::get('mail_port') ?: config('mail.mailers.smtp.port', 587)),
            'mail_username' => (string) (Setting::get('mail_username') ?: config('mail.mailers.smtp.username', '')),
            'mail_encryption' => (string) (Setting::get('mail_encryption') ?: (config('mail.mailers.smtp.encryption') ?: 'tls')),
            'mail_from_address' => (string) (Setting::get('mail_from_address') ?: config('mail.from.address', '')),
            'mail_from_name' => (string) (Setting::get('mail_from_name') ?: config('mail.from.name', 'SPEED AUTOS PARTS')),
            'has_password' => $savedPassword !== '' || ! empty(config('mail.mailers.smtp.password')),
        ];
    }

    private function decryptPassword(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
    }
}
