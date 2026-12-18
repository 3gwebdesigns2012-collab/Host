<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One paid access window for a client; `session_token_hash` is the only copy of the bearer token kept server-side. */
class ClientSession extends Model
{
    protected $table = 'client_sessions';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_until' => 'datetime', 'last_accounting_at' => 'datetime', 'bytes_in' => 'integer', 'bytes_out' => 'integer'];
    }
}
