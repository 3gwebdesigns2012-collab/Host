<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePackage extends Model
{
    protected $table = 'service_packages';

    protected $fillable = [
        'category_id', 'name', 'slug', 'package_type', 'hosting_server_id', 'provisioning_plan', 'description', 'price', 'currency',
        'billing_cycle', 'features', 'limits', 'regional_prices', 'image_path', 'is_featured',
        'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array', 'limits' => 'array', 'regional_prices' => 'array',
            'is_featured' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer', 'hosting_server_id' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    public function category()
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }
}
