<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoMusicTrack extends Model
{
    protected $fillable = ['slug', 'title', 'category_slug', 'mood', 'bpm', 'duration_sec', 'synth_preset', 'license_note', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
