<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
class SalesOrder extends Model
{
    public const STATUSES = ['draft', 'confirmed', 'completed', 'cancelled'];
    protected $fillable = ['code', 'customer_id', 'order_date', 'status', 'total', 'notes', 'created_by'];
    protected function casts(): array { return ['total' => 'decimal:2', 'order_date' => 'date:Y-m-d']; }
    public function isDraft(): bool { return $this->status === 'draft'; }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function items(): HasMany { return $this->hasMany(SalesOrderItem::class); }
    public function invoice(): HasOne { return $this->hasOne(Invoice::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function recalculateTotal(): void
    {
        $this->total = $this->items->sum(fn ($i) => $i->quantity * (float) $i->unit_price);
        $this->save();
    }
}
