<?php
namespace App\Http\Controllers\Api;
use App\Models\TechnicalActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
class ActivityController extends FarmResourceController
{
    protected string $model = TechnicalActivity::class;
    protected array $with = ['flock:id,code,name', 'user:id,name'], $search = ['activity_type', 'description'], $filters = ['flock_id', 'activity_type'];
    protected string $storeRole = 'agent';
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return ['activity_type' => 'required|string|max:80', 'performed_at' => 'required|date', 'flock_id' => ['nullable', $this->ownedId('flocks', $farm)],
            'description' => 'nullable|string', 'cost' => 'sometimes|numeric|min:0'];
    }
    protected function prepare(array $d, Request $r, int $farm): array { return $d + ['exploitation_id' => $farm, 'user_id' => $r->user()->id]; }
}
