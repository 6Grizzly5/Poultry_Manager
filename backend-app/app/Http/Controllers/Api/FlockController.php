<?php
namespace App\Http\Controllers\Api;
use App\Models\Flock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class FlockController extends FarmResourceController
{
    protected string $model = Flock::class;
    protected array $with = ['productionUnit:id,code,name', 'campaign:id,name'], $search = ['code', 'name'], $filters = ['production_type', 'status', 'production_unit_id', 'campaign_id'];
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        if ($m) { // un lot existant : seuls le nom et le statut changent (l'effectif passe par la mortalité)
            return ['name' => 'string|max:120', 'status' => 'in:active,completed,suspended'];
        }
        return [
            'production_unit_id' => ['required', $this->ownedId('production_units', $farm)],
            'campaign_id' => ['required', $this->ownedId('campaigns', $farm)],
            'code' => ['required', 'string', 'max:40', Rule::unique('flocks')->where('exploitation_id', $farm)],
            'name' => 'required|string|max:120', 'production_type' => 'required|in:chair,ponte',
            'initial_count' => 'required|integer|min:1', 'entry_date' => 'required|date',
        ];
    }
    protected function prepare(array $d, Request $r, int $farm): array { return $d + ['exploitation_id' => $farm, 'current_count' => $d['initial_count'] ?? 0, 'status' => 'active']; }
    protected function beforeDelete(Model $m): void
    {
        abort_if($m->weightRecords()->exists() || $m->mortalityRecords()->exists() || $m->productionRecords()->exists(), 409, 'Ce lot possède un historique et ne peut pas être supprimé.');
    }
}
