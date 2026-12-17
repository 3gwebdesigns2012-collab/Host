<?php

namespace App\Services\Remitova;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DomainAvailabilityService
{
    public const SUPPORTED_TLDS = ['com', 'net', 'org', 'co.ke', 'africa', 'io', 'dev', 'app', 'co.uk', 'com.au', 'ae', 'co.za'];

    /** @return array{domain:string,status:string,message:string,checked_at:string,provider:string} */
    public function check(string $label, string $tld): array
    {
        $label = strtolower(trim($label));
        $tld = strtolower(ltrim(trim($tld), '.'));
        abort_unless(in_array($tld, self::SUPPORTED_TLDS, true), 422, 'That domain extension is not supported yet.');
        abort_unless(strlen($label) <= 63 && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label) === 1, 422, 'Enter a valid domain name without spaces or punctuation.');

        $domain = $label.'.'.$tld;
        $status = 'unknown';
        $message = 'The registry could not confirm availability. Please try again or contact support.';

        try {
            $response = Http::acceptJson()
                ->withUserAgent('Remitova Domain Search/1.0')
                ->timeout(8)
                ->get('https://rdap.org/domain/'.rawurlencode($domain));

            if ($response->successful()) {
                $status = 'registered';
                $message = 'This domain appears to be registered. Check another name or extension.';
            } elseif ($response->status() === 404) {
                $status = 'available';
                $message = 'The registry reports no matching registration. Confirm with a registrar before purchase.';
            }
        } catch (\Throwable) {
            $status = 'unknown';
        }

        return [
            'domain' => $domain,
            'status' => $status,
            'message' => $message,
            'checked_at' => now()->toIso8601String(),
            'provider' => 'rdap',
        ];
    }
}
