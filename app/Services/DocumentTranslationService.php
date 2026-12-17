<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

/**
 * Bilingual English (default) & Kiswahili label dictionary for downloadable PDF documents.
 * Forms stay strictly English by default; users choose English or Kiswahili when downloading documents.
 */
class DocumentTranslationService
{
    public const SUPPORTED = ['en' => 'English', 'sw' => 'Kiswahili'];

    public static function resolve(?string $lang): string
    {
        $clean = strtolower(trim((string) $lang));

        return $clean === 'sw' ? 'sw' : 'en';
    }

    /**
     * @return array<string, string>
     */
    public static function labels(string $lang = 'en'): array
    {
        $lang = self::resolve($lang);

        if ($lang === 'sw') {
            return [
                'lang' => 'sw',
                'language_name' => 'Kiswahili',
                'official_receipt' => 'RISITI RASMI YA MALIPO',
                'tax_invoice' => 'ANKARA RASMI YA KODI (KRA eTIMS)',
                'reference' => 'Nambari ya Kumbukumbu',
                'date_issued' => 'Tarehe ya Kutolewa',
                'billed_to' => 'Imetolewa Kwa',
                'payment_method' => 'Njia ya Malipo',
                'status' => 'Hali ya Malipo',
                'paid' => 'IMELIPWA',
                'pending' => 'INASUBIRI',
                'description' => 'Maelezo',
                'subtotal' => 'Jumla Ndogo',
                'vat' => 'Kodi ya VAT (16%)',
                'total_paid' => 'Jumla Iliyolipwa',
                'authorized_signature' => 'Saini Iliyoidhinishwa',
                'verify_online' => 'Thibitisha hati hii mtandaoni kwa QR au Msimbopau',
                'document_code' => 'Nambari ya Uthibitisho',
                'company_reg' => 'Nambari ya Usajili wa Kampuni',
                'kra_pin' => 'PIN ya KRA',
                'contacts' => 'Mawasiliano',
                'head_office' => 'Ofisi Kuu',
                'professional_cv' => 'WASIFU RASMI WA MTAALAMU (CV)',
                'about_me' => 'Kuhusu Mimi',
                'services_offered' => 'Huduma Zinazotolewa',
                'experience' => 'Uzoefu wa Kazi',
                'certifications' => 'Vyeti na Leseni',
                'trust_score' => 'Alama za Uaminifu',
                'county_location' => 'Kaunti / Eneo',
                'buyer_details' => 'Maelezo ya Mteja',
                'terms_notice' => 'Hati hii imetolewa kidijitali na inalindwa chini ya Sheria ya Ulinzi wa Data ya Kenya (KDPA 2019).',
            ];
        }

        return [
            'lang' => 'en',
            'language_name' => 'English',
            'official_receipt' => 'OFFICIAL PAYMENT RECEIPT',
            'tax_invoice' => 'OFFICIAL TAX INVOICE (KRA eTIMS)',
            'reference' => 'Reference Number',
            'date_issued' => 'Date Issued',
            'billed_to' => 'Billed To',
            'payment_method' => 'Payment Method',
            'status' => 'Payment Status',
            'paid' => 'PAID',
            'pending' => 'PENDING',
            'description' => 'Description',
            'subtotal' => 'Subtotal',
            'vat' => 'VAT (16%)',
            'total_paid' => 'Total Amount Paid',
            'authorized_signature' => 'Authorized Signature',
            'verify_online' => 'Verify this genuine document online via QR or Barcode',
            'document_code' => 'Verification Code',
            'company_reg' => 'Company Reg. No.',
            'kra_pin' => 'KRA PIN',
            'contacts' => 'Contacts',
            'head_office' => 'Head Office',
            'professional_cv' => 'CERTIFIED PROFESSIONAL PROFILE (CV)',
            'about_me' => 'Professional Summary',
            'services_offered' => 'Services Offered',
            'experience' => 'Work Experience',
            'certifications' => 'Certifications & Licenses',
            'trust_score' => 'Trust Points & Badge',
            'county_location' => 'County / Location',
            'buyer_details' => 'Client Information',
            'terms_notice' => 'This document was digitally issued and is protected under the Kenya Data Protection Act (KDPA 2019).',
        ];
    }
}
