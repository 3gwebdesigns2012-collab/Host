<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\AgentVideo;
use App\Models\AgentVideoScript;
use App\Models\AiVoiceProfile;
use App\Models\SalesAgentProfile;
use App\Models\Tenant;
use App\Models\TenantVideoBranding;
use App\Models\VideoExportPreset;
use App\Models\VideoMusicTrack;
use App\Models\VideoShareEvent;
use App\Models\VideoTemplate;
use App\Models\VideoTemplateCategory;
use App\Services\SalesAgentService;
use App\Services\VideoStudioScriptService;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Part 12 (Parts 75–81): Sales Agent AI Video Generator, 120-Template Gallery,
 * Voice/Webcam Recording Studio with Real-Time Background Removal, AI Audio/Video Enhancement,
 * Off-Face Referral Code Overlay (Left/Right Safe Zone), & Tracked Social Sharing.
 */
class SalesAgentVideoStudioController extends Controller
{
    public function __construct(
        protected SalesAgentService $agentService,
        protected VideoStudioScriptService $scriptService,
    ) {}

    protected function resolveAgent(Request $request): SalesAgentProfile
    {
        $user = $request->user();
        abort_unless($user && ($user->isSalesAgent() || $user->isAdmin()), 403);

        return $this->agentService->provisionAgentProfile($user);
    }

    public function studio(Request $request): View|RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if (! $request->user()->isAdmin() && $agent->requiresVerificationGate()) {
            return redirect()->route('sales-agent.verify')
                ->with('warning', 'Complete your refundable verification deposit (credited 100% into your Agent Wallet) to unlock the AI Video Marketing Studio.');
        }

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $brand = BrandingConfig::site();
        $vBrand = TenantVideoBranding::forTenant($tid);

        $catSlug = trim((string) $request->query('category', ''));
        $q = trim((string) $request->query('q', ''));
        $ratio = trim((string) $request->query('ratio', ''));

        $categories = VideoTemplateCategory::query()->where('is_active', true)->where('slug', 'digital-services')->orderBy('sort_order')->get();
        $templates = VideoTemplate::with('category')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category->where('is_active', true)->where('slug', 'digital-services'))
            ->where(static fn ($qr) => $qr->whereNull('tenant_id')->orWhere('tenant_id', $tid))
            ->when($catSlug !== '', fn ($qr) => $qr->whereHas('category', fn ($c) => $c->where('slug', $catSlug)))
            ->when($ratio !== '', fn ($qr) => $qr->where('default_aspect_ratio', $ratio))
            ->when($q !== '', fn ($qr) => $qr->where(fn ($s) => $s->where('title', 'like', "%{$q}%")->orWhere('headline_template', 'like', "%{$q}%")->orWhere('banner_tag', 'like', "%{$q}%")))
            ->orderByDesc('is_featured')
            ->orderBy('id')
            ->get();

        $musicTracks = VideoMusicTrack::query()->where('is_active', true)->orderBy('title')->limit(50)->get();
        $voices = AiVoiceProfile::query()->where('is_active', true)->orderBy('language_code')->orderBy('name')->get();
        $presets = VideoExportPreset::query()->orderBy('sort_order')->get();
        $myVideos = AgentVideo::with('template:id,title,banner_tag,backdrop_image')
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(24)
            ->get();
        $myScripts = AgentVideoScript::query()
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->limit(15)
            ->get();

        $tenantDomain = $brand['tenant_domain'] ?? (parse_url(url('/'), PHP_URL_HOST) ?: 'marketplace.local');
        $vars = [
            'Tenant Name' => $brand['trade_name'] ?? 'Remitova',
            'tenant_name' => $brand['trade_name'] ?? 'Remitova',
            'tenant_domain' => $tenantDomain,
            'Country' => $brand['country_name'] ?? 'Kenya',
            'country' => $brand['country_name'] ?? 'Kenya',
            'City' => $brand['city'] ?? ($agent->user?->county ?: 'Nairobi'),
            'city' => $brand['city'] ?? ($agent->user?->county ?: 'Nairobi'),
            'Currency' => $brand['currency_code'] ?? 'KES',
            'coupon_code' => $agent->referral_code ?: $agent->agent_code,
            'Name' => $agent->user?->name ?: 'Verified Agent',
            'Service Provider' => 'Remitova Service Team',
            'service_name' => 'Digital Services',
            'New Feature' => 'Digital Services & Project Planning',
            'Stars' => '5.0 / 5.0',
        ];

        $monthCount = AgentVideo::query()
            ->where('agent_id', $agent->id)
            ->where('is_demo', false)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $totalClicks = (int) AgentVideo::query()->where('agent_id', $agent->id)->sum('clicks_count');
        $totalShares = (int) AgentVideo::query()->where('agent_id', $agent->id)->sum('shares_count');
        $totalConversions = (int) AgentVideo::query()->where('agent_id', $agent->id)->sum('conversions_count');

        return view('sales-agent.video-studio', compact(
            'agent', 'brand', 'vBrand', 'categories', 'templates', 'musicTracks', 'voices',
            'presets', 'myVideos', 'myScripts', 'vars', 'catSlug', 'q', 'ratio',
            'monthCount', 'totalClicks', 'totalShares', 'totalConversions', 'tenantDomain'
        ));
    }

    public function generateScript(Request $request): JsonResponse
    {
        $agent = $this->resolveAgent($request);
        $data = $request->validate([
            'template_id' => 'nullable|integer|exists:video_templates,id',
            'topic' => 'required|string|max:220',
            'language' => 'required|string|in:en,sw,fr,ar,lg,pt',
            'tone' => 'required|string|in:urgent,friendly,professional,playful,authoritative',
            'duration_sec' => 'required|integer|in:15,30,60',
        ]);

        $template = ! empty($data['template_id']) ? VideoTemplate::with('category')->find($data['template_id']) : null;
        $res = $this->scriptService->generate(
            $agent,
            $template,
            strip_tags($data['topic']),
            $data['language'],
            $data['tone'],
            (int) $data['duration_sec'],
            3
        );

        return response()->json(['ok' => true] + $res);
    }

    public function saveVideo(Request $request): JsonResponse
    {
        $agent = $this->resolveAgent($request);
        $data = $request->validate([
            'template_id' => 'nullable|integer|exists:video_templates,id',
            'title' => 'required|string|max:180',
            'headline_text' => 'required|string|max:180',
            'subheadline_text' => 'nullable|string|max:220',
            'banner_tag' => 'nullable|string|max:64',
            'aspect_ratio' => 'required|string|in:16:9,9:16,1:1,4:5',
            'duration_sec' => 'required|integer|min:5|max:180',
            'language_code' => 'nullable|string|max:12',
            'bg_removal_mode' => 'required|string|in:ai_auto,chroma_key,studio_frame,full_camera,voice_only',
            'video_ai_enhanced' => 'nullable|boolean',
            'voice_ai_enhanced' => 'nullable|boolean',
            'referral_badge_side' => 'required|string|in:left,right,bottom-left,bottom-right',
            'export_format' => 'required|string|in:mp4,webm,gif',
            'export_preset_slug' => 'nullable|string|max:48',
            'script_text' => 'nullable|string|max:4000',
            'video_blob' => 'nullable|file|max:65536',
        ]);

        $token = 'VID-'.strtoupper(Str::random(10));
        $videoPath = null;
        if ($request->hasFile('video_blob') && $request->file('video_blob')?->isValid()) {
            $ext = $data['export_format'] === 'mp4' ? 'mp4' : ($data['export_format'] === 'gif' ? 'gif' : 'webm');
            $dir = public_path('uploads/agent-videos/'.date('Y-m'));
            if (! is_dir($dir)) {
                File::makeDirectory($dir, 0755, true);
            }
            $fileName = strtolower($token).'.'.$ext;
            $request->file('video_blob')->move($dir, $fileName);
            $videoPath = '/uploads/agent-videos/'.date('Y-m').'/'.$fileName;
        }

        $video = AgentVideo::query()->create([
            'agent_id' => $agent->id,
            'template_id' => $data['template_id'] ?? null,
            'share_token' => $token,
            'title' => strip_tags(trim($data['title'])),
            'headline_text' => strip_tags(trim($data['headline_text'])),
            'subheadline_text' => isset($data['subheadline_text']) ? strip_tags(trim((string) $data['subheadline_text'])) : null,
            'banner_tag' => strip_tags(trim((string) (($data['banner_tag'] ?? '') ?: 'BREAKING NEWS'))),
            'aspect_ratio' => $data['aspect_ratio'],
            'duration_sec' => (int) $data['duration_sec'],
            'language_code' => $data['language_code'] ?? 'en',
            'bg_removal_mode' => $data['bg_removal_mode'],
            'video_ai_enhanced' => $request->boolean('video_ai_enhanced', true),
            'voice_ai_enhanced' => $request->boolean('voice_ai_enhanced', true),
            'referral_badge_side' => $data['referral_badge_side'],
            'referral_code_shown' => $agent->referral_code ?: $agent->agent_code,
            'export_format' => $data['export_format'],
            'export_preset_slug' => $data['export_preset_slug'] ?? null,
            'video_path' => $videoPath,
            'script_text' => isset($data['script_text']) ? strip_tags((string) $data['script_text']) : null,
            'status' => 'ready',
            'downloads_count' => 1,
        ]);

        if (! empty($data['template_id'])) {
            VideoTemplate::query()->where('id', $data['template_id'])->increment('downloads_count');
        }

        return response()->json([
            'ok' => true,
            'video' => $video,
            'video_url' => $videoPath,
            'download_url' => $videoPath ? route('sales-agent.video-studio.download', $video, false) : null,
            'share_url' => route('video.share.redirect', ['token' => $token]),
            'srt_url' => route('sales-agent.video-studio.srt', $video, false),
        ]);
    }

    /**
     * Streams a saved agent video with a genuine HTTP Content-Disposition attachment header
     * so mobile browsers (Android Chrome DownloadManager / iOS Safari / WebViews) download reliably.
     */
    public function downloadVideo(Request $request, AgentVideo $video): BinaryFileResponse
    {
        $agent = $this->resolveAgent($request);
        abort_unless((int) $video->agent_id === (int) $agent->id || $request->user()->isAdmin(), 403);

        $rel = ltrim((string) ($video->video_path ?? ''), '/');
        abort_if($rel === '' || ! str_starts_with($rel, 'uploads/agent-videos/'), 404);

        $baseDir = realpath(public_path('uploads/agent-videos'));
        $fullPath = realpath(public_path($rel));
        abort_if(! $baseDir || ! $fullPath || ! str_starts_with($fullPath, $baseDir.DIRECTORY_SEPARATOR) || ! is_file($fullPath), 404);

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'mp4' => 'video/mp4',
            'gif' => 'image/gif',
            default => 'video/webm',
        };
        $safeCode = preg_replace('/[^a-z0-9_-]+/', '', strtolower((string) ($agent->referral_code ?: $agent->agent_code ?: 'agent'))) ?: 'agent';
        $safeToken = preg_replace('/[^a-z0-9_-]+/', '', strtolower((string) $video->share_token)) ?: 'video';
        $downloadName = $safeCode.'-'.$safeToken.'.'.($ext !== '' ? $ext : 'webm');

        $video->increment('downloads_count');

        return response()->download($fullPath, $downloadName, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadSrt(Request $request, AgentVideo $video): Response
    {
        $agent = $this->resolveAgent($request);
        abort_unless((int) $video->agent_id === (int) $agent->id || $request->user()->isAdmin(), 403);
        $srt = $this->scriptService->buildSrt((string) ($video->script_text ?: $video->headline_text), max(10, (int) $video->duration_sec));

        return response($srt, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$video->share_token.'.srt"',
        ]);
    }

    public function recordShare(Request $request, AgentVideo $video): JsonResponse
    {
        $agent = $this->resolveAgent($request);
        abort_unless((int) $video->agent_id === (int) $agent->id || $request->user()->isAdmin(), 403);
        $platform = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $request->input('platform', 'whatsapp'))) ?: 'whatsapp';

        VideoShareEvent::query()->create([
            'agent_video_id' => $video->id,
            'agent_id' => $agent->id,
            'platform' => mb_substr($platform, 0, 32),
            'event_type' => 'share',
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'utm_campaign' => $video->share_token,
            'created_at' => now(),
        ]);
        $video->increment('shares_count');
        if ($video->template_id) {
            VideoTemplate::query()->where('id', $video->template_id)->increment('shares_count');
        }

        return response()->json([
            'ok' => true,
            'share_url' => route('video.share.redirect', ['token' => $video->share_token, 'src' => $platform]),
        ]);
    }

    /**
     * Public tracked UTM share link -> records click, sets referral cookie & redirects to homepage/register.
     */
    public function publicShareRedirect(Request $request, string $token): RedirectResponse
    {
        $video = AgentVideo::withoutGlobalScopes()->with('agent')->where('share_token', $token)->first();
        if (! $video) {
            return redirect()->route('home');
        }

        $platform = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $request->query('src', 'direct'))) ?: 'direct';
        VideoShareEvent::withoutGlobalScopes()->create([
            'tenant_id' => $video->tenant_id ?: 1,
            'agent_video_id' => $video->id,
            'agent_id' => $video->agent_id,
            'platform' => mb_substr($platform, 0, 32),
            'event_type' => 'click',
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'utm_campaign' => $token,
            'created_at' => now(),
        ]);
        $video->increment('clicks_count');

        $refCode = $video->referral_code_shown ?: ($video->agent?->referral_code ?? '');
        $target = route('home', array_filter([
            'ref' => $refCode,
            'utm_source' => $platform,
            'utm_medium' => 'agent_video',
            'utm_campaign' => $token,
        ]));

        return redirect()->to($target);
    }

    // ── Admin Video Studio Management (403 for Support Staff!) ───────────────

    public function adminIndex(Request $request): View
    {
        $tenants = Tenant::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $tid = (int) $request->query('tenant_id', function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1);
        $vBrand = TenantVideoBranding::forTenant($tid);
        $categories = VideoTemplateCategory::withCount('templates')->orderBy('sort_order')->get();
        $templates = VideoTemplate::with('category')->orderByDesc('downloads_count')->orderBy('id')->paginate(25);
        $stats = [
            'templates' => VideoTemplate::query()->count(),
            'categories' => $categories->count(),
            'music' => VideoMusicTrack::query()->count(),
            'voices' => AiVoiceProfile::query()->count(),
            'videos_created' => AgentVideo::withoutGlobalScopes()->count(),
            'total_shares' => (int) AgentVideo::withoutGlobalScopes()->sum('shares_count'),
            'total_clicks' => (int) AgentVideo::withoutGlobalScopes()->sum('clicks_count'),
        ];

        return view('admin.video-studio.index', compact('tenants', 'tid', 'vBrand', 'categories', 'templates', 'stats'));
    }

    public function adminSaveBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'primary_color' => 'required|string|max:16',
            'secondary_color' => 'required|string|max:16',
            'accent_color' => 'required|string|max:16',
            'flag_stripes' => 'required|string|max:160',
            'default_banner_badge' => 'required|string|max:64',
            'default_language' => 'required|string|max:12',
            'monthly_video_quota' => 'required|integer|min:1|max:1000',
            'max_duration_sec' => 'required|integer|min:15|max:300',
            'legal_disclaimer' => 'nullable|string|max:240',
            'script_system_prompt' => 'nullable|string|max:4000',
        ]);

        $stripes = array_values(array_filter(array_map('trim', explode(',', $data['flag_stripes']))));

        TenantVideoBranding::query()->updateOrCreate(
            ['tenant_id' => (int) $data['tenant_id']],
            [
                'studio_enabled' => $request->boolean('studio_enabled', true),
                'primary_color' => $data['primary_color'],
                'secondary_color' => $data['secondary_color'],
                'accent_color' => $data['accent_color'],
                'flag_stripe_colors_json' => $stripes ?: ['#000000', '#dc2626', '#ffffff', '#15803d'],
                'default_banner_badge' => strip_tags($data['default_banner_badge']),
                'default_language' => $data['default_language'],
                'monthly_video_quota' => (int) $data['monthly_video_quota'],
                'max_duration_sec' => (int) $data['max_duration_sec'],
                'watermark_enabled' => $request->boolean('watermark_enabled', true),
                'allow_ai_voiceover' => $request->boolean('allow_ai_voiceover', true),
                'allow_bg_removal' => $request->boolean('allow_bg_removal', true),
                'legal_disclaimer' => $data['legal_disclaimer'] ?? null,
                'script_system_prompt' => $data['script_system_prompt'] ?? null,
            ]
        );

        return redirect()->route('admin.video-studio.index', ['tenant_id' => $data['tenant_id']])
            ->with('success', 'Per-tenant AI Video Studio branding & quotas saved.');
    }

    public function adminToggleTemplate(VideoTemplate $template): RedirectResponse
    {
        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('success', "Template '{$template->title}' ".($template->is_active ? 'enabled' : 'disabled').'.');
    }

    public function adminStoreTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => 'required|integer|exists:video_template_categories,id',
            'title' => 'required|string|max:160',
            'headline_template' => 'required|string|max:180',
            'subheadline_template' => 'nullable|string|max:220',
            'banner_tag' => 'required|string|max:64',
            'style_preset' => 'required|string|in:breaking_news,luxury_gold,product_showcase,cloud_infrastructure,earnings_green,holiday_gala',
            'backdrop_image' => 'required|string|max:255',
            'default_duration_sec' => 'required|integer|in:15,30,60',
            'default_aspect_ratio' => 'required|string|in:16:9,9:16,1:1,4:5',
            'referral_badge_position' => 'required|string|in:left,right,bottom-left,bottom-right',
        ]);

        VideoTemplate::query()->create($data + [
            'slug' => Str::slug($data['title']).'-'.strtolower(Str::random(4)),
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => true,
        ]);

        return back()->with('success', "New video template '{$data['title']}' added to the gallery!");
    }
}
