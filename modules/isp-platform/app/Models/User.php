<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $fillable = ['name','email','phone','role','password'];
    protected $hidden = ['password','remember_token','two_factor_secret','two_factor_recovery_codes'];
    protected function casts(): array { return ['email_verified_at'=>'datetime','verified_at'=>'datetime','password'=>'hashed','two_factor_enabled'=>'boolean']; }
}
