<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $table = 'remitova_invoices';
    protected $fillable = ['number','user_id','tenant_id','order_id','status','issued_at','due_at','subtotal','tax_total','total','amount_paid','currency','lines','immutable_hash'];
    protected function casts(): array { return ['issued_at'=>'date','due_at'=>'date','lines'=>'array','subtotal'=>'decimal:2','tax_total'=>'decimal:2','total'=>'decimal:2','amount_paid'=>'decimal:2']; }
    public function user() { return $this->belongsTo(User::class); }
    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice) {
            if ($invoice->getOriginal('status') !== 'draft' && $invoice->isDirty(['number','user_id','tenant_id','order_id','subtotal','tax_total','total','currency','lines','immutable_hash'])) {
                throw new \LogicException('Published invoices are immutable. Issue a credit/debit note to make an adjustment.');
            }
        });
    }
}
