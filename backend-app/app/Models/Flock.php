<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Flock extends Model
{
    protected $fillable = ['exploitation_id','production_unit_id','campaign_id','code','name','production_type','initial_count','current_count','entry_date','status'];
    protected $casts = ['entry_date' => 'date:Y-m-d', 'initial_count' => 'integer', 'current_count' => 'integer'];
    public function exploitation(): BelongsTo { return $this->belongsTo(Exploitation::class); }
    public function productionUnit(): BelongsTo { return $this->belongsTo(ProductionUnit::class); }
    public function campaign(): BelongsTo { return $this->belongsTo(Campaign::class); }
    public function weightRecords(): HasMany { return $this->hasMany(WeightRecord::class); }
    public function mortalityRecords(): HasMany { return $this->hasMany(MortalityRecord::class); }
    public function productionRecords(): HasMany { return $this->hasMany(ProductionRecord::class); }
}
