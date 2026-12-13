<?php
namespace App\Http\Controllers\Api;
use App\Models\Input;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
/** Registre des mouvements : on ajoute, on ne modifie jamais (corriger = nouvel ajustement). */
class StockMovementController extends FarmResourceController
{
    protected string $model = StockMovement::class;
    protected ?string $via = 'input';
    protected array $with = ['input:id,name,unit', 'user:id,name'], $filters = ['input_id', 'flock_id', 'movement_type'];
    protected string $storeRole = 'agent';
    public function __construct(private StockService $stock) {}
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        $type = $r->input('movement_type');
        return ['input_id' => ['required', $this->ownedId('inputs', $farm)], 'flock_id' => ['nullable', $this->ownedId('flocks', $farm)],
            'movement_type' => 'required|in:initial,entry,exit,consumption,adjustment',
            'quantity' => $type === 'adjustment' ? 'required|numeric|not_in:0' : 'required|numeric|min:0.001',
            'reference' => 'nullable|string|max:120', 'notes' => 'nullable|string'];
    }
    protected function create(array $d, Request $r, int $farm): Model
    {
        // Un agent ne déclare que des consommations ; achats, ventes et ajustements sont réservés aux responsables.
        if ($d['movement_type'] !== 'consumption') $this->need($r, 'manager');
        return $this->stock->move(Input::findOrFail($d['input_id']), $d['movement_type'], (float) $d['quantity'], $r->user(), $d['flock_id'] ?? null, $d['reference'] ?? null, $d['notes'] ?? null);
    }
}
