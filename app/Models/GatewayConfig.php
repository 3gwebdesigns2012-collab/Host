<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayConfig extends Model
{
    protected $table = 'remitova_gateway_settings';
    protected $fillable=['tenant_id','driver','label','credentials','settings','currencies','sandbox','is_enabled','sort_order'];
    protected $hidden=['credentials'];
    protected function casts(): array { return ['credentials'=>'encrypted','settings'=>'array','currencies'=>'array','sandbox'=>'boolean','is_enabled'=>'boolean']; }
}
