<?php
namespace App\Http\Controllers\Api;
use App\Models\FlockDailyMetric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
/** Consommations quotidiennes d'un lot (aliment en kg, eau en litres, pour tout le lot). Un seul relevé par lot et par jour. */
class DailyMetricController extends FarmResourceController
{
    protected string $model = FlockDailyMetric::class;
    protected ?string $via = 'flock';
    protected array $with = ['flock:id,code,name'], $filters = ['flock_id'];
    protected string $storeRole = 'agent';
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        $flockId = $m?->flock_id ?? $r->input('flock_id');
        $flock = $m ? [] : ['flock_id' => ['required', $this->ownedId('flocks', $farm)]];
        return $flock + [
            'recorded_at' => ['required', 'date', 'before_or_equal:today', Rule::unique('flock_daily_metrics')->where('flock_id', $flockId)->ignore($m?->id)],
            'feed_consumption_kg' => 'nullable|numeric|min:0|max:100000', 'water_consumption_l' => 'nullable|numeric|min:0|max:1000000',
        ];
    }
}
