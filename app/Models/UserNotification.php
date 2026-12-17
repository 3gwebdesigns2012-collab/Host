<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    protected $fillable = [
        'user_id', 'category', 'title', 'body', 'action_url', 'icon', 'level', 'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function sendTo(int $userId, string $category, string $title, ?string $body = null, ?string $actionUrl = null, string $icon = '🔔', string $level = 'info'): ?self
    {
        $pref = NotificationPreference::query()->where('user_id', $userId)->first();
        if ($pref && ! $pref->allowsInApp($category)) {
            return null;
        }

        return self::query()->create([
            'user_id' => $userId,
            'category' => $category,
            'title' => substr($title, 0, 180),
            'body' => $body,
            'action_url' => $actionUrl,
            'icon' => $icon,
            'level' => $level,
        ]);
    }
}
