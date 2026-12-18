<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class ContactController extends Controller
{
    /** Public contact form on /contact. Stored for the platform team; rate limited per IP. */
    public function store(Request $request)
    {
        $key = 'contact:' . hash('sha256', $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many messages sent from this connection. Please try again later.'], 429, ['Retry-After' => (string)RateLimiter::availableIn($key)]);
        }
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|min:7|max:32',
            'email' => 'required|email|max:190',
            'topic' => 'required|string|max:80',
            'area' => 'nullable|string|max:80',
            'message' => 'required|string|min:10|max:4000',
        ]);
        if (is_numeric(str_replace([' ', '-'], '', $d['message'])) && strlen($d['message']) > 40) {
            return response()->json(['message' => 'Your message looks like spam. Please describe what you need.'], 422);
        }
        RateLimiter::hit($key, 3600);
        DB::table('contact_messages')->insert($d + ['status' => 'new', 'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['message' => 'Thanks ' . $d['name'] . ' — we received your message and will reply within one business day.'], 201);
    }
}
