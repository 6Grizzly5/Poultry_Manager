<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Campaign extends Model
{
    protected $fillable = ['exploitation_id','name','production_type','start_date','planned_end_date','status'];
    protected $casts = ['start_date' => 'date:Y-m-d', 'planned_end_date' => 'date:Y-m-d'];
    public function flocks(): HasMany { return $this->hasMany(Flock::class); }
}
