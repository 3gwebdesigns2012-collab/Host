<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemitovaOrder extends Model
{
    protected $table = 'remitova_orders';

    protected $fillable = [
        'number', 'user_id', 'tenant_id', 'service_id', 'package_id', 'status', 'subtotal', 'tax_total',
        'total', 'currency', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function package(): BelongsTo { return $this->belongsTo(ServicePackage::class, 'package_id'); }
    public function instances(): HasMany { return $this->hasMany(RemitovaServiceInstance::class, 'order_id'); }
}
