<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AboutController extends Controller
{
    public function index(): View
    {
        $page = CmsPage::forKey('about-us');
        $stats = [
            'services' => (int) DB::table('services')->where('is_published', true)->count(),
            'categories' => (int) DB::table('service_categories')->where('is_active', true)->count(),
            'regions' => (int) DB::table('tenants')->where('status', 'active')->count(),
            'clients' => (int) DB::table('users')->whereIn('role', ['user', 'client'])->count(),
        ];
        return view('about.index', compact('page', 'stats'));
    }

    public function story(): View
    {
        return view('about.story', ['page' => CmsPage::forKey('our-story')]);
    }

    public function team(): View
    {
        return view('about.team', ['page' => CmsPage::forKey('team')]);
    }

    public function mission(): View
    {
        return view('about.mission', ['page' => CmsPage::forKey('mission-vision')]);
    }
}
