<?php
namespace App\Http\Controllers\Api;
use App\Events\CampaignCreated;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
/** Cycles de production (route /production-cycles). */
class CampaignController extends FarmResourceController
{
    protected string $model = Campaign::class;
    protected array $search = ['name'], $filters = ['production_type', 'status'];
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return ['name' => 'required|string|max:120', 'production_type' => 'required|in:chair,ponte', 'start_date' => 'required|date',
            'planned_end_date' => 'nullable|date|after_or_equal:start_date', 'status' => 'sometimes|in:planned,active,completed,cancelled'];
    }
    protected function create(array $d, Request $r, int $farm): Model { $c = Campaign::create($d); event(new CampaignCreated($c)); return $c; }
    protected function beforeDelete(Model $m): void { abort_if($m->flocks()->exists(), 409, 'Ce cycle contient des lots et ne peut pas être supprimé.'); }
}
