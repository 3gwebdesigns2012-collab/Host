<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;

class CustomCodeSnippet extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'slug', 'name', 'provider_template', 'placement', 'page_scope',
        'code', 'history_json', 'sort_order', 'is_active', 'updated_by',
    ];

    protected $casts = [
        'history_json' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function matchesCurrentRequest(): bool
    {
        if ($this->page_scope === 'all' || trim((string) $this->page_scope) === '') {
            return true;
        }

        return match ($this->page_scope) {
            'home' => request()->is('/'),
            'services' => request()->is('services*'),
            'projects' => request()->is('projects*'),
            'hosting' => request()->is('hosting*'),
            'domains' => request()->is('domains*'),
            'packages' => request()->is('packages*'),
            'seo' => request()->is('seo*') || request()->is('smm*'),
            'blog' => request()->is('blog*'),
            'listings' => request()->is('services*'), // legacy scope alias now targets the IT service catalogue
            'import' => request()->is('projects*'), // legacy scope alias now targets project briefs
            'checkout' => request()->is('checkout*') || request()->is('billing*') || request()->is('orders*'),
            default => request()->is($this->page_scope),
        };
    }
}
