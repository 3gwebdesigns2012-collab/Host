<?php
namespace App\Services\Sms;

use Illuminate\Support\Facades\DB;

/** Selects from the enabled active platform SMS providers, randomly for a single sender or failover order. */
final class PlatformSmsProviderSelector
{
    public const PROVIDERS = ['vertext', 'africas_talking'];

    /** @return object[] */
    public function activePlatformSenders(): array
    {
        return DB::table('sms_provider_settings')
            ->where('scope_key', 'platform')
            ->where('enabled', true)
            ->where('is_active', true)
            ->whereIn('provider', self::PROVIDERS)
            ->orderBy('provider')
            ->get()
            ->all();
    }

    /** @return object[] Active senders in a randomized order, for a primary attempt plus SMS failover. */
    public function randomizedActivePlatformSenders(): array
    {
        $senders = $this->activePlatformSenders();
        for ($i = count($senders) - 1; $i > 0; $i--) {
            $swap = random_int(0, $i);
            [$senders[$i], $senders[$swap]] = [$senders[$swap], $senders[$i]];
        }
        return $senders;
    }

    public function randomActivePlatformSender(): ?object
    {
        return $this->randomizedActivePlatformSenders()[0] ?? null;
    }
}
