<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemitovaServiceInstance extends Model
{
    protected $table = 'remitova_service_instances';

    protected $fillable = [
        'tenant_id', 'user_id', 'order_id', 'service_id', 'package_id', 'server_id', 'name', 'domain',
        'username', 'status', 'billing_cycle', 'amount', 'currency', 'next_due_at', 'last_provisioned_at',
        'configuration', 'admin_note', 'credential_ciphertext', 'credentials_viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'amount' => 'decimal:2',
            'next_due_at' => 'datetime',
            'last_provisioned_at' => 'datetime',
            'credentials_viewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function order(): BelongsTo { return $this->belongsTo(RemitovaOrder::class, 'order_id'); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function package(): BelongsTo { return $this->belongsTo(ServicePackage::class, 'package_id'); }
}
