<?php

namespace App\Services\Platform;

use App\Support\SiteContent;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Throwable;

/** Database-branded envelope shared by every Laravel mail transport. */
final class BrandedEmail
{
    /** Wrap an outbound Symfony email before Laravel hands it to the mail transport. */
    public static function decorate(object $message): void
    {
        if (!method_exists($message, 'getHtmlBody') || !method_exists($message, 'getTextBody') || !method_exists($message, 'html')) { return; }
        try {
            $html = $message->getHtmlBody();
            $text = $message->getTextBody();
            if (is_string($html) && str_contains($html, 'data-remitova-email-layout="1"')) { return; }

            $content = is_string($html) && $html !== ''
                ? $html
                : '<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.65;color:#26344d">'.nl2br(e((string)$text), false).'</div>';
            $recipients = method_exists($message, 'getTo') ? (array)$message->getTo() : [];
            $recipient = count($recipients) === 1 && method_exists($recipients[0], 'getAddress') ? (string)$recipients[0]->getAddress() : null;
            $data = self::data($content, $recipient);
            $message->html(view('emails.shared-layout', $data)->render(), 'UTF-8');

            $plain = trim((string)($text ?: strip_tags($content)));
            $plain .= "\n\n".$data['brand']['name'].' · '.$data['websiteUrl'];
            foreach ($data['contacts'] as $contact) { $plain .= "\n".$contact['label'].': '.$contact['value']; }
            foreach ($data['footerLinks'] as $link) { $plain .= "\n".$link['label'].': '.$link['url']; }
            if ($data['unsubscribeUrl']) { $plain .= "\n".$data['unsubscribeLabel'].': '.$data['unsubscribeUrl']; }
            $message->text(trim($plain), 'UTF-8');
        } catch (Throwable $error) {
            // Branding must never make an otherwise deliverable transactional e-mail fail to send.
            report($error);
        }
    }

    /** Render the same shared design for the dashboard preview. */
    public static function previewHtml(?string $recipient = null): string
    {
        $site = SiteContent::all();
        $brand = $site['brand'];
        $accent = self::accentColor((string)PlatformSettings::value('email_branding', 'accent_color', '#f1a33a'));
        $html = '<h1 style="margin:0 0 18px;color:#12264d;font-size:25px;line-height:1.25">A clearer way to run your network</h1>'
            .'<p style="margin:0 0 16px">Hello there,</p>'
            .'<p style="margin:0 0 20px">This is a preview of the shared email design. Account notices, receipts and support updates use your saved brand and contact details.</p>'
            .'<p style="margin:26px 0"><a href="'.e(self::websiteUrl()).'" style="display:inline-block;background:'.e($accent).';color:#102044;text-decoration:none;font-weight:bold;padding:13px 22px;border-radius:6px">Visit '.e($brand['name']).'</a></p>'
            .'<p style="margin:0;color:#52627e">Need help? Reply to this message or use the support contact in the header.</p>';
        return view('emails.shared-layout', self::data($html, $recipient ?: 'preview@example.test'))->render();
    }

    /** Generate an opaque encrypted, signed opt-out link without putting an e-mail address in the URL. */
    public static function unsubscribeUrl(string $email): ?string
    {
        if (!(bool)PlatformSettings::value('email_branding', 'unsubscribe_enabled', true) || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return null; }
        try {
            $encrypted = Crypt::encryptString(mb_strtolower(trim($email)));
            $token = rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
            $path = URL::temporarySignedRoute('email.unsubscribe.show', now()->addYear(), ['token' => $token], false);
            return rtrim(self::websiteUrl(), '/').(str_starts_with($path, '/') ? $path : '/'.$path);
        } catch (Throwable) {
            return null;
        }
    }

    /** Resolve the site and contact details from platform_settings, never from template literals. */
    private static function data(string $content, ?string $recipient): array
    {
        $site = SiteContent::all();
        $brand = $site['brand'];
        $contact = $site['contact'];
        $settings = PlatformSettings::get('email_branding');
        $website = self::websiteUrl();

        // Use the admin-selected public host even when the app's internal APP_URL differs (common on shared hosting).
        // The route resolves the current admin-uploaded logo or the safe built-in mark.
        $logoPath = URL::route('branding.site.logo', [], false);
        $logo = $website.'/'.ltrim($logoPath, '/');

        $contacts = [];
        foreach ([
            ['Phone', trim((string)($contact['phone'] ?? ''))],
            ['Support', trim((string)($contact['support_email'] ?? $contact['email'] ?? ''))],
            ['Office', trim((string)($contact['address'] ?? ''))],
            ['Hours', trim((string)($contact['hours'] ?? ''))],
        ] as [$label, $value]) {
            if ($value !== '') { $contacts[] = ['label' => $label, 'value' => $value]; }
        }

        $footerLinks = [];
        foreach ((array)($settings['footer_links'] ?? []) as $row) {
            if (!is_array($row)) { continue; }
            $label = trim((string)($row[0] ?? ''));
            $url = trim((string)($row[1] ?? ''));
            if ($label === '' || $url === '') { continue; }
            if (str_starts_with($url, '/') && !str_starts_with($url, '//')) { $url = $website.$url; }
            if (self::isHttpUrl($url)) { $footerLinks[] = ['label' => $label, 'url' => $url]; }
        }

        return [
            'content' => $content,
            'brand' => $brand,
            'contact' => $contact,
            'websiteUrl' => $website,
            'logoUrl' => $logo,
            'contacts' => $contacts,
            'footerLinks' => $footerLinks,
            'footerNote' => trim((string)($settings['footer_note'] ?? '')),
            'accentColor' => self::accentColor((string)($settings['accent_color'] ?? '#f1a33a')),
            'unsubscribeUrl' => $recipient ? self::unsubscribeUrl($recipient) : null,
            'unsubscribeLabel' => trim((string)($settings['unsubscribe_label'] ?? 'Unsubscribe')) ?: 'Unsubscribe',
        ];
    }

    /** Use the admin-managed public URL, falling back only when the setting is blank or invalid. */
    public static function websiteUrl(): string
    {
        $website = trim((string)PlatformSettings::value('email_branding', 'website_url', ''));
        if (!self::isHttpUrl($website)) { $website = trim((string)config('app.url', '')); }
        if (!self::isHttpUrl($website)) { $website = URL::to('/'); }
        return rtrim($website, '/');
    }

    private static function isHttpUrl(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false && in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public static function accentColor(string $value): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : '#f1a33a';
    }
}
