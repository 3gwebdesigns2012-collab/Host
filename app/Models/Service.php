<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = ['category_id','name','slug','service_type','summary','description','starting_price','currency','features','region_codes','regional_prices','custom_fields','seo_title','seo_description','image_path','images','is_featured','sort_order','is_published'];
    protected function casts(): array { return ['features'=>'array','region_codes'=>'array','regional_prices'=>'array','custom_fields'=>'array','images'=>'array','is_featured'=>'boolean','is_published'=>'boolean','sort_order'=>'integer','starting_price'=>'decimal:2']; }
    public function category() { return $this->belongsTo(ServiceCategory::class, 'category_id'); }
}
