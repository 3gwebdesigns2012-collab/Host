<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\View\View;

class PartnerController extends Controller
{
    public function index(): View
    {
        $page = CmsPage::forKey('partners');
        // Show collaboration areas rather than implying endorsements or confirmed vendor affiliations.
        $partnerGroups = [
            'Cloud & Infrastructure' => ['Cloud hosting', 'Managed infrastructure', 'Domain and DNS services'],
            'Software & Integrations' => ['Custom software', 'Business system integrations', 'Open-source ecosystems'],
            'Security & Data Protection' => ['Security assessments', 'Identity and access management', 'Privacy and compliance support'],
            'Payments & Communications' => ['Payment gateway integrations', 'Email delivery', 'SMS and WhatsApp messaging'],
            'Digital Growth & Analytics' => ['Search optimization', 'Digital advertising', 'Product analytics'],
            'Regional Technology Specialists' => ['Software engineering', 'Cloud operations', 'Technical support'],
        ];

        return view('partners.index', compact('page', 'partnerGroups'));
    }
}
