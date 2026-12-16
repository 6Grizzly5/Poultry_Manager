<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MortalityRecord extends Model
{
    protected $fillable = ['flock_id','recorded_at','quantity','cause','notes'];
    protected $casts = ['recorded_at' => 'date:Y-m-d'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
}
