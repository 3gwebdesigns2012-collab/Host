<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Support\QrSvgGenerator;
use Illuminate\Http\Response;

/** Generates branded QR destinations for Remitova services and customer workspaces. */
class ConversionController extends Controller
{
    private function servicePath(string $slug, string $encodedSlug): string
    {
        $service = Service::query()->with('category')->where('is_published', true)->where('slug', $slug)->first();

        return $service?->category?->slug
            ? '/services/'.rawurlencode($service->category->slug).'/'.$encodedSlug
            : '/services';
    }

    public function qrCode(string $type, string $key): Response
    {
        $encodedKey = rawurlencode($key);
        $path = match ($type) {
            'service' => $this->servicePath($key, $encodedKey),
            'project' => '/projects',
            'order' => '/portal/orders',
            'domain' => '/domains',
            'support' => '/portal/support',
            'professional' => '/pro/'.$encodedKey,
            default => '/',
        };

        $svg = QrSvgGenerator::renderSvg(url($path), 160);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
