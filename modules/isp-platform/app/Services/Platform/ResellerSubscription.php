<?php
namespace App\Services\Platform;

use Illuminate\Support\Carbon;

/**
 * One place that decides when a reseller's RemitOva package counts as "paid".
 *
 * A subscription that has ended is still admitted during the grace period the admin configures
 * (Settings → Lifecycle → grace_hours, default 72 h), so the operator can log in, pay and keep
 * serving customers. Once the grace is over (and automatic suspension is on) every access check,
 * the reconcile sweep and the router provisioning treat the reseller as expired. With automatic
 * suspension off the reseller is never cut off by the platform — the admin suspends manually.
 */
final class ResellerSubscription
{
    /** Timestamp that an `ends_at` must be later than to be admitted (now minus the grace period). */
    public static function cutoff(): Carbon
    {
        return PlatformSettings::autoSuspend() ? now()->subHours(PlatformSettings::graceHours()) : now()->subYears(50);
    }

    /** Whether the platform suspends resellers automatically once the grace period is over. */
    public static function autoSuspend(): bool { return PlatformSettings::autoSuspend(); }

    /** Grace period in hours the admin configured. */
    public static function graceHours(): int { return PlatformSettings::graceHours(); }

    /** Whether a subscription end (nullable) is still within the paid/grace window. */
    public static function admits(?string $subscriptionEndsAt): bool
    {
        return $subscriptionEndsAt === null || $subscriptionEndsAt === '' || strtotime($subscriptionEndsAt) > self::cutoff()->getTimestamp();
    }

    /** Whole hours of grace left for an ended subscription (0 once the grace is over; null while still paid). */
    public static function graceLeftHours(?string $subscriptionEndsAt): ?int
    {
        if ($subscriptionEndsAt === null || $subscriptionEndsAt === '' || ! self::autoSuspend()) { return null; }
        $ends = Carbon::parse($subscriptionEndsAt);
        if ($ends->isFuture()) { return null; }
        // Hours (rounded up) until "ends + grace" — the moment automatic suspension happens.
        return (int) max(0, ceil(($ends->copy()->addHours(self::graceHours())->getTimestamp() - now()->getTimestamp()) / 3600));
    }

    /** Whether the subscription has ended but is still inside the grace window. */
    public static function inGrace(?string $subscriptionEndsAt): bool
    {
        if ($subscriptionEndsAt === null || $subscriptionEndsAt === '') { return false; }
        $ends = Carbon::parse($subscriptionEndsAt);
        return ! $ends->isFuture() && $ends->isAfter(self::cutoff());
    }
}
