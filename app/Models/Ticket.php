<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $table = 'remitova_tickets';
    protected $fillable = ['number','user_id','tenant_id','email','department','subject','priority','status','messages','last_reply_at'];
    protected function casts(): array { return ['messages'=>'array','last_reply_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
}
