<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\AuditLog;
use App\Models\Setting;

/**
 * Centralized DB settings writer guaranteeing EVERY configuration change
 * is persisted in `settings` AND audit-logged in `admin_audit_logs`
 * (with who, what, old_value, new_value, IP, timestamp & secret masking).
 */
class AdminSettingsAuditService
{
    public function updateSetting(
        string $key,
        mixed $newValue,
        string $group,
        string $type = 'string',
        bool $encrypt = false,
        ?string $label = null,
        ?string $description = null,
        bool $isPublic = false
    ): bool {
        $existing = Setting::query()->where('key', $key)->first();
        $effectiveEncrypt = $existing?->is_encrypted ?? $encrypt;
        $effectiveType = $existing?->type ?? $type;

        $oldVal = $existing ? $existing->decrypted_value : null;

        // Do not overwrite an encrypted secret with an empty submission
        if ($effectiveEncrypt && ($newValue === null || trim((string) $newValue) === '')) {
            return false;
        }

        $normalizedNew = match ($effectiveType) {
            'boolean' => filter_var($newValue, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'json' => is_string($newValue) ? $newValue : (string) json_encode($newValue),
            default => $newValue === null ? '' : trim((string) $newValue),
        };

        $changed = ! $existing || (string) $oldVal !== (string) $normalizedNew;

        Setting::setValue(
            $key,
            $effectiveType === 'boolean' ? ($normalizedNew === '1') : $normalizedNew,
            $group,
            $effectiveType,
            $effectiveEncrypt,
            $label,
            $description,
            $isPublic
        );

        if ($changed) {
            AdminAuditLog::recordChange(
                $group,
                $key,
                $oldVal,
                $normalizedNew,
                $existing ? 'updated' : 'created',
                $effectiveEncrypt
            );
            AuditLog::record("settings.{$group}.updated", "Setting '{$key}' changed in database.");
        }

        return $changed;
    }

    public function setSetting(string $key, mixed $newValue, string $group, string $type = 'string', bool $encrypt = false): bool
    {
        return $this->updateSetting($key, $newValue, $group, $type, $encrypt);
    }

    public function logCustom(string $group, string $key, string $action, mixed $oldValue = null, mixed $newValue = null, bool $isSecret = false): void
    {
        AdminAuditLog::recordChange($group, $key, $oldValue, $newValue, $action, $isSecret);
        AuditLog::record("admin.{$group}.{$action}", "{$key}: {$action}");
    }

    public function featureEnabled(string $flagKey, bool $default = true): bool
    {
        $val = Setting::getValue($flagKey, $default);

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function moduleInMaintenance(string $moduleKey): bool
    {
        return filter_var(Setting::getValue("maintenance.{$moduleKey}", false), FILTER_VALIDATE_BOOLEAN);
    }
}
