<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['sku', 'name', 'category_id', 'cost_price', 'selling_price', 'reorder_level'];

    protected $appends = ['current_stock', 'is_low_stock'];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'reorder_level' => 'integer',
        ];
    }

    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function stockMovements(): HasMany { return $this->hasMany(StockMovement::class); }
    public function purchaseOrderItems(): HasMany { return $this->hasMany(PurchaseOrderItem::class); }
    public function salesOrderItems(): HasMany { return $this->hasMany(SalesOrderItem::class); }

    /**
     * Current stock is derived, never stored: SUM of signed movement quantities.
     * Uses the eager-loaded aggregate when scopeWithCurrentStock() was applied.
     */
    public function getCurrentStockAttribute(): int
    {
        if (array_key_exists('current_stock', $this->attributes) && $this->attributes['current_stock'] !== null) {
            return (int) $this->attributes['current_stock'];
        }
        return (int) $this->stockMovements()->sum('quantity');
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->current_stock <= $this->reorder_level;
    }

    /** Eager-load derived stock as `current_stock` in one query (no N+1). */
    public function scopeWithCurrentStock(Builder $query): Builder
    {
        return $query->withSum('stockMovements as current_stock', 'quantity');
    }

    /** Products at or below their reorder level, based on derived stock. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereRaw(
            '(select coalesce(sum(quantity), 0) from stock_movements where stock_movements.product_id = products.id) <= products.reorder_level'
        );
    }
}
