<?php
namespace App\Http\Controllers\Api;
use App\Models\Alert;
use App\Services\DashboardService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class AlertController extends FarmResourceController
{
    protected string $model = Alert::class;
    protected array $filters = ['severity', 'alert_type'];
    protected function rules(Request $r, int $farm, ?Model $m): array { return []; }
    protected function query(Request $r)
    {
        $q = parent::query($r);
        if ($r->has('open')) $r->boolean('open') ? $q->whereNull('resolved_at') : $q->whereNotNull('resolved_at');
        return $q;
    }
    public function resolve(Request $r, $id): JsonResponse
    {
        $this->need($r, 'agent');
        $alert = $this->find($r, $id);
        $alert->update(['resolved_at' => $alert->resolved_at ?? now()]);
        DashboardService::forget($this->farm($r));
        return response()->json(['data' => $alert]);
    }
}
