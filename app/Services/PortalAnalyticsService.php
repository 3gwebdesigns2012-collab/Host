<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Lightweight, cached account-presence count shared by the admin shell. */
class PortalAnalyticsService
{
    public function onlineUsersCount(int $minutes = 5): int
    {
        return (int) Cache::remember("remitova_online_users_count_{$minutes}", 30, static function () use ($minutes): int {
            try {
                if (! Schema::hasColumn('users', 'last_seen_at')) {
                    return 0;
                }

                return User::query()->where('last_seen_at', '>=', now()->subMinutes($minutes))->count();
            } catch (Throwable) {
                return 0;
            }
        });
    }
}
