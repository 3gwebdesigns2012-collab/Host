<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Mail;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountVerificationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $code,
        public int $expiresMinutes = 15,
    ) {}

    public function envelope(): Envelope
    {
        $siteName = (string) Setting::getValue('general.site_name', config('app.name', 'Remitova'));

        return new Envelope(
            subject: "{$this->code} is your {$siteName} account verification code",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.account-verification-otp',
        );
    }
}
