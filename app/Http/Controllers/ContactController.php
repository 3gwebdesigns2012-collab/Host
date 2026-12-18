<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\CmsPage;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Services\CaptchaService;
use App\Support\BrandingConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(): View
    {
        return view('contact.index', ['page' => CmsPage::forKey('contact-us'), 'department' => 'general']);
    }

    public function sales(): View
    {
        return view('contact.sales', ['page' => CmsPage::forKey('contact-us'), 'department' => 'sales']);
    }

    public function support(): View
    {
        return view('contact.support', ['page' => CmsPage::forKey('contact-us'), 'department' => 'support']);
    }

    public function offices(): View
    {
        return view('contact.offices', [
            'page' => CmsPage::forKey('contact-us'),
            'offices' => BrandingConfig::offices(),
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $cap = app(CaptchaService::class)->verify($request, 'contact');
        if (! $cap['passed']) {
            return back()->withInput()->withErrors(['captcha' => $cap['message']]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:191',
            'phone' => 'nullable|string|max:32',
            'subject' => 'required|string|max:191',
            'message' => 'required|string|max:3000',
        ]);

        $contactMessage = ContactMessage::query()->create([
            'name' => strip_tags($data['name']),
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'subject' => strip_tags($data['subject']),
            'message' => strip_tags($data['message']),
            'status' => 'new',
        ]);

        app(\App\Services\NotificationTriggerService::class)->fire('contact_message_received', auth()->user(), [
            'subject' => strip_tags($data['subject']),
            'reference' => 'MSG-'.$contactMessage->id,
            'url' => url('/contact'),
            'action_label' => 'Contact Remitova',
        ], strtolower($data['email']), $data['phone'] ?? null);

        return back()->with('success', 'Thank you! Your message has been received and our team will respond shortly.');
    }
}
