<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAutopostLog extends Model
{
    use BelongsToTenant;

    protected $table = 'social_autopost_logs';

    protected $fillable = [
        'tenant_id',
        'account_id',
        'blog_post_id',
        'platform',
        'connection_mode',
        'status',
        'caption_preview',
        'target_url',
        'image_url',
        'external_post_id',
        'external_post_url',
        'http_status',
        'response_excerpt',
        'error_message',
        'attempts',
        'scheduled_at',
        'sent_at',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'account_id' => 'integer',
        'blog_post_id' => 'integer',
        'http_status' => 'integer',
        'attempts' => 'integer',
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAutopostAccount::class, 'account_id');
    }

    public function blogPost(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }
}
