<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer-premises router (MikroTik by default) registered by a reseller. API credentials stay encrypted at rest. */
class IspRouter extends Model
{
    protected $table = 'isp_routers';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'api_port' => 'integer', 'telemetry' => 'array', 'portal_redirect' => 'array', 'heartbeat_at' => 'datetime'];
    }
}
