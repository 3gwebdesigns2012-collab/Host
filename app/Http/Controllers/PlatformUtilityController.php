<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\FormDraft;
use App\Models\PushSubscription;
use App\Services\EmailTrackingService;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Public & session utility endpoints:
 * - Outbound email open-tracking 1x1 GIF pixel (excludes admin opens)
 * - Web Push notification subscription registration
 * - No-loss persistent Form Drafts (save / load / clear; 24-hour TTL > 2 hrs)
 * - Data Security, KDPA 2019 & GDPR Compliance Guarantee page
 */
class PlatformUtilityController extends Controller
{
    public function emailOpenPixel(string $token, Request $request, EmailTrackingService $tracker): Response
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $token) ?? '';
        if ($clean !== '') {
            $tracker->recordOpen($clean, $request);
        }

        return response(base64_decode(EmailTrackingService::TRANSPARENT_GIF_BASE64), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Sat, 01 Jan 2000 00:00:00 GMT',
        ]);
    }

    public function subscribePush(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => 'required|string|max:1500',
            'public_key' => 'nullable|string|max:255',
            'auth_token' => 'nullable|string|max:255',
            'browser' => 'nullable|string|max:80',
            'device_type' => 'nullable|string|max:40',
        ]);

        $hash = hash('sha256', $data['endpoint']);
        $sub = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => $hash],
            [
                'user_id' => $request->user()?->id,
                'endpoint' => $data['endpoint'],
                'public_key' => ($data['public_key'] ?? '') ?: null,
                'auth_token' => ($data['auth_token'] ?? '') ?: null,
                'browser' => ($data['browser'] ?? '') ?: substr((string) $request->userAgent(), 0, 75),
                'device_type' => ($data['device_type'] ?? '') ?: 'web',
                'is_active' => true,
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['ok' => true, 'id' => $sub->id]);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'form_key' => 'required|string|max:110',
            'page_url' => 'nullable|string|max:240',
            'payload' => 'required|array',
        ]);

        // Never store password or CSRF keys in drafts
        $safe = [];
        foreach ($data['payload'] as $k => $v) {
            if (preg_match('/password|_token|csrf|secret|cvv|card_number/i', (string) $k)) {
                continue;
            }
            $safe[$k] = $v;
        }

        $user = $request->user();
        if (! $user) {
            return response()->json(['ok' => true, 'storage' => 'local_only']);
        }

        $draft = FormDraft::query()->updateOrCreate(
            ['user_id' => $user->id, 'form_key' => $data['form_key']],
            [
                'page_url' => ($data['page_url'] ?? '') ?: null,
                'payload_json' => $safe,
                'expires_at' => now()->addDays(7),
            ]
        );

        return response()->json(['ok' => true, 'id' => $draft->id, 'saved_at' => now()->toIso8601String()]);
    }

    public function loadDraft(Request $request): JsonResponse
    {
        $key = trim((string) $request->query('form_key', ''));
        $user = $request->user();
        if (! $user || $key === '') {
            return response()->json(['found' => false, 'payload' => []]);
        }

        $draft = FormDraft::query()
            ->where('user_id', $user->id)
            ->where('form_key', $key)
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if (! $draft) {
            return response()->json(['found' => false, 'payload' => []]);
        }

        return response()->json([
            'found' => true,
            'payload' => $draft->payload_json ?? [],
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ]);
    }

    public function clearDraft(string $formKey, Request $request): JsonResponse
    {
        if ($request->user()) {
            FormDraft::query()
                ->where('user_id', $request->user()->id)
                ->where('form_key', $formKey)
                ->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function dataSecurityCompliance(): View
    {
        $site = BrandingConfig::site();

        return view('legal.data-security-compliance', compact('site'));
    }
}
