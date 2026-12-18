<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NewsletterService
{
    public function subscribe(string $email, ?string $name = null): NewsletterSubscriber
    {
        $driver = config('services.newsletter.driver', 'database');
        $externalId = null;
        $provider = 'database';

        if ($driver === 'mailchimp') {
            $externalId = $this->syncMailchimp($email, $name);
            if ($externalId) {
                $provider = 'mailchimp';
            }
        } elseif ($driver === 'sendgrid') {
            $externalId = $this->syncSendGrid($email, $name);
            if ($externalId) {
                $provider = 'sendgrid';
            }
        }

        return NewsletterSubscriber::updateOrCreate(
            ['email' => strtolower(trim($email))],
            [
                'name' => $name,
                'status' => 'subscribed',
                'provider' => $provider,
                'external_id' => $externalId,
                'subscribed_at' => now(),
            ]
        );
    }

    private function syncMailchimp(string $email, ?string $name): ?string
    {
        $apiKey = config('services.newsletter.mailchimp.api_key');
        $listId = config('services.newsletter.mailchimp.list_id');
        $dc = config('services.newsletter.mailchimp.server_prefix', 'us21');

        if (empty($apiKey) || empty($listId)) {
            return null;
        }

        try {
            $hash = md5(strtolower(trim($email)));
            $response = Http::withBasicAuth('anystring', $apiKey)
                ->timeout(10)
                ->put("https://{$dc}.api.mailchimp.com/3.0/lists/{$listId}/members/{$hash}", [
                    'email_address' => strtolower(trim($email)),
                    'status_if_new' => 'subscribed',
                    'status' => 'subscribed',
                    'merge_fields' => array_filter(['FNAME' => $name]),
                ]);

            return $response->successful() ? $response->json('id') : null;
        } catch (\Throwable $e) {
            Log::warning('Mailchimp sync failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    private function syncSendGrid(string $email, ?string $name): ?string
    {
        $apiKey = config('services.newsletter.sendgrid.api_key');
        $listId = config('services.newsletter.sendgrid.list_id');

        if (empty($apiKey)) {
            return null;
        }

        try {
            $payload = [
                'contacts' => [
                    array_filter([
                        'email' => strtolower(trim($email)),
                        'first_name' => $name,
                    ]),
                ],
            ];
            if (! empty($listId)) {
                $payload['list_ids'] = [$listId];
            }

            $response = Http::withToken($apiKey)
                ->timeout(10)
                ->put('https://api.sendgrid.com/v3/marketing/contacts', $payload);

            return $response->successful() ? $response->json('job_id') : null;
        } catch (\Throwable $e) {
            Log::warning('SendGrid sync failed', ['error' => $e->getMessage()]);
            return null;
        }
    }
}
