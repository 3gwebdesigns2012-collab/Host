<?php

namespace App\Services\Remitova;

/** Infrastructure product types handled by hosting server modules. */
final class HostingProductTypes
{
    public const TYPES = ['hosting', 'reseller_hosting', 'vps', 'dedicated'];

    public static function supports(string|null $type): bool
    {
        return in_array($type, self::TYPES, true);
    }
}
