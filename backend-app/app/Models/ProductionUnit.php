<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class ProductionUnit extends Model
{
    protected $fillable=['exploitation_id','code','name','unit_type','capacity','status'];
    public function exploitation(): BelongsTo { return $this->belongsTo(Exploitation::class); }
    public function flocks(): HasMany { return $this->hasMany(Flock::class); }
}
