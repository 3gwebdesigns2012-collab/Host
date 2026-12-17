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
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfessionalProfile extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id', 'portal_type_id', 'slug', 'full_name', 'headline', 'organization_name',
        'photo_path', 'cover_path', 'email', 'phone', 'whatsapp',
        'county', 'town', 'address', 'coverage_counties_json',
        'years_experience', 'hourly_rate_usd', 'summary',
        'experience_json', 'education_json', 'certifications_json',
        'skills_json', 'services_json', 'portfolio_photos_json', 'languages_json',
        'wizard_step', 'completeness_percent', 'points', 'badge_tier_slug',
        'kyc_status', 'is_published', 'is_featured', 'profile_views',
        'visibility', 'private_since',
        'verification_code', 'admin_notes',
    ];

    protected $casts = [
        'coverage_counties_json' => 'array',
        'years_experience' => 'integer',
        'hourly_rate_usd' => 'decimal:2',
        'experience_json' => 'array',
        'education_json' => 'array',
        'certifications_json' => 'array',
        'skills_json' => 'array',
        'services_json' => 'array',
        'portfolio_photos_json' => 'array',
        'languages_json' => 'array',
        'wizard_step' => 'integer',
        'completeness_percent' => 'integer',
        'points' => 'integer',
        'is_published' => 'boolean',
        'is_featured' => 'boolean',
        'profile_views' => 'integer',
        'private_since' => 'datetime',
    ];

    public function isPubliclyVisible(): bool
    {
        return (bool) $this->is_published && ($this->visibility ?? 'public') === 'public';
    }

    public function canBeViewedBy(?User $viewer): bool
    {
        if ($this->isPubliclyVisible()) {
            return true;
        }

        return $viewer !== null && ((int) $viewer->id === (int) $this->user_id || $viewer->isAdmin());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function portalType(): BelongsTo
    {
        return $this->belongsTo(ProfessionalPortalType::class, 'portal_type_id');
    }

    public function kycSubmissions(): HasMany
    {
        return $this->hasMany(ProfessionalKycSubmission::class, 'profile_id');
    }

    public function pointLogs(): HasMany
    {
        return $this->hasMany(ProfessionalPointLog::class, 'profile_id');
    }

    public function badgeTier(): ?TrustBadgeTier
    {
        if ($this->badge_tier_slug) {
            return TrustBadgeTier::query()->where('slug', $this->badge_tier_slug)->first();
        }

        return TrustBadgeTier::resolveForPoints((int) $this->points);
    }

    public function awardPoints(int $delta, string $reason, ?int $awardedBy = null): self
    {
        $newPoints = max(0, (int) $this->points + $delta);
        $tier = TrustBadgeTier::resolveForPoints($newPoints);
        $this->forceFill([
            'points' => $newPoints,
            'badge_tier_slug' => $tier?->slug,
        ])->save();

        ProfessionalPointLog::query()->create([
            'profile_id' => $this->id,
            'points_delta' => $delta,
            'reason' => substr($reason, 0, 200),
            'awarded_by' => $awardedBy,
        ]);

        return $this;
    }

    public function recalculateCompleteness(): int
    {
        $checks = [
            ! empty($this->full_name) && ! empty($this->headline),
            ! empty($this->photo_path),
            ! empty($this->phone) && ! empty($this->email),
            ! empty($this->county),
            ! empty($this->summary) && strlen((string) $this->summary) >= 30,
            ! empty($this->experience_json),
            ! empty($this->education_json),
            ! empty($this->certifications_json),
            ! empty($this->skills_json),
            ! empty($this->services_json),
        ];
        $pct = (int) round((count(array_filter($checks)) / count($checks)) * 100);
        $this->completeness_percent = $pct;

        return $pct;
    }

    public function publicUrl(): string
    {
        return url('/pro/'.$this->slug);
    }

    public function toVcardString(): string
    {
        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'FN:'.str_replace(["\r", "\n", ';'], ' ', (string) $this->full_name),
            'ORG:'.str_replace(["\r", "\n", ';'], ' ', (string) ($this->organization_name ?: 'Remitova Verified Technology Professional')),
            'TITLE:'.str_replace(["\r", "\n", ';'], ' ', (string) ($this->headline ?: ($this->portalType?->name ?? 'Technology Professional'))),
        ];
        if ($this->phone) {
            $lines[] = 'TEL;TYPE=CELL,VOICE:'.preg_replace('/\s+/', '', (string) $this->phone);
        }
        if ($this->email) {
            $lines[] = 'EMAIL;TYPE=INTERNET:'.trim((string) $this->email);
        }
        $countryName = (string) (\App\Support\BrandingConfig::site()['country_name'] ?? 'Kenya');
        $lines[] = 'ADR;TYPE=WORK:;;'.str_replace(["\r", "\n", ';'], ' ', (string) ($this->address ?: '')).';'.($this->town ?: $this->county).';'.$this->county.';;'.$countryName;
        $lines[] = 'URL:'.$this->publicUrl();
        $lines[] = 'NOTE:Verified on Remitova ('.($this->points).' trust pts). Verify online at '.$this->publicUrl();
        $lines[] = 'END:VCARD';

        return implode("\r\n", $lines)."\r\n";
    }
}
