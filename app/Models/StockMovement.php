<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StockMovement extends Model
{
    public const TYPES = ['in', 'out', 'adjustment'];
    protected $fillable = ['product_id', 'type', 'quantity', 'reference_type', 'reference_id', 'note', 'created_by'];
    protected function casts(): array { return ['quantity' => 'integer']; }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
