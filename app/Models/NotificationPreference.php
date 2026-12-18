<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    public const DEFAULT_EVENTS = [
        'lead' => true,
        'price_drop' => true,
        'project_delivery' => true,
        'payment' => true,
        'kyc' => true,
        'security' => true,
        'system' => true,
    ];

    protected $fillable = [
        'user_id', 'channel_in_app', 'channel_email', 'channel_sms', 'channel_whatsapp',
        'events_json', 'quiet_hours_enabled', 'quiet_start', 'quiet_end',
    ];

    protected $casts = [
        'channel_in_app' => 'boolean',
        'channel_email' => 'boolean',
        'channel_sms' => 'boolean',
        'channel_whatsapp' => 'boolean',
        'events_json' => 'array',
        'quiet_hours_enabled' => 'boolean',
    ];

    public static function forUser(int $userId): self
    {
        return self::query()->firstOrCreate(
            ['user_id' => $userId],
            [
                'channel_in_app' => true,
                'channel_email' => true,
                'channel_sms' => false,
                'channel_whatsapp' => false,
                'events_json' => self::DEFAULT_EVENTS,
                'quiet_hours_enabled' => false,
                'quiet_start' => '22:00',
                'quiet_end' => '07:00',
            ]
        );
    }

    public function allowsInApp(string $category): bool
    {
        if ($category === 'security') {
            return true;
        }
        if (! $this->channel_in_app) {
            return false;
        }
        $events = is_array($this->events_json) ? $this->events_json : self::DEFAULT_EVENTS;
        $eventKey = $category === 'import' ? 'project_delivery' : $category;
        $legacyStoredValue = $eventKey === 'project_delivery' ? ($events['import'] ?? null) : null;

        return (bool) ($events[$eventKey] ?? $legacyStoredValue ?? true);
    }

    public function isInQuietHours(?\Carbon\CarbonInterface $now = null): bool
    {
        if (! $this->quiet_hours_enabled) {
            return false;
        }
        $now ??= now();
        $cur = $now->format('H:i');
        $start = (string) ($this->quiet_start ?: '22:00');
        $end = (string) ($this->quiet_end ?: '07:00');

        if ($start <= $end) {
            return $cur >= $start && $cur < $end;
        }

        // Overnight quiet window (e.g. 22:00 -> 07:00)
        return $cur >= $start || $cur < $end;
    }
}
