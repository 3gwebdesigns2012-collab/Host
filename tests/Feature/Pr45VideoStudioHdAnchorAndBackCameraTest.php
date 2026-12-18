<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AgentVideo;
use App\Models\SalesAgentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr45VideoStudioHdAnchorAndBackCameraTest extends TestCase
{
    use RefreshDatabase;

    private function makeVerifiedAgent(string $suffix): array
    {
        $user = User::query()->create([
            'name' => 'Anchor '.$suffix,
            'email' => 'anchor-'.strtolower($suffix).'-'.Str::random(5).'@example.test',
            'phone' => '+25471266'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'county' => 'Nairobi',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $profile = SalesAgentProfile::query()->create([
            'user_id' => $user->id,
            'agent_code' => 'SA-'.strtoupper($suffix),
            'referral_code' => 'KAD'.strtoupper($suffix),
            'mpesa_number' => '0712345100',
            'status' => 'active',
            'kyc_status' => 'approved',
            'verification_gate_status' => 'verified',
            'verification_fee_paid' => true,
        ]);

        return [$user, $profile];
    }

    public function test_video_studio_renders_hd_anchor_framing_back_camera_controls_and_smooth_ai_cutout(): void
    {
        [$user, $agent] = $this->makeVerifiedAgent('TV01');

        $resp = $this->actingAs($user)->get(route('sales-agent.video-studio'));
        $resp->assertOk();

        $permPolicy = (string) $resp->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $permPolicy);
        $this->assertStringContainsString('microphone=(self)', $permPolicy);

        $html = $resp->getContent();

        // Must show agent promo/referral code and preserve existing anchors
        $this->assertStringContainsString($agent->referral_code, $html);
        $this->assertStringContainsString('Auto Remove Real BG', $html);
        $this->assertDoesNotMatchRegularExpression('/<video[^>]*id="vs-cam-video"[^>]*class="[^"]*\bhidden\b/i', $html);
        $this->assertStringContainsString('webkit-playsinline', $html);

        // Explicit Front & Back HD camera activation + multi-lens picker + Android Camera2 HAL release wait
        $this->assertStringContainsString('id="vs-btn-front"', $html);
        $this->assertStringContainsString('id="vs-btn-back"', $html);
        $this->assertStringContainsString('id="vs-btn-flip"', $html);
        $this->assertStringContainsString('id="vs-cam-select"', $html);
        $this->assertStringContainsString('id="vs-backcam-tip"', $html);
        $this->assertStringContainsString('facingMode: { exact: requestedFacing }', $html);
        $this->assertStringContainsString('enumerateDevices', $html);
        $this->assertStringContainsString('await sleep(220)', $html);
        $this->assertStringContainsString("focusMode = 'continuous'", $html);

        // TV News-Anchor half-screen+ framing & one-tap layout presets
        $this->assertStringContainsString('id="vs-framing-bar"', $html);
        $this->assertStringContainsString('data-frame="tv_anchor"', $html);
        $this->assertStringContainsString('data-frame="close_anchor"', $html);
        $this->assertStringContainsString('data-frame="full_camera"', $html);
        $this->assertStringContainsString('function computeAnchorBox', $html);

        // Full-HD presenter pipeline decoupled from fast AI mask + cached backdrop + dual-CDN MediaPipe
        $this->assertStringNotContainsString('id="vs-seg-canvas" width="640" height="360"', $html);
        $this->assertStringContainsString('id="vs-ai-canvas"', $html);
        $this->assertStringContainsString('id="vs-mask-feather"', $html);
        $this->assertStringContainsString('id="vs-bg-cache"', $html);
        $this->assertStringContainsString('cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation@0.1', $html);
        $this->assertStringContainsString('unpkg.com/@mediapipe/selfie_segmentation@0.1', $html);
        $this->assertStringContainsString('function processNeuralMask', $html);
        $this->assertStringContainsString('function rebuildAlphaLut', $html);
        $this->assertStringContainsString('destination-in', $html);
        $this->assertStringContainsString('checkNonBlackFrame', $html);

        // High-bitrate HD MP4/WebM recording + instant playback preview + native share
        $this->assertStringContainsString('id="vs-in-quality"', $html);
        $this->assertStringContainsString('id="vs-preview-player"', $html);
        $this->assertStringContainsString('id="vs-btn-native-share"', $html);
        $this->assertStringContainsString('function pickBestRecorderMime', $html);
        $this->assertStringContainsString('5500000', $html);
        $this->assertStringContainsString('8500000', $html);
        $this->assertStringContainsString('BLOB_TTL_MS = 180000', $html);

        // Same-origin relative URLs (no mixed-content absolute URLs in JS fetch constants)
        $this->assertMatchesRegularExpression('#var SCRIPT_URL = "\\\\?/portal\\\\?/sales-agent\\\\?/video-studio\\\\?/script";#', $html);
        $this->assertMatchesRegularExpression('#var SAVE_URL = "\\\\?/portal\\\\?/sales-agent\\\\?/video-studio\\\\?/save";#', $html);
        $this->assertDoesNotMatchRegularExpression('#var (SCRIPT_URL|SAVE_URL) = "https?:#i', $html);
    }

    public function test_save_and_direct_attachment_download_supports_full_camera_mp4_and_enforces_ownership(): void
    {
        [$agentUser, $agent] = $this->makeVerifiedAgent('MP4A');
        [$otherAgentUser] = $this->makeVerifiedAgent('MP4B');
        $buyer = User::query()->create([
            'name' => 'Buyer User',
            'email' => 'buyer-vid-'.Str::random(5).'@example.test',
            'phone' => '+254711887766',
            'county' => 'Nairobi',
            'role' => 'user',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Minimal ISO BMFF / MP4 ftyp header bytes
        $mp4Bytes = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 128);
        $upload = UploadedFile::fake()->createWithContent('agent-video.mp4', $mp4Bytes);

        $savedPath = null;
        try {
            $saveResp = $this->actingAs($agentUser)->post(
                route('sales-agent.video-studio.save'),
                [
                    'title' => 'Back Camera Showroom Tour',
                    'headline_text' => 'Toyota Land Cruiser Prado Ready Today',
                    'subheadline_text' => 'Verified Cars • Safe Escrow',
                    'banner_tag' => 'LIVE SHOWROOM',
                    'aspect_ratio' => '9:16',
                    'duration_sec' => 24,
                    'language_code' => 'en',
                    'bg_removal_mode' => 'full_camera',
                    'video_ai_enhanced' => '1',
                    'voice_ai_enhanced' => '1',
                    'referral_badge_side' => 'left',
                    'export_format' => 'mp4',
                    'script_text' => 'Check out this verified Prado!',
                    'video_blob' => $upload,
                ],
                ['Accept' => 'application/json']
            );

            $saveResp->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('video.bg_removal_mode', 'full_camera')
                ->assertJsonPath('video.export_format', 'mp4');

            $video = AgentVideo::query()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
            $this->assertNotNull($video->video_path);
            $savedPath = public_path(ltrim((string) $video->video_path, '/'));
            $this->assertFileExists($savedPath);

            // Download URL & SRT URL returned as relative same-origin paths
            $dlUrl = (string) $saveResp->json('download_url');
            $srtUrl = (string) $saveResp->json('srt_url');
            $this->assertStringStartsWith('/portal/sales-agent/video-studio/', $dlUrl);
            $this->assertStringStartsWith('/portal/sales-agent/video-studio/', $srtUrl);

            // Ownership & role enforcement (log out from previous actingAs() before guest check)
            Auth::logout();
            $this->flushSession();
            $this->get($dlUrl)->assertRedirect();
            $this->actingAs($buyer)->get($dlUrl)->assertStatus(403);
            $this->actingAs($otherAgentUser)->get($dlUrl)->assertStatus(403);

            // Owner downloads genuine MP4 attachment & increments counter
            $before = (int) $video->downloads_count;
            $dlResp = $this->actingAs($agentUser)->get($dlUrl);
            $dlResp->assertOk()
                ->assertHeader('Content-Type', 'video/mp4')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('attachment;', (string) $dlResp->headers->get('Content-Disposition'));
            $this->assertStringContainsString('.mp4', (string) $dlResp->headers->get('Content-Disposition'));
            $this->assertSame($before + 1, (int) $video->fresh()->downloads_count);
        } finally {
            if ($savedPath && is_file($savedPath)) {
                @unlink($savedPath);
            }
        }
    }
}
