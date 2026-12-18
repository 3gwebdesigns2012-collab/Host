<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoExportPreset extends Model
{
    protected $fillable = [
        'slug', 'platform', 'label', 'aspect_ratio', 'width', 'height',
        'fps', 'max_size_mb', 'video_bitrate_bps', 'recommended_format',
        'safe_zone_note', 'sort_order',
    ];
}
