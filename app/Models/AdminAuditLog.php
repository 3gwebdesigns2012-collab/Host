<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

class AdminAuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'user_name',
        'user_email',
        'group',
        'setting_key',
        'action',
        'old_value',
        'new_value',
        'ip_address',
        'user_agent',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function recordChange(
        string $group,
        string $settingKey,
        mixed $oldValue,
        mixed $newValue,
        string $action = 'updated',
        bool $maskValues = false,
        array $meta = []
    ): ?self {
        try {
            $user = auth()->user();
            $req = request();

            $fmt = static function (mixed $v) use ($maskValues): ?string {
                if ($v === null) {
                    return null;
                }
                if (is_bool($v)) {
                    return $v ? 'true' : 'false';
                }
                $str = is_scalar($v) ? (string) $v : (string) json_encode($v);
                if ($maskValues && $str !== '') {
                    return strlen($str) > 6 ? substr($str, 0, 3).'••••••'.substr($str, -2) : '••••••';
                }

                return mb_substr($str, 0, 4000);
            };

            return self::query()->create([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'System',
                'user_email' => $user?->email ?? (\App\Support\BrandingConfig::site()['email_noreply'] ?: 'system@localhost'),
                'group' => substr($group, 0, 64),
                'setting_key' => substr($settingKey, 0, 140),
                'action' => substr($action, 0, 64),
                'old_value' => $fmt($oldValue),
                'new_value' => $fmt($newValue),
                'ip_address' => $req?->ip(),
                'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 191) : null,
                'meta' => $meta !== [] ? $meta : null,
            ]);
        } catch (Throwable) {
            return null;
        }
    }
}
