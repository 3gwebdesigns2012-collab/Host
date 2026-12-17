<?php
namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class VideoShareEvent extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'agent_video_id', 'agent_id', 'platform',
        'event_type', 'revenue_amount', 'ip_hash', 'utm_campaign', 'created_at',
    ];

    protected $casts = [
        'revenue_amount' => 'decimal:2',
        'created_at' => 'datetime',
    ];
}
