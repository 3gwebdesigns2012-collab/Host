<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationConfig extends Model
{
    protected $table = 'remitova_integrations';
    protected $fillable=['tenant_id','provider','secrets','settings','is_enabled'];
    protected $hidden=['secrets'];
    protected function casts(): array { return ['secrets'=>'encrypted','settings'=>'array','is_enabled'=>'boolean']; }
}
