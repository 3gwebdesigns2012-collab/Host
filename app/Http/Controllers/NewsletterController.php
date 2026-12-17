<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function __construct(private NewsletterService $newsletter)
    {
    }

    public function subscribe(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:180',
            'name' => 'nullable|string|max:120',
        ]);

        $subscriber = $this->newsletter->subscribe(
            $validated['email'],
            HtmlSanitizer::plain($validated['name'] ?? '') ?: null
        );

        $message = 'Thank you for subscribing. You will receive Remitova updates on digital services, technology insights and product news.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'provider' => $subscriber->provider,
            ], 201);
        }

        return back()->with('newsletter_success', $message);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => 'required|email']);
        NewsletterSubscriber::where('email', strtolower(trim($validated['email'])))
            ->update(['status' => 'unsubscribed']);

        return response()->json(['status' => 'success', 'message' => 'Unsubscribed successfully.']);
    }
}
