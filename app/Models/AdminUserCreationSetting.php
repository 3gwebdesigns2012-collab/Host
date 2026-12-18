<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminUserCreationSetting extends Model
{
    protected $fillable = [
        'welcome_email_subject', 'welcome_email_template', 'welcome_email_template_sw',
        'default_send_welcome_email', 'default_send_welcome_sms', 'default_send_welcome_whatsapp',
        'default_force_password_change', 'default_otp_bypass', 'default_account_expiry_days',
        'password_length', 'max_creations_per_hour', 'require_2fa_for_bulk', 'ip_allowlist_text',
        'auto_generate_referral_code', 'auto_generate_agent_coupon', 'default_agent_coupon_percent',
        'updated_by',
    ];

    protected $casts = [
        'default_send_welcome_email' => 'boolean',
        'default_send_welcome_sms' => 'boolean',
        'default_send_welcome_whatsapp' => 'boolean',
        'default_force_password_change' => 'boolean',
        'default_otp_bypass' => 'boolean',
        'default_account_expiry_days' => 'integer',
        'password_length' => 'integer',
        'max_creations_per_hour' => 'integer',
        'require_2fa_for_bulk' => 'boolean',
        'auto_generate_referral_code' => 'boolean',
        'auto_generate_agent_coupon' => 'boolean',
        'default_agent_coupon_percent' => 'decimal:2',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'welcome_email_subject' => 'Welcome to {company_name} — Your Account Login Credentials',
            'welcome_email_template' => self::defaultEnglishTemplate(),
            'welcome_email_template_sw' => self::defaultSwahiliTemplate(),
        ]);
    }

    public static function defaultEnglishTemplate(): string
    {
        return '<h2>Welcome to {company_name}, {name}!</h2>'
            .'<p>An administrator has created and <strong>pre-verified</strong> your <strong>{user_type}</strong> account (no OTP required).</p>'
            .'<div style="background:#f1f5f9;border:1px solid #cbd5e1;border-radius:10px;padding:16px;margin:16px 0;">'
            .'<p style="margin:4px 0;"><strong>Login URL:</strong> <a href="{login_url}">{login_url}</a></p>'
            .'<p style="margin:4px 0;"><strong>Email:</strong> {email}</p>'
            .'<p style="margin:4px 0;"><strong>Temporary Password:</strong> <code>{password}</code></p>'
            .'<p style="margin:4px 0;"><strong>Expires:</strong> {expiry_date}</p>'
            .'</div>'
            .'{agent_extras}'
            .'<p>You will be prompted to set a new password upon your first sign-in for security.</p>'
            .'<p>Need help? Contact <a href="mailto:{support_email}">{support_email}</a> or WhatsApp {support_whatsapp}.</p>';
    }

    public static function defaultSwahiliTemplate(): string
    {
        return '<h2>Karibu {company_name}, {name}!</h2>'
            .'<p>Msimamizi amekutengenezea akaunti yako ya <strong>{user_type}</strong> na <strong>imeidhinishwa tayari</strong> (huhitaji msimbo wa OTP).</p>'
            .'<div style="background:#f1f5f9;border:1px solid #cbd5e1;border-radius:10px;padding:16px;margin:16px 0;">'
            .'<p style="margin:4px 0;"><strong>Kiungo cha Kuingia:</strong> <a href="{login_url}">{login_url}</a></p>'
            .'<p style="margin:4px 0;"><strong>Barua Pepe:</strong> {email}</p>'
            .'<p style="margin:4px 0;"><strong>Nenosiri la Muda:</strong> <code>{password}</code></p>'
            .'<p style="margin:4px 0;"><strong>Mwisho wa Muda:</strong> {expiry_date}</p>'
            .'</div>'
            .'{agent_extras}'
            .'<p>Utatakiwa kubadilisha nenosiri lako utakapoingia kwa mara ya kwanza kwa usalama wako.</p>'
            .'<p>Msaada: <a href="mailto:{support_email}">{support_email}</a> au WhatsApp {support_whatsapp}.</p>';
    }
}
