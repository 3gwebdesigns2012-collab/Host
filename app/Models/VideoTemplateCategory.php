<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoTemplateCategory extends Model
{
    protected $fillable = ['slug', 'name', 'icon', 'description', 'badge_color', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function templates(): HasMany
    {
        return $this->hasMany(VideoTemplate::class, 'category_id');
    }
}
