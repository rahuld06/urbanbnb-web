<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Company and support details, editable in the admin panel and falling back to
 * config/company.php. Everything that shows a phone number or prints an invoice
 * reads from here, so changing it in one place changes it everywhere.
 */
final class Company
{
    /** @return array{phone: string, whatsapp: string, email: string, hours: string} */
    public static function support(): array
    {
        return [
            'phone' => (string) Settings::text('support_phone'),
            'whatsapp' => preg_replace('/\D+/', '', (string) Settings::text('support_whatsapp')),
            'email' => (string) Settings::text('support_email'),
            'hours' => (string) Settings::text('support_hours'),
        ];
    }

    /** @return array<string, string|null> frozen onto each invoice at issue time */
    public static function issuer(): array
    {
        $support = self::support();

        return [
            'legal_name' => Settings::text('company_legal_name') ?? config('company.legal_name'),
            'address' => Settings::text('company_address') ?? config('company.address'),
            'gstin' => Settings::text('company_gstin'),
            'pan' => Settings::text('company_pan'),
            'cin' => Settings::text('company_cin'),
            'state' => config('company.state'),
            'support_email' => $support['email'],
            'support_phone' => $support['phone'],
        ];
    }

    public static function whatsappLink(?string $message = null): string
    {
        $number = self::support()['whatsapp'];

        return 'https://wa.me/'.$number.($message ? '?text='.rawurlencode($message) : '');
    }

    public static function telLink(): string
    {
        return 'tel:'.preg_replace('/[^\d+]/', '', self::support()['phone']);
    }
}
