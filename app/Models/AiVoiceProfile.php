<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiVoiceProfile extends Model
{
    protected $fillable = [
        'slug', 'name', 'gender', 'language_code', 'accent_label', 'browser_lang_hint',
        'provider_voice_id', 'default_emotion', 'default_rate', 'default_pitch', 'is_active',
    ];

    protected $casts = [
        'default_rate' => 'decimal:2',
        'default_pitch' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
