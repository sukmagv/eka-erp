<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Invoice extends Model
{
    protected $fillable = ['code', 'sales_order_id', 'total', 'due_date'];
    protected $appends = ['amount_paid', 'payment_status'];
    protected function casts(): array { return ['total' => 'decimal:2', 'due_date' => 'date']; }
    public function salesOrder(): BelongsTo { return $this->belongsTo(SalesOrder::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function getAmountPaidAttribute(): float
    {
        return (float) ($this->relationLoaded('payments') ? $this->payments->sum('amount') : $this->payments()->sum('amount'));
    }
    /** unpaid | partial | paid — derived from payments, never stored. */
    public function getPaymentStatusAttribute(): string
    {
        if ($this->amount_paid <= 0) return 'unpaid';
        return $this->amount_paid >= (float) $this->total ? 'paid' : 'partial';
    }
}
