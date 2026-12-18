<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class AdminUserCreation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'admin_id', 'user_id', 'email', 'phone', 'full_name',
        'user_type', 'county', 'notes',
        'temporary_password_encrypted', 'tracking_token', 'locale',
        'welcome_email_sent_at', 'welcome_email_opened_at',
        'welcome_sms_sent_at', 'welcome_whatsapp_sent_at',
        'otp_verified_at', 'profile_completion_required',
        'first_login_at', 'expires_at', 'status',
    ];

    protected $casts = [
        'welcome_email_sent_at' => 'datetime',
        'welcome_email_opened_at' => 'datetime',
        'welcome_sms_sent_at' => 'datetime',
        'welcome_whatsapp_sent_at' => 'datetime',
        'otp_verified_at' => 'datetime',
        'profile_completion_required' => 'boolean',
        'first_login_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function decryptedTemporaryPassword(): ?string
    {
        if (! $this->temporary_password_encrypted) {
            return null;
        }
        try {
            return Crypt::decryptString($this->temporary_password_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }
}
