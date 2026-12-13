<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StockMovement extends Model
{
    protected $fillable = ['input_id','flock_id','user_id','movement_type','quantity','reference','notes'];
    protected $casts = ['quantity' => 'float'];
    public function input(): BelongsTo { return $this->belongsTo(Input::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
