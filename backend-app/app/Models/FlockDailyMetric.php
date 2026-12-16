<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class FlockDailyMetric extends Model
{
    protected $fillable = ['flock_id', 'recorded_at', 'feed_consumption_kg', 'water_consumption_l'];
    protected $casts = ['recorded_at' => 'date:Y-m-d', 'feed_consumption_kg' => 'float', 'water_consumption_l' => 'float'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
}
