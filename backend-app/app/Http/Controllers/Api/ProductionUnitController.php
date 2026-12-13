<?php
namespace App\Http\Controllers\Api;
use App\Models\ProductionUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ProductionUnitController extends FarmResourceController
{
    protected string $model = ProductionUnit::class;
    protected array $search = ['code', 'name'], $filters = ['unit_type', 'status'];
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return [
            'code' => ['required', 'string', 'max:40', Rule::unique('production_units')->where('exploitation_id', $farm)->ignore($m?->id)],
            'name' => 'required|string|max:120', 'unit_type' => 'required|in:chair,ponte,stockage,mixte',
            'capacity' => 'required|integer|min:1', 'status' => 'sometimes|string|max:20',
        ];
    }
    protected function beforeDelete(Model $m): void { abort_if($m->flocks()->exists(), 409, 'Cette unité contient des lots et ne peut pas être supprimée.'); }
}
