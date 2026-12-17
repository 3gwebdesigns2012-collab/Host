<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\View\View;

class PressController extends Controller
{
    public function index(): View
    {
        $page = CmsPage::forKey('press');
        // Publish verified announcements here rather than displaying fabricated historical claims.
        $releases = [];

        return view('press.index', compact('page', 'releases'));
    }
}
