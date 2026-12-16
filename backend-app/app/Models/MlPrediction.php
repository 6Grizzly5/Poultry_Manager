<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MlPrediction extends Model
{
    protected $fillable = ['exploitation_id', 'flock_id', 'risk_probability', 'risk_level', 'model_version', 'model_name', 'data_source', 'horizon_days', 'prediction_date', 'observed_result', 'features'];
    protected $casts = ['risk_probability' => 'float', 'prediction_date' => 'date:Y-m-d', 'observed_result' => 'boolean', 'features' => 'array'];
    public function flock(): BelongsTo { return $this->belongsTo(Flock::class); }
}
