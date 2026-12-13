<?php
namespace App\Http\Controllers\Api;
use App\Models\ProductionRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
/** Productions (route /productions) : œufs, volailles vivantes, viande. */
class ProductionController extends FarmResourceController
{
    protected string $model = ProductionRecord::class;
    protected ?string $via = 'flock';
    protected array $with = ['flock:id,code,name'], $filters = ['flock_id', 'product_type'];
    protected string $storeRole = 'agent';
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return ['flock_id' => ['required', $this->ownedId('flocks', $farm)], 'recorded_at' => 'required|date|before_or_equal:today',
            'product_type' => 'required|in:eggs,live_birds,meat,other', 'quantity' => 'required|numeric|min:0',
            'unit' => 'required|string|max:20', 'rejected_quantity' => 'sometimes|integer|min:0', 'notes' => 'nullable|string'];
    }
}
