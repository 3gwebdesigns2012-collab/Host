<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoScriptTemplate extends Model
{
    protected $fillable = ['slug', 'category_slug', 'title', 'language_code', 'tone', 'duration_sec', 'body_template', 'hashtags'];
}
