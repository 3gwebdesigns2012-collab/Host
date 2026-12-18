<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentClick;
use App\Models\SalesAgentCommissionMatrix;
use App\Models\SalesAgentEarning;
use App\Models\SalesAgentMessage;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\SalesAgentReferral;
use App\Services\SalesAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class SalesAgentPortalController extends Controller
{
    public function __construct(
        private readonly SalesAgentService $service,
    ) {}

    private function resolveAgent(Request $request): SalesAgentProfile
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }
        if ($user->role !== 'sales_agent' && ! $user->isAdmin()) {
            abort(403, 'This private portal is restricted to approved Sales Agents.');
        }

        if ($user->isAdmin() && $request->filled('preview_agent')) {
            return SalesAgentProfile::with(['user', 'coupon'])->findOrFail((int) $request->query('preview_agent'));
        }

        $profile = SalesAgentProfile::with(['user', 'coupon'])->where('user_id', $user->id)->first();
        if (! $profile) {
            $profile = $this->service->provisionAgentProfile($user);
        }

        return $profile;
    }

    public function dashboard(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        $settings = $this->service->settings();
        $matrix = SalesAgentCommissionMatrix::where('is_active', true)->orderBy('sort_order')->get();

        // Next tier threshold calculation
        $signups = (int) $agent->total_signups;
        $nextTier = match ($agent->tier) {
            'bronze' => ['name' => 'Silver', 'target' => (int) $settings->silver_min_signups],
            'silver' => ['name' => 'Gold', 'target' => (int) $settings->gold_min_signups],
            'gold' => ['name' => 'Platinum', 'target' => (int) $settings->platinum_min_signups],
            default => ['name' => 'Platinum (Max)', 'target' => max(1, $signups)],
        };
        $tierPct = min(100, (int) round(($signups / max(1, $nextTier['target'])) * 100));

        // 14-day click sparkline summary
        $clicksByDay = SalesAgentClick::where('agent_id', $agent->id)
            ->where('clicked_at', '>=', now()->subDays(13)->startOfDay())
            ->get()
            ->groupBy(fn ($c) => $c->clicked_at->format('M d'))
            ->map->count();

        // Anonymized top 10 leaderboard (privacy-safe: NO public full profiles!)
        $leaderboard = SalesAgentProfile::with('user:id,name,county')
            ->where('status', 'active')
            ->orderByDesc('lifetime_earnings')
            ->limit(10)
            ->get()
            ->map(function ($row, $idx) use ($agent) {
                $first = explode(' ', (string) ($row->user?->name ?? 'Agent'))[0];
                $masked = $row->id === $agent->id ? ($row->user?->name.' (You)') : ($first.' • '.$row->agent_code);

                return [
                    'rank' => $idx + 1,
                    'label' => $masked,
                    'county' => $row->user?->county ?? 'Kenya',
                    'tier' => $row->tier,
                    'signups' => $row->total_signups,
                    'earnings' => (float) $row->lifetime_earnings,
                    'is_me' => $row->id === $agent->id,
                ];
            });

        $recentEarnings = SalesAgentEarning::where('agent_id', $agent->id)->latest('id')->limit(6)->get();
        $unreadMessages = SalesAgentMessage::where(fn ($q) => $q->where('agent_id', $agent->id)->orWhere('is_broadcast', true))
            ->where('is_from_admin', true)
            ->whereNull('read_at')
            ->count();

        $monthEarnings = (float) SalesAgentEarning::where('agent_id', $agent->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('net_amount');

        return view('sales-agent.dashboard', compact(
            'agent',
            'settings',
            'matrix',
            'nextTier',
            'tierPct',
            'clicksByDay',
            'leaderboard',
            'recentEarnings',
            'unreadMessages',
            'monthEarnings',
        ));
    }

    public function onboarding(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        $settings = $this->service->settings();
        $counties = config('kenya.counties', ['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Kiambu']);
        $step = max(1, min(5, (int) $request->query('step', 1)));

        return view('sales-agent.onboarding', compact('agent', 'settings', 'counties', 'step'));
    }

    public function saveOnboarding(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $step = max(1, min(5, (int) $request->input('step', 1)));
        $user = $agent->user;

        if ($step === 1) {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'phone' => ['required', 'string', 'max:32'],
                'county' => ['nullable', 'string', 'max:80'],
                'address' => ['nullable', 'string', 'max:200'],
                'monthly_goal_kes' => ['nullable', 'numeric', 'min:1000', 'max:5000000'],
            ]);
            if ($user) {
                $user->forceFill([
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'county' => $data['county'] ?? $user->county,
                ])->save();
            }
            $agent->forceFill([
                'address' => $data['address'] ?? $agent->address,
                'monthly_goal_kes' => $data['monthly_goal_kes'] ?? $agent->monthly_goal_kes,
            ])->save();
        } elseif ($step === 2) {
            $data = $request->validate([
                'mpesa_number' => ['required', 'string', 'max:32'],
                'mpesa_name' => ['required', 'string', 'max:120'],
                'bank_name' => ['nullable', 'string', 'max:100'],
                'bank_account' => ['nullable', 'string', 'max:60'],
                'bank_branch' => ['nullable', 'string', 'max:100'],
            ]);
            $agent->forceFill([
                'mpesa_number' => $data['mpesa_number'],
                'mpesa_name' => $data['mpesa_name'],
                'bank_account_json' => [
                    'bank_name' => $data['bank_name'] ?? '',
                    'account_number' => $data['bank_account'] ?? '',
                    'branch' => $data['bank_branch'] ?? '',
                ],
            ])->save();
        } elseif ($step === 3) {
            $data = $request->validate([
                'kra_pin' => ['required', 'string', 'max:32'],
                'marketing_experience' => ['nullable', 'string', 'max:1000'],
            ]);
            $agent->forceFill([
                'kra_pin' => strtoupper(trim($data['kra_pin'])),
                'marketing_experience' => $data['marketing_experience'] ?? null,
            ])->save();
        } elseif ($step === 4) {
            $request->validate([
                'national_id_front' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,webp', 'max:4096'],
                'national_id_back' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,webp', 'max:4096'],
                'selfie_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            ]);

            $dir = storage_path('app/private/agent-kyc/'.$agent->id);
            File::ensureDirectoryExists($dir);

            $updates = [];
            foreach (['national_id_front' => 'id_front', 'national_id_back' => 'id_back', 'selfie_file' => 'selfie'] as $input => $prefix) {
                if ($request->hasFile($input)) {
                    $file = $request->file($input);
                    $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                    $name = $prefix.'_'.time().'.'.$ext;
                    $file->move($dir, $name);
                    $col = $input === 'selfie_file' ? 'selfie_path' : $input;
                    $updates[$col] = 'private/agent-kyc/'.$agent->id.'/'.$name;
                }
            }
            if ($updates !== []) {
                $updates['kyc_status'] = 'pending';
                $agent->forceFill($updates)->save();
            }
        } elseif ($step === 5) {
            $request->validate([
                'accept_terms' => ['accepted'],
            ]);
            $updates = [
                'terms_accepted_at' => $agent->terms_accepted_at ?? now(),
            ];
            if ($request->input('quiz_wht') === '5' && $request->input('quiz_cookie') === '90') {
                $updates['training_certified_at'] = now();
            }
            if ($agent->kyc_status === 'incomplete' && $agent->mpesa_number) {
                $updates['kyc_status'] = 'pending';
            }
            $agent->forceFill($updates)->save();
            if ($user) {
                $user->forceFill(['profile_completion_status' => 'complete'])->save();
            }
        }

        $pct = $agent->fresh('user')->recalculateCompleteness();
        $agent->forceFill(['profile_completion_percent' => $pct])->save();

        if ($step < 5) {
            return redirect()->route('sales-agent.onboarding', ['step' => $step + 1])
                ->with('success', "Step {$step} saved! Profile completeness: {$pct}%.");
        }

        return redirect()->route('sales-agent.dashboard')
            ->with('success', 'Onboarding & KYC submitted! Your private Sales Agent profile is ready.');
    }

    /**
     * Part 64: Lock referrals, marketing banners, earnings analytics & payout screens
     * until an unverified sales agent pays their refundable verification deposit
     * (when verification_fee_required is enabled for the active tenant).
     */
    private function gateRedirect(Request $request, SalesAgentProfile $agent): ?RedirectResponse
    {
        if ($request->user()?->isAdmin()) {
            return null;
        }
        if ($agent->requiresVerificationGate()) {
            return redirect()
                ->route('sales-agent.verify')
                ->with('warning', 'Complete your account verification to unlock referral links, coupons, marketing materials, earnings analytics, and payout requests. Your refundable deposit is credited straight into your Agent Wallet.');
        }

        return null;
    }

    public function referrals(Request $request): View|RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ($redir = $this->gateRedirect($request, $agent)) {
            return $redir;
        }
        $status = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));

        $referrals = SalesAgentReferral::with('referredUser:id,name,email,role,county,created_at')
            ->where('agent_id', $agent->id)
            ->when($status !== '', fn ($qr) => $qr->where('status', $status))
            ->when($q !== '', fn ($qr) => $qr->whereHas('referredUser', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('sales-agent.referrals', compact('agent', 'referrals', 'status', 'q'));
    }

    public function updateReferralNote(Request $request, SalesAgentReferral $referral): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ((int) $referral->agent_id !== (int) $agent->id && ! $request->user()->isAdmin()) {
            abort(403);
        }

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'string', 'max:200'],
        ]);
        $referral->update($data);

        return back()->with('success', 'Referral CRM note saved.');
    }

    public function earnings(Request $request): View|RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ($redir = $this->gateRedirect($request, $agent)) {
            return $redir;
        }
        $status = trim((string) $request->query('status', ''));

        $earnings = SalesAgentEarning::with('referral.referredUser:id,name')
            ->where('agent_id', $agent->id)
            ->when($status !== '', fn ($qr) => $qr->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $settings = $this->service->settings();

        return view('sales-agent.earnings', compact('agent', 'earnings', 'status', 'settings'));
    }

    public function payouts(Request $request): View|RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ($redir = $this->gateRedirect($request, $agent)) {
            return $redir;
        }
        $payouts = SalesAgentPayout::where('agent_id', $agent->id)->latest('id')->paginate(20);
        $settings = $this->service->settings();

        return view('sales-agent.payouts', compact('agent', 'payouts', 'settings'));
    }

    public function payoutReceipt(Request $request, SalesAgentPayout $payout): View
    {
        $agent = $this->resolveAgent($request);
        if ((int) $payout->agent_id !== (int) $agent->id && ! $request->user()->isAdmin()) {
            abort(403);
        }
        $payout->load(['agent.user', 'earnings']);
        $settings = $this->service->settings();

        return view('sales-agent.payout-receipt', compact('payout', 'settings'));
    }

    public function banners(Request $request): View|RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ($redir = $this->gateRedirect($request, $agent)) {
            return $redir;
        }
        $platform = trim((string) $request->query('platform', ''));
        $theme = trim((string) $request->query('theme', ''));

        $templates = SalesAgentBannerTemplate::where('is_active', true)
            ->when($platform !== '', fn ($qr) => $qr->where('platform', $platform))
            ->when($theme !== '', fn ($qr) => $qr->where('theme', $theme))
            ->orderBy('sort_order')
            ->get();

        $platforms = SalesAgentBannerTemplate::where('is_active', true)->distinct()->pluck('platform');
        $settings = $this->service->settings();

        return view('sales-agent.banners', compact('agent', 'templates', 'platforms', 'platform', 'theme', 'settings'));
    }

    public function bannerSvg(Request $request, SalesAgentBannerTemplate $template): Response
    {
        $agent = $this->resolveAgent($request);
        $custom = $this->extractBannerCustomOptions($request);

        $svg = $this->service->renderBannerSvg($template, $agent, $custom);

        $headers = [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($request->boolean('download')) {
            $template->increment('downloads_count');
            $filename = $this->sanitizeBannerFilename($template, $agent, 'svg');
            $headers['Content-Disposition'] = 'attachment; filename="'.$filename.'"';
        }

        return response($svg, 200, $headers);
    }

    /**
     * Direct server-side HD PNG download fallback (used when a browser/WebView cannot run client-side
     * canvas rasterization or JS is unavailable). Rasterizes via Imagick / rsvg-convert / ImageMagick
     * when installed on the server; otherwise falls back cleanly to a downloadable SVG attachment
     * (or 422 JSON when strict=1 / expectsJson).
     */
    public function bannerPng(Request $request, SalesAgentBannerTemplate $template): Response|JsonResponse
    {
        $agent = $this->resolveAgent($request);
        $custom = $this->extractBannerCustomOptions($request);
        $svg = $this->service->renderBannerSvg($template, $agent, $custom);

        $width = max(120, min(2400, (int) ($template->width ?: 1080)));
        $height = max(60, min(2400, (int) ($template->height ?: 1080)));
        $pngBytes = $this->rasterizeSvgToPng($svg, $width, $height);

        if ($pngBytes !== null) {
            $template->increment('downloads_count');
            $filename = $this->sanitizeBannerFilename($template, $agent, 'png');

            return response($pngBytes, 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Content-Length' => (string) strlen($pngBytes),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        if ($request->expectsJson() || $request->boolean('strict')) {
            return response()->json([
                'ok' => false,
                'message' => 'Server-side PNG rasterizer is unavailable on this host. Use the HD PNG button or SVG download.',
            ], 422);
        }

        $template->increment('downloads_count');
        $filename = $this->sanitizeBannerFilename($template, $agent, 'svg');

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Streams back a browser-rasterized banner PNG/JPEG with a genuine HTTP Content-Disposition
     * attachment header so Android Chrome DownloadManager, iOS Safari, and in-app WebViews
     * (WhatsApp/Instagram/Facebook) save the HD image reliably even when blob: downloads are blocked.
     * Also accepts track_only=1 to increment template download analytics for direct blob downloads.
     */
    public function downloadRenderedBanner(Request $request, SalesAgentBannerTemplate $template): Response|JsonResponse
    {
        $agent = $this->resolveAgent($request);

        if ($request->boolean('track_only')) {
            $template->increment('downloads_count');

            return response('', 204);
        }

        $maxBytes = 12 * 1024 * 1024;
        $bytes = null;

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            if ($file && $file->isValid()) {
                $size = (int) $file->getSize();
                if ($size > 64 && $size <= $maxBytes) {
                    $read = @file_get_contents($file->getRealPath());
                    if (is_string($read)) {
                        $bytes = $read;
                    }
                }
            }
        } elseif ($request->filled('image_base64')) {
            $raw = trim((string) $request->input('image_base64'));
            if (str_starts_with($raw, 'data:')) {
                $commaPos = strpos($raw, ',');
                $raw = $commaPos !== false ? substr($raw, $commaPos + 1) : '';
            }
            if ($raw !== '' && strlen($raw) <= 16_800_000) {
                $decoded = base64_decode($raw, true);
                if (is_string($decoded) && strlen($decoded) > 64 && strlen($decoded) <= $maxBytes) {
                    $bytes = $decoded;
                }
            }
        }

        if ($bytes === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Missing or oversized rendered banner image (max 12 MB).',
            ], 422);
        }

        $isPng = str_starts_with($bytes, "\x89PNG\r\n\x1a\n");
        $isJpeg = str_starts_with($bytes, "\xFF\xD8\xFF");

        if (! $isPng && ! $isJpeg) {
            return response()->json([
                'ok' => false,
                'message' => 'Invalid image payload. Expected PNG or JPEG binary data.',
            ], 422);
        }

        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($bytes);
            $expectedType = $isPng ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
            if (! is_array($info)
                || ($info[2] ?? 0) !== $expectedType
                || ($info[0] ?? 0) < 16
                || ($info[1] ?? 0) < 16
                || ($info[0] ?? 0) > 4096
                || ($info[1] ?? 0) > 4096) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Corrupt or invalid image dimensions.',
                ], 422);
            }
        }

        $mime = $isPng ? 'image/png' : 'image/jpeg';
        $ext = $isPng ? 'png' : 'jpg';
        $filename = $this->sanitizeBannerFilename($template, $agent, $ext);

        $template->increment('downloads_count');

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function extractBannerCustomOptions(Request $request): array
    {
        $custom = [];
        if ($this->service->settings()->agent_can_customize_banners) {
            if ($request->filled('headline')) {
                $custom['headline'] = substr((string) $request->query('headline'), 0, 120);
            }
            if ($request->filled('subheadline')) {
                $custom['subheadline'] = substr((string) $request->query('subheadline'), 0, 180);
            }
            if ($request->filled('cta')) {
                $custom['cta_text'] = substr((string) $request->query('cta'), 0, 80);
            }
        }

        return $custom;
    }

    private function sanitizeBannerFilename(SalesAgentBannerTemplate $template, SalesAgentProfile $agent, string $ext): string
    {
        $slug = preg_replace('/[^a-z0-9_-]+/', '-', strtolower((string) ($template->slug ?: 'banner'))) ?: 'banner';
        $codeRaw = (string) ($agent->coupon?->code ?: $agent->referral_code ?: $agent->agent_code ?: 'agent');
        $code = preg_replace('/[^a-z0-9_-]+/', '', strtolower($codeRaw)) ?: 'agent';
        $safeExt = in_array($ext, ['png', 'jpg', 'svg'], true) ? $ext : 'png';

        return trim($slug, '-').'-'.$code.'.'.$safeExt;
    }

    private function rasterizeSvgToPng(string $svg, int $width, int $height): ?string
    {
        // Legacy librsvg/ImageMagick delegates expect xlink:href on <image> elements.
        $compatSvg = $svg;
        if (! str_contains($compatSvg, 'xmlns:xlink=')) {
            $compatSvg = (string) preg_replace(
                '/<svg\b/',
                '<svg xmlns:xlink="http://www.w3.org/1999/xlink"',
                $compatSvg,
                1
            );
        }
        $compatSvg = (string) preg_replace('/<image\s+href="/', '<image xlink:href="', $compatSvg);

        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                $im->setBackgroundColor(new \ImagickPixel('#0b1325'));
                $im->readImageBlob('<?xml version="1.0" encoding="UTF-8"?>'."\n".$compatSvg);
                $im->setImageFormat('png32');
                if ($im->getImageWidth() !== $width || $im->getImageHeight() !== $height) {
                    $im->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1, false);
                }
                $blob = $im->getImageBlob();
                $im->clear();
                $im->destroy();
                if (is_string($blob) && strlen($blob) > 512 && str_starts_with($blob, "\x89PNG\r\n\x1a\n")) {
                    return $blob;
                }
            } catch (\Throwable) {
                // Fall through to CLI converters or graceful client/SVG fallback.
            }
        }

        if (! function_exists('proc_open')) {
            return null;
        }

        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        if (in_array('proc_open', $disabled, true)) {
            return null;
        }

        $candidates = [
            'rsvg' => ['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert'],
            'magick' => ['/usr/bin/magick', '/usr/local/bin/magick'],
            'convert' => ['/usr/bin/convert', '/usr/local/bin/convert'],
        ];

        $tool = null;
        $bin = null;
        foreach ($candidates as $type => $paths) {
            foreach ($paths as $path) {
                if (@is_executable($path)) {
                    $tool = $type;
                    $bin = $path;
                    break 2;
                }
            }
        }

        if ($tool === null || $bin === null) {
            return null;
        }

        $tmpBase = @tempnam(sys_get_temp_dir(), 'kad_bnr_');
        if (! is_string($tmpBase) || $tmpBase === '') {
            return null;
        }
        $inFile = $tmpBase.'.svg';
        $outFile = $tmpBase.'.png';
        @unlink($tmpBase);

        try {
            if (@file_put_contents($inFile, $compatSvg) === false) {
                return null;
            }

            $cmd = match ($tool) {
                'rsvg' => [$bin, '-w', (string) $width, '-h', (string) $height, '-f', 'png', '-o', $outFile, $inFile],
                default => [$bin, '-background', '#0b1325', 'svg:'.$inFile, '-resize', $width.'x'.$height.'!', 'png:'.$outFile],
            };

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (! is_resource($proc)) {
                return null;
            }
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exit = proc_close($proc);

            if ($exit === 0 && is_file($outFile) && filesize($outFile) > 512) {
                $png = @file_get_contents($outFile);
                if (is_string($png) && str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
                    return $png;
                }
            }
        } catch (\Throwable) {
            return null;
        } finally {
            @unlink($inFile);
            @unlink($outFile);
        }

        return null;
    }

    public function messages(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        SalesAgentMessage::where('agent_id', $agent->id)
            ->where('is_from_admin', true)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = SalesAgentMessage::with('sender:id,name,role')
            ->where(fn ($q) => $q->where('agent_id', $agent->id)->orWhere('is_broadcast', true))
            ->latest('id')
            ->paginate(25);

        return view('sales-agent.messages', compact('agent', 'messages'));
    }

    public function sendMessage(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:3000'],
        ]);

        SalesAgentMessage::create([
            'agent_id' => $agent->id,
            'sender_id' => $request->user()->id,
            'is_from_admin' => false,
            'is_broadcast' => false,
            'subject' => $data['subject'] ?? 'Agent Inquiry',
            'body' => $data['body'],
        ]);

        return back()->with('success', 'Message sent to the Admin Sales Agent desk.');
    }
}
