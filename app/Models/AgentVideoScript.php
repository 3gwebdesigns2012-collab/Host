<?php
namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AgentVideoScript extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'agent_id', 'template_id', 'language_code', 'tone', 'duration_sec',
        'script_text', 'caption_text', 'hashtags', 'word_count', 'is_favorite', 'used_ai_provider',
    ];

    protected $casts = [
        'is_favorite' => 'boolean',
        'used_ai_provider' => 'boolean',
    ];
}
