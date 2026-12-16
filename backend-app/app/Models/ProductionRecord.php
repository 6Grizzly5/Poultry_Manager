<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ProductionRecord extends Model
{
    protected $fillable = ['flock_id','recorded_at','product_type','quantity','unit','rejected_quantity','notes'];
    protected $casts = ['recorded_at' => 'date:Y-m-d', 'quantity' => 'float'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
}
