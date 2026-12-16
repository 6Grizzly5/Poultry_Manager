<?php
namespace App\Http\Controllers\Api;
use App\Models\WeightRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
class WeightController extends FarmResourceController
{
    protected string $model = WeightRecord::class;
    protected ?string $via = 'flock';
    protected array $with = ['flock:id,code,name'], $filters = ['flock_id'];
    protected string $storeRole = 'agent';
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        $flock = $m ? [] : ['flock_id' => ['required', $this->ownedId('flocks', $farm)]];
        return $flock + ['recorded_at' => 'required|date|before_or_equal:today',
            'sample_count' => 'required|integer|min:1', 'total_weight_kg' => 'required|numeric|min:0.001', 'notes' => 'nullable|string'];
    }
    protected function prepare(array $d, Request $r, int $farm): array { return $d + ['average_weight_kg' => round($d['total_weight_kg'] / $d['sample_count'], 3)]; }
    protected function applyUpdate(Model $m, array $d): void
    {
        $total = $d['total_weight_kg'] ?? $m->total_weight_kg; $n = $d['sample_count'] ?? $m->sample_count;
        $m->update($d + ['average_weight_kg' => round($total / $n, 3)]);
    }
}
