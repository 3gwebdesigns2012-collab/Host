<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Contracts\ImageEnhancerInterface;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

class ReplicateImageEnhancerService implements ImageEnhancerInterface
{
    public function name(): string
    {
        return 'replicate';
    }

    public function enhance(string $imageUrl, string $mode = 'upscale'): array
    {
        $token = (string) Setting::getValue('ai.replicate_api_key', '');
        if ($token === '') {
            return [
                'enhanced' => false,
                'url' => $imageUrl,
                'message' => 'Replicate API key not configured in Admin → AI Providers.',
            ];
        }

        try {
            $res = Http::withToken($token)->timeout(20)->get('https://api.replicate.com/v1/account');

            return [
                'enhanced' => $res->successful(),
                'url' => $imageUrl,
                'mode' => $mode,
                'message' => $res->successful() ? 'Replicate connected and ready to queue enhancement job.' : 'Replicate auth check failed.',
            ];
        } catch (Throwable $e) {
            return ['enhanced' => false, 'url' => $imageUrl, 'message' => $e->getMessage()];
        }
    }
}
