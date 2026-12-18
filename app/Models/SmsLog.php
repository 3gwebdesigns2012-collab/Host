<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Persistent legal & safety audit log of every outbound SMS.
 */
class SmsLog extends Model
{
    protected $fillable = [
        'user_id',
        'sent_by',
        'recipient_phone',
        'message',
        'type',
        'campaign',
        'provider',
        'endpoint',
        'status',
        'provider_message_id',
        'http_status',
        'cost',
        'currency',
        'error_message',
        'provider_response',
        'ip_address',
    ];

    protected $casts = [
        'provider_response' => 'array',
        'http_status' => 'integer',
        'cost' => 'decimal:4',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function scopeFilterPhone(Builder $query, ?string $phone): Builder
    {
        if (! $phone || trim($phone) === '') {
            return $query;
        }
        $clean = preg_replace('/[^0-9+]/', '', trim($phone));
        $digits = ltrim($clean, '+');
        $alt = str_starts_with($digits, '254') ? '0'.substr($digits, 3) : (str_starts_with($digits, '0') ? '254'.substr($digits, 1) : $digits);

        return $query->where(static function (Builder $q) use ($clean, $digits, $alt): void {
            $q->where('recipient_phone', 'like', "%{$clean}%")
                ->orWhere('recipient_phone', 'like', "%{$digits}%")
                ->orWhere('recipient_phone', 'like', "%{$alt}%");
        });
    }

    public function scopeDateRange(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        return $query;
    }
}
