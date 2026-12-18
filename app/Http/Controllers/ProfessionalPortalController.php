<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\ProfessionalKycRequirement;
use App\Models\ProfessionalKycSubmission;
use App\Models\ProfessionalPortalType;
use App\Models\ProfessionalProfile;
use App\Models\Setting;
use App\Models\TrustBadgeTier;
use App\Models\User;
use App\Services\DocumentVerificationService;
use App\Services\ImageWatermarkService;
use App\Support\BarcodeSvgGenerator;
use App\Support\QrSvgGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Technology-services specialist profiles, a 10-step professional wizard,
 * branded CVs, digital QR cards, vCards and public profile sharing.
 */
class ProfessionalPortalController extends Controller
{
    public function __construct(
        protected DocumentVerificationService $documentVerification,
        protected ImageWatermarkService $watermark,
    ) {}

    public function directory(Request $request, ?string $typeSlug = null): View
    {
        $portalTypes = ProfessionalPortalType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $activeType = $typeSlug
            ? $portalTypes->firstWhere('slug', $typeSlug)
            : null;

        $q = trim((string) $request->query('q', ''));
        $county = trim((string) $request->query('county', ''));

        $viewer = $request->user();
        $hasVisibility = \Illuminate\Support\Facades\Schema::hasColumn('professional_profiles', 'visibility');

        $profiles = ProfessionalProfile::query()
            ->with('portalType')
            ->where(function ($vis) use ($viewer, $hasVisibility) {
                // Publicly visible published profiles
                $vis->where(function ($pub) use ($hasVisibility) {
                    $pub->where('is_published', true);
                    if ($hasVisibility) {
                        $pub->where('visibility', 'public');
                    }
                });
                // Owner can also search & view their own private/expired profile
                if ($viewer && ! $viewer->isAdmin()) {
                    $vis->orWhere('user_id', $viewer->id);
                }
                // Admin can search & view all profiles including private/expired
                if ($viewer && $viewer->isAdmin()) {
                    $vis->orWhereNotNull('id');
                }
            })
            ->when($activeType, fn ($query) => $query->where('portal_type_id', $activeType->id))
            ->when($county !== '', fn ($query) => $query->where('county', $county))
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('full_name', 'like', "%{$q}%")
                    ->orWhere('headline', 'like', "%{$q}%")
                    ->orWhere('organization_name', 'like', "%{$q}%")
                    ->orWhere('town', 'like', "%{$q}%");
            }))
            ->orderByDesc('is_featured')
            ->orderByDesc('points')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        $tiers = TrustBadgeTier::query()->where('is_active', true)->orderBy('min_points')->get();

        return view('professionals.directory', compact('portalTypes', 'activeType', 'profiles', 'tiers', 'q', 'county'));
    }

    public function show(string $slug): View
    {
        $profile = ProfessionalProfile::query()
            ->with(['portalType', 'user'])
            ->where('slug', $slug)
            ->firstOrFail();

        if (! $profile->canBeViewedBy(auth()->user())) {
            abort(404);
        }

        $isPrivateView = ! $profile->isPubliclyVisible();
        if (! $isPrivateView) {
            $profile->increment('profile_views');
        }
        $badge = $profile->badgeTier();
        $qrUri = QrSvgGenerator::dataUri($profile->publicUrl(), 150);
        $nextTier = TrustBadgeTier::query()
            ->where('is_active', true)
            ->where('min_points', '>', (int) $profile->points)
            ->orderBy('min_points')
            ->first();

        return view('professionals.show', compact('profile', 'badge', 'qrUri', 'nextTier', 'isPrivateView'));
    }

    public function qrCard(string $slug): View
    {
        $profile = ProfessionalProfile::query()->with('portalType')->where('slug', $slug)->firstOrFail();
        if (! $profile->canBeViewedBy(auth()->user())) {
            abort(404);
        }
        $badge = $profile->badgeTier();
        $qrUri = QrSvgGenerator::dataUri($profile->publicUrl(), 200);
        $barcodeUri = BarcodeSvgGenerator::dataUri(strtoupper('PRO-'.$profile->id.'-'.substr(md5($profile->slug), 0, 6)), 38, true);

        return view('professionals.qr-card', compact('profile', 'badge', 'qrUri', 'barcodeUri'));
    }

    public function vcard(string $slug): Response
    {
        $profile = ProfessionalProfile::query()->with('portalType')->where('slug', $slug)->firstOrFail();
        if (! $profile->canBeViewedBy(auth()->user())) {
            abort(404);
        }
        $filename = Str::slug($profile->full_name ?: $profile->slug).'.vcf';

        return response($profile->toVcardString(), 200, [
            'Content-Type' => 'text/vcard; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function cvPdf(string $slug): Response
    {
        $profile = ProfessionalProfile::query()->with('portalType')->where('slug', $slug)->firstOrFail();
        if (! $profile->canBeViewedBy(auth()->user())) {
            abort(404);
        }
        $badge = $profile->badgeTier();
        $seal = $this->documentVerification->makeSeal([
            'document_type' => 'professional_cv',
            'title' => 'Verified Professional CV — '.$profile->full_name,
            'reference_number' => 'PRO-CV-'.str_pad((string) $profile->id, 5, '0', STR_PAD_LEFT),
            'holder_name' => $profile->full_name,
            'holder_email' => $profile->email,
            'holder_phone' => $profile->phone,
            'subject_type' => ProfessionalProfile::class,
            'subject_id' => $profile->id,
            'metadata_json' => [
                'portal' => $profile->portalType?->name,
                'county' => $profile->county,
                'points' => $profile->points,
                'kyc_status' => $profile->kyc_status,
            ],
        ]);

        if (! $profile->verification_code && $seal['code']) {
            $profile->update(['verification_code' => $seal['code']]);
        }

        $docLang = \App\Services\DocumentTranslationService::resolve(request()->query('lang', 'en'));
        $docLabels = \App\Services\DocumentTranslationService::labels($docLang);
        $html = view('pdf.professional-cv', compact('profile', 'badge', 'seal', 'docLabels', 'docLang'))->render();

        if (class_exists(Pdf::class)) {
            $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="cv-'.Str::slug($profile->full_name).'.pdf"',
            ]);
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function wizard(Request $request, ?int $step = null): View
    {
        /** @var User $user */
        $user = $request->user();
        $portalTypes = ProfessionalPortalType::query()->where('is_active', true)->orderBy('sort_order')->get();
        if ($portalTypes->isEmpty()) {
            app(\Database\Seeders\ProfessionalPortalTypesSeeder::class)->run();
            $portalTypes = ProfessionalPortalType::query()->where('is_active', true)->orderBy('sort_order')->get();
        }
        $firstTypeId = $portalTypes->first()?->id;

        $profile = ProfessionalProfile::query()->where('user_id', $user->id)->first();
        if (! $profile) {
            $baseSlug = Str::slug($user->name ?: 'pro-'.$user->id);
            $slug = $baseSlug;
            $n = 1;
            while (ProfessionalProfile::query()->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$n++;
            }
            $profile = ProfessionalProfile::query()->create([
                'user_id' => $user->id,
                'portal_type_id' => $firstTypeId,
                'slug' => substr($slug, 0, 130),
                'full_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'whatsapp' => $user->whatsapp_number ?: $user->phone,
                'county' => $user->county ?: 'Nairobi',
                'town' => $user->town,
                'wizard_step' => 1,
            ]);
        }

        $activeStep = max(1, min(10, $step ?? (int) $profile->wizard_step ?: 1));
        $portalSlug = $profile->portalType?->slug ?? 'all';
        $kycRequirements = ProfessionalKycRequirement::query()
            ->where('is_active', true)
            ->whereIn('portal_type_slug', ['all', $portalSlug])
            ->orderBy('sort_order')
            ->get();
        $submissions = $profile->kycSubmissions()->get()->keyBy('requirement_code');

        $steps = [
            1 => 'Portal & Role',
            2 => 'Photo & Contact',
            3 => 'Location & Areas',
            4 => 'Pro Summary',
            5 => 'Experience',
            6 => 'Education',
            7 => 'Certifications',
            8 => 'Skills',
            9 => 'Services & Portfolio',
            10 => 'KYC & Publish',
        ];

        return view('professionals.wizard', compact('profile', 'portalTypes', 'activeStep', 'steps', 'kycRequirements', 'submissions'));
    }

    public function saveWizardStep(Request $request, int $step): RedirectResponse
    {
        $step = max(1, min(10, $step));
        /** @var User $user */
        $user = $request->user();
        $profile = ProfessionalProfile::query()->where('user_id', $user->id)->firstOrFail();

        if ($step === 1) {
            $data = $request->validate([
                'portal_type_id' => 'required|integer|exists:professional_portal_types,id',
                'full_name' => 'required|string|max:150',
                'headline' => 'required|string|max:190',
                'organization_name' => 'nullable|string|max:160',
                'years_experience' => 'nullable|integer|min:0|max:60',
            ]);
            $profile->fill([
                'portal_type_id' => (int) $data['portal_type_id'],
                'full_name' => $data['full_name'],
                'headline' => $data['headline'],
                'organization_name' => ($data['organization_name'] ?? '') ?: null,
                'years_experience' => (int) ($data['years_experience'] ?? 0),
            ]);
        } elseif ($step === 2) {
            $data = $request->validate([
                'email' => 'required|email|max:160',
                'phone' => 'required|string|max:60',
                'whatsapp' => 'nullable|string|max:60',
                'photo_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:4096',
                'cover_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:6144',
            ]);
            $profile->email = $data['email'];
            $profile->phone = $data['phone'];
            $profile->whatsapp = ($data['whatsapp'] ?? '') ?: $data['phone'];
            if ($request->hasFile('photo_file')) {
                $profile->photo_path = $this->uploadFile($request->file('photo_file'), 'uploads/professionals/'.$profile->id, 'avatar', false);
            }
            if ($request->hasFile('cover_file')) {
                $profile->cover_path = $this->uploadFile($request->file('cover_file'), 'uploads/professionals/'.$profile->id, 'cover', true);
            }
        } elseif ($step === 3) {
            $data = $request->validate([
                'county' => 'required|string|max:80',
                'town' => 'nullable|string|max:100',
                'address' => 'nullable|string|max:220',
                'coverage_lines' => 'nullable|string|max:600',
            ]);
            $profile->county = $data['county'];
            $profile->town = ($data['town'] ?? '') ?: null;
            $profile->address = ($data['address'] ?? '') ?: null;
            $profile->coverage_counties_json = $this->splitList($data['coverage_lines'] ?? '');
        } elseif ($step === 4) {
            $data = $request->validate([
                'summary' => 'required|string|min:20|max:2500',
                'languages_lines' => 'nullable|string|max:300',
                'hourly_rate_usd' => 'nullable|numeric|min:0|max:500000',
            ]);
            $profile->summary = $data['summary'];
            $profile->languages_json = $this->splitList(($data['languages_lines'] ?? '') ?: 'English, Kiswahili');
            $profile->hourly_rate_usd = isset($data['hourly_rate_usd']) && $data['hourly_rate_usd'] !== '' ? (float) $data['hourly_rate_usd'] : null;
        } elseif ($step === 5) {
            $profile->experience_json = $this->parseStructuredLines((string) $request->input('experience_lines', ''), ['role', 'company', 'period', 'details']);
        } elseif ($step === 6) {
            $profile->education_json = $this->parseStructuredLines((string) $request->input('education_lines', ''), ['qualification', 'institution', 'year']);
        } elseif ($step === 7) {
            $profile->certifications_json = $this->parseStructuredLines((string) $request->input('certifications_lines', ''), ['title', 'issuer', 'license_no', 'year']);
        } elseif ($step === 8) {
            $profile->skills_json = $this->splitList((string) $request->input('skills_lines', ''));
        } elseif ($step === 9) {
            $request->validate(['portfolio_files.*' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:6144']);
            $profile->services_json = $this->parseStructuredLines((string) $request->input('services_lines', ''), ['service', 'price_usd', 'duration']);
            $gallery = is_array($profile->portfolio_photos_json) ? $profile->portfolio_photos_json : [];
            if ($request->hasFile('portfolio_files')) {
                foreach ($request->file('portfolio_files') as $pf) {
                    if ($pf && $pf->isValid()) {
                        $gallery[] = $this->uploadFile($pf, 'uploads/professionals/'.$profile->id, 'work', true);
                    }
                }
            }
            $profile->portfolio_photos_json = array_slice($gallery, 0, 10);
        } elseif ($step === 10) {
            $request->validate(['kyc_files.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:8192']);
            $kycFiles = $request->file('kyc_files', []);
            if (is_array($kycFiles)) {
                foreach ($kycFiles as $code => $file) {
                    if ($file && $file->isValid()) {
                        $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $code) ?: 'doc';
                        $path = $this->uploadFile($file, 'uploads/kyc/professionals/'.$profile->id, $safeCode, false);
                        ProfessionalKycSubmission::query()->updateOrCreate(
                            ['profile_id' => $profile->id, 'requirement_code' => $safeCode],
                            [
                                'file_path' => $path,
                                'original_name' => Str::limit($file->getClientOriginalName(), 180),
                                'status' => 'pending',
                            ]
                        );
                    }
                }
            }
            $wasPublished = (bool) $profile->is_published;
            $profile->kyc_status = $profile->kyc_status === 'verified' ? 'verified' : 'pending';
            $profile->is_published = true;
            $profile->wizard_step = 10;
            $profile->recalculateCompleteness();
            $profile->save();

            if (! $wasPublished && $profile->completeness_percent >= 50) {
                $bonus = (int) Setting::getValue('professionals.points_profile_complete', 50);
                if ($bonus > 0) {
                    $profile->awardPoints($bonus, 'Completed 10-step technology professional profile');
                }
            }

            return redirect()->route('professionals.show', $profile->slug)
                ->with('success', 'Your technology professional profile is published. Verification status is shown clearly to visitors.');
        }

        $profile->wizard_step = max((int) $profile->wizard_step, min(10, $step + 1));
        $profile->recalculateCompleteness();
        $profile->save();

        return redirect()->route('professional.wizard', min(10, $step + 1))
            ->with('success', "Resume step {$step} saved ({$profile->completeness_percent}% complete).");
    }

    /**
     * @return list<string>
     */
    protected function splitList(string $raw): array
    {
        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $parts), static fn ($v) => $v !== '')));
    }

    /**
     * Parses pipe-delimited lines (`Field 1 | Field 2 | Field 3`) into structured associative arrays.
     *
     * @param  list<string>  $keys
     * @return list<array<string, string>>
     */
    protected function parseStructuredLines(string $raw, array $keys): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $row = [];
            foreach ($keys as $idx => $key) {
                $row[$key] = $parts[$idx] ?? '';
            }
            if ($row[$keys[0]] !== '') {
                $out[] = $row;
            }
        }

        return $out;
    }

    protected function uploadFile(\Illuminate\Http\UploadedFile $file, string $relDir, string $prefix, bool $applyWatermark): string
    {
        $abs = public_path($relDir);
        if (! is_dir($abs)) {
            @mkdir($abs, 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $safeExt = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'png';
        $name = $prefix.'-'.date('YmdHis').'-'.Str::lower(Str::random(5)).'.'.$safeExt;
        $file->move($abs, $name);

        if ($applyWatermark && in_array($safeExt, ['jpg', 'jpeg', 'png', 'webp'], true) && $this->watermark->isWatermarkEnabled()) {
            $this->watermark->stampBottomLeftLogo($abs.'/'.$name);
        }

        return '/'.$relDir.'/'.$name;
    }
}
