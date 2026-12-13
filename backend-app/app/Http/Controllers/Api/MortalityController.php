<?php
namespace App\Http\Controllers\Api;
use App\Models\MortalityRecord;
use App\Services\ProductionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
class MortalityController extends FarmResourceController
{
    protected string $model = MortalityRecord::class;
    protected ?string $via = 'flock';
    protected array $filters = ['flock_id'];
    protected string $storeRole = 'agent';
    public function __construct(private ProductionService $production) {}
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return ['flock_id' => ['required', $this->ownedId('flocks', $farm)], 'recorded_at' => 'required|date|before_or_equal:today',
            'quantity' => 'required|integer|min:1', 'cause' => 'nullable|string|max:120', 'notes' => 'nullable|string'];
    }
    protected function create(array $d, Request $r, int $farm): Model { return $this->production->recordMortality($d); }
    protected function destroyModel(Model $m): void { $this->production->cancelMortality($m); } // restitue l'effectif
}
