<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class WeightRecord extends Model
{
    protected $fillable = ['flock_id','recorded_at','sample_count','total_weight_kg','average_weight_kg','notes'];
    protected $casts = ['recorded_at' => 'date:Y-m-d', 'total_weight_kg' => 'float', 'average_weight_kg' => 'float'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
}
