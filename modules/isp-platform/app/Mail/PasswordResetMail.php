<?php

namespace App\Mail;

use App\Services\Platform\BrandedEmail;
use App\Services\Platform\PlatformSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $resetUrl)
    {
    }

    public function envelope(): Envelope
    {
        $brand = (string)PlatformSettings::value('brand', 'name', 'Platform');
        return new Envelope(subject: 'Reset your password · '.$brand);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-reset',
            text: 'emails.password-reset-text',
            with: [
                'resetUrl' => $this->resetUrl,
                'accentColor' => BrandedEmail::accentColor((string)PlatformSettings::value('email_branding', 'accent_color', '#f1a33a')),
            ]
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
