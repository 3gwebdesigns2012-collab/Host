<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\VerifiedDocument;
use App\Services\AdminSettingsAuditService;
use App\Services\Sms\SmsManager;
use App\Support\BrandingConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin DB-Backed Branding for ALL Emails & ALL PDF Documents:
 * - 3-column header (left contacts, center logo, right office location) + custom order
 * - Footer links, company bio sentences, working unsubscribe link + custom order
 * - Digital Signature & Official Stamp image uploads (<input type="file"> only!)
 * - Smart OTP channel ON/OFF toggles (Phone OTP, Email OTP, live SMS balance check)
 * - Company-wide Verified Document Registry (QR + Barcode) management
 */
class EmailBrandingController extends Controller
{
    public function __construct(
        protected AdminSettingsAuditService $audit,
        protected SmsManager $smsManager,
    ) {}

    public function emails(): View
    {
        $brand = BrandingConfig::email();

        return view('admin.settings.emails', [
            'brand' => $brand,
            'footerLinksText' => BrandingConfig::linksToLines($brand['footer_links']),
            'otpSettings' => [
                'phone_otp_enabled' => (bool) Setting::getValue('security.phone_otp_enabled', true),
                'email_otp_enabled' => (bool) Setting::getValue('security.email_otp_enabled', true),
                'otp_check_sms_balance' => (bool) Setting::getValue('security.otp_check_sms_balance', true),
                'otp_min_sms_balance' => (float) Setting::getValue('security.otp_min_sms_balance', 1),
                'otp_also_email_when_sms_sent' => (bool) Setting::getValue('security.otp_also_email_when_sms_sent', false),
                'otp_expiry_minutes' => (int) Setting::getValue('security.otp_expiry_minutes', 15),
                'balance_override_mode' => (string) Setting::getValue('sms.balance_override_mode', 'live'),
                'active_sms_provider' => $this->smsManager->activeProviderName(),
            ],
        ]);
    }

    public function saveEmails(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:140',
            'tagline' => 'nullable|string|max:190',
            'primary_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'contacts_title' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:80',
            'whatsapp' => 'nullable|string|max:80',
            'email' => 'nullable|email|max:160',
            'website' => 'nullable|string|max:190',
            'location_title' => 'nullable|string|max:60',
            'office_address' => 'nullable|string|max:190',
            'office_city' => 'nullable|string|max:190',
            'office_hours' => 'nullable|string|max:120',
            'header_order_1' => 'required|in:contacts,logo,location',
            'header_order_2' => 'required|in:contacts,logo,location',
            'header_order_3' => 'required|in:contacts,logo,location',
            'footer_order_1' => 'required|in:about,links,unsubscribe,copyright',
            'footer_order_2' => 'required|in:about,links,unsubscribe,copyright',
            'footer_order_3' => 'required|in:about,links,unsubscribe,copyright',
            'footer_order_4' => 'required|in:about,links,unsubscribe,copyright',
            'footer_sentences' => 'nullable|string|max:1500',
            'footer_links_lines' => 'nullable|string|max:3000',
            'unsubscribe_text' => 'nullable|string|max:250',
            'copyright_text' => 'nullable|string|max:250',
            'logo_file' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:4096',
            'otp_min_sms_balance' => 'nullable|numeric|min:0|max:100000',
            'otp_expiry_minutes' => 'nullable|integer|min:5|max:120',
            'balance_override_mode' => 'nullable|in:live,force_available,force_empty',
        ]);

        $headerOrder = implode(',', BrandingConfig::parseOrder(
            [$data['header_order_1'], $data['header_order_2'], $data['header_order_3']],
            BrandingConfig::DEFAULT_HEADER_ORDER
        ));
        $footerOrder = implode(',', BrandingConfig::parseOrder(
            [$data['footer_order_1'], $data['footer_order_2'], $data['footer_order_3'], $data['footer_order_4']],
            BrandingConfig::DEFAULT_FOOTER_ORDER
        ));

        $appUrl = \App\Support\SiteUrl::baseUrl();
        $parsedLinks = BrandingConfig::parseLinks($data['footer_links_lines'] ?? '', $appUrl);

        $map = [
            'email_branding.company_name' => $data['company_name'],
            'email_branding.tagline' => (string) ($data['tagline'] ?? ''),
            'email_branding.primary_color' => ($data['primary_color'] ?? '') ?: '#0b1325',
            'email_branding.accent_color' => ($data['accent_color'] ?? '') ?: '#dc2626',
            'email_branding.contacts_title' => ($data['contacts_title'] ?? '') ?: 'Contacts',
            'email_branding.phone' => (string) ($data['phone'] ?? ''),
            'email_branding.whatsapp' => (string) ($data['whatsapp'] ?? ''),
            'email_branding.email' => (string) ($data['email'] ?? ''),
            'email_branding.website' => (string) ($data['website'] ?? $appUrl),
            'email_branding.location_title' => ($data['location_title'] ?? '') ?: 'Head Office',
            'email_branding.office_address' => (string) ($data['office_address'] ?? ''),
            'email_branding.office_city' => (string) ($data['office_city'] ?? ''),
            'email_branding.office_hours' => (string) ($data['office_hours'] ?? ''),
            'email_branding.header_order' => $headerOrder,
            'email_branding.footer_order' => $footerOrder,
            'email_branding.footer_sentences' => (string) ($data['footer_sentences'] ?? ''),
            'email_branding.footer_links' => json_encode($parsedLinks),
            'email_branding.show_unsubscribe' => $request->boolean('show_unsubscribe') ? '1' : '0',
            'email_branding.show_kenya_bar' => $request->boolean('show_kenya_bar') ? '1' : '0',
            'email_branding.unsubscribe_text' => ($data['unsubscribe_text'] ?? '') ?: 'Unsubscribe from marketing emails',
            'email_branding.copyright_text' => (string) ($data['copyright_text'] ?? ''),
        ];

        if ($request->hasFile('logo_file')) {
            $path = $this->storeBrandingUpload($request->file('logo_file'), 'email-logo');
            $map['email_branding.logo_path'] = $path;
            if (! Setting::getValue('images.watermark_logo_path')) {
                Setting::setValue('images.watermark_logo_path', $path, 'images', 'string');
            }
        }

        foreach ($map as $key => $val) {
            $type = in_array($key, ['email_branding.show_unsubscribe', 'email_branding.show_kenya_bar'], true) ? 'boolean' : 'string';
            $this->audit->setSetting($key, $type === 'boolean' ? ($val === '1') : $val, 'email_branding', $type);
        }

        // Save Registration OTP channel toggles & SMS balance rule
        $this->audit->setSetting('security.phone_otp_enabled', $request->boolean('phone_otp_enabled'), 'security', 'boolean');
        $this->audit->setSetting('security.email_otp_enabled', $request->boolean('email_otp_enabled'), 'security', 'boolean');
        $this->audit->setSetting('security.otp_check_sms_balance', $request->boolean('otp_check_sms_balance'), 'security', 'boolean');
        $this->audit->setSetting('security.otp_also_email_when_sms_sent', $request->boolean('otp_also_email_when_sms_sent'), 'security', 'boolean');
        $this->audit->setSetting('security.otp_min_sms_balance', (float) ($data['otp_min_sms_balance'] ?? 1), 'security', 'integer');
        $this->audit->setSetting('security.otp_expiry_minutes', (int) ($data['otp_expiry_minutes'] ?? 15), 'security', 'integer');
        $this->audit->setSetting('sms.balance_override_mode', ($data['balance_override_mode'] ?? '') ?: 'live', 'sms', 'string');

        return back()->with('success', 'Master email template branding, section order, and registration OTP channel settings saved & audit-logged!');
    }

    public function previewEmail(): Response
    {
        $html = view('emails.preview-sample', [
            'user' => auth()->user(),
            'code' => '482917',
            'expiresMinutes' => (int) Setting::getValue('security.otp_expiry_minutes', 15),
        ])->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function savePdfBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:140',
            'reg_no' => 'nullable|string|max:80',
            'kra_pin' => 'nullable|string|max:40',
            'tagline' => 'nullable|string|max:190',
            'primary_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:80',
            'whatsapp' => 'nullable|string|max:80',
            'email' => 'nullable|email|max:160',
            'website' => 'nullable|string|max:190',
            'office_address' => 'nullable|string|max:190',
            'office_city' => 'nullable|string|max:190',
            'signatory_name' => 'nullable|string|max:120',
            'signatory_title' => 'nullable|string|max:140',
            'header_order_1' => 'required|in:contacts,logo,location',
            'header_order_2' => 'required|in:contacts,logo,location',
            'header_order_3' => 'required|in:contacts,logo,location',
            'footer_order_1' => 'required|in:about,links,verification,copyright',
            'footer_order_2' => 'required|in:about,links,verification,copyright',
            'footer_order_3' => 'required|in:about,links,verification,copyright',
            'footer_order_4' => 'required|in:about,links,verification,copyright',
            'footer_sentences' => 'nullable|string|max:1500',
            'footer_links_lines' => 'nullable|string|max:3000',
            'copyright_text' => 'nullable|string|max:250',
            'pdf_logo_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:4096',
            'signature_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:4096',
            'stamp_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:4096',
            'watermark_logo_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:4096',
        ]);

        $headerOrder = implode(',', BrandingConfig::parseOrder(
            [$data['header_order_1'], $data['header_order_2'], $data['header_order_3']],
            BrandingConfig::DEFAULT_HEADER_ORDER
        ));
        $footerOrder = implode(',', BrandingConfig::parseOrder(
            [$data['footer_order_1'], $data['footer_order_2'], $data['footer_order_3'], $data['footer_order_4']],
            ['about', 'links', 'verification', 'copyright']
        ));

        $appUrl = \App\Support\SiteUrl::baseUrl();
        $parsedLinks = BrandingConfig::parseLinks($data['footer_links_lines'] ?? '', $appUrl);

        $fields = [
            'pdf_branding.company_name' => $data['company_name'],
            'pdf_branding.reg_no' => trim((string) ($data['reg_no'] ?? '')),
            'pdf_branding.kra_pin' => trim((string) ($data['kra_pin'] ?? '')),
            'pdf_branding.tagline' => (string) ($data['tagline'] ?? ''),
            'pdf_branding.primary_color' => ($data['primary_color'] ?? '') ?: '#0b1325',
            'pdf_branding.accent_color' => ($data['accent_color'] ?? '') ?: '#dc2626',
            'pdf_branding.phone' => (string) ($data['phone'] ?? ''),
            'pdf_branding.whatsapp' => (string) ($data['whatsapp'] ?? ''),
            'pdf_branding.email' => (string) ($data['email'] ?? ''),
            'pdf_branding.website' => (string) ($data['website'] ?? $appUrl),
            'pdf_branding.office_address' => (string) ($data['office_address'] ?? ''),
            'pdf_branding.office_city' => (string) ($data['office_city'] ?? ''),
            'pdf_branding.signatory_name' => ($data['signatory_name'] ?? '') ?: 'Managing Director',
            'pdf_branding.signatory_title' => ($data['signatory_title'] ?? '') ?: 'Authorized Signatory',
            'pdf_branding.header_order' => $headerOrder,
            'pdf_branding.footer_order' => $footerOrder,
            'pdf_branding.footer_sentences' => (string) ($data['footer_sentences'] ?? ''),
            'pdf_branding.footer_links' => json_encode($parsedLinks),
            'pdf_branding.copyright_text' => (string) ($data['copyright_text'] ?? ''),
        ];

        if ($request->hasFile('pdf_logo_file')) {
            $fields['pdf_branding.logo_path'] = $this->storeBrandingUpload($request->file('pdf_logo_file'), 'pdf-logo');
        }
        if ($request->hasFile('signature_file')) {
            $fields['pdf_branding.signature_image_path'] = $this->storeBrandingUpload($request->file('signature_file'), 'digital-signature');
        }
        if ($request->hasFile('stamp_file')) {
            $fields['pdf_branding.stamp_image_path'] = $this->storeBrandingUpload($request->file('stamp_file'), 'official-stamp');
        }
        if ($request->hasFile('watermark_logo_file')) {
            $this->audit->setSetting('images.watermark_logo_path', $this->storeBrandingUpload($request->file('watermark_logo_file'), 'watermark-logo'), 'images', 'string');
        }

        foreach ($fields as $key => $val) {
            $this->audit->setSetting($key, $val, 'pdf_branding', 'string');
        }

        $this->audit->setSetting('pdf_branding.show_qr_code', $request->boolean('show_qr_code'), 'pdf_branding', 'boolean');
        $this->audit->setSetting('pdf_branding.show_barcode', $request->boolean('show_barcode'), 'pdf_branding', 'boolean');
        $this->audit->setSetting('images.watermark_enabled', $request->boolean('watermark_enabled'), 'images', 'boolean');
        $this->audit->setSetting('security.protect_images', $request->boolean('protect_images'), 'security', 'boolean');

        return back()->with('success', 'PDF header/footer layout, digital signature image, QR/barcode, and bottom-left image watermark settings saved!');
    }

    public function registry(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $docs = VerifiedDocument::query()
            ->when($q !== '', fn ($query) => $query->where('verification_code', 'like', "%{$q}%")
                ->orWhere('reference_number', 'like', "%{$q}%")
                ->orWhere('holder_name', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%"))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.documents.registry', compact('docs', 'q'));
    }

    public function toggleDocumentStatus(VerifiedDocument $doc): RedirectResponse
    {
        $oldStatus = $doc->status;
        $newStatus = $oldStatus === 'valid' ? 'revoked' : 'valid';
        $doc->update(['status' => $newStatus]);
        $this->audit->logCustom('documents', "verified_document.{$doc->verification_code}", 'updated', $oldStatus, $newStatus);

        return back()->with('success', "Document {$doc->verification_code} status changed to ".strtoupper($newStatus).'.');
    }

    protected function storeBrandingUpload(\Illuminate\Http\UploadedFile $file, string $prefix): string
    {
        $dir = public_path('uploads/branding');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $safeExt = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true) ? $ext : 'png';
        $filename = $prefix.'-'.date('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$safeExt;
        $file->move($dir, $filename);

        return '/uploads/branding/'.$filename;
    }
}
