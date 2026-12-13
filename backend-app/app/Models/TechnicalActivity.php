<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TechnicalActivity extends Model
{
    protected $fillable = ['exploitation_id','flock_id','user_id','activity_type','performed_at','description','cost'];
    protected $casts = ['performed_at' => 'datetime', 'cost' => 'float'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
