<?php
namespace App\Http\Controllers\Api;

use App\Models\{Flock, MlPrediction, MortalityRecord};
use App\Services\{FlockFeatureService, MLService};
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Analyse intelligente : Laravel prépare les variables, Django calcule, Laravel enregistre l'historique. */
class MlController
{
    private function farm(Request $r): int { return (int) $r->attributes->get('farm_id'); }

    public function predict(Request $r, FlockFeatureService $features, MLService $ml): JsonResponse
    {
        abort_unless(Roles::allows($r->attributes->get('farm_role'), 'agent'), 403, 'Droits insuffisants pour cette action.');
        $farm = $this->farm($r);
        $id = $r->validate(['flock_id' => ['required', Rule::exists('flocks', 'id')->where('exploitation_id', $farm)]])['flock_id'];
        $flock = Flock::where('exploitation_id', $farm)->findOrFail($id);

        $vars = $features->build($flock, now());
        $res = $ml->predict($vars);                       // 503 contrôlé si Django ou le modèle est indisponible : rien n'est enregistré
        $p = MlPrediction::create([
            'exploitation_id' => $farm, 'flock_id' => $flock->id,
            'risk_probability' => $res['prediction']['risk_probability'], 'risk_level' => $res['prediction']['risk_level'],
            'horizon_days' => $res['prediction']['horizon_days'], 'prediction_date' => now()->toDateString(),
            'model_version' => $res['model']['version'], 'model_name' => $res['model']['name'], 'data_source' => $res['model']['data_source'] ?? null,
            'features' => ['inputs' => $vars, 'missing' => $res['missing_features'] ?? []],
        ])->load('flock:id,code,name');
        return response()->json(['data' => $p, 'missing_features' => $res['missing_features'] ?? []], 201);
    }

    public function index(Request $r): JsonResponse
    {
        $farm = $this->farm($r);
        $this->resolveObserved($farm);
        $q = MlPrediction::where('exploitation_id', $farm)->with('flock:id,code,name');
        foreach (['flock_id', 'risk_level'] as $f) { if ($r->filled($f)) $q->where($f, $r->query($f)); }
        return response()->json($q->latest('id')->paginate(min(max((int) $r->query('per_page', 15), 1), 100)));
    }

    public function show(Request $r, $id): JsonResponse
    {
        $this->resolveObserved($this->farm($r));
        return response()->json(['data' => MlPrediction::where('exploitation_id', $this->farm($r))->with('flock:id,code,name')->findOrFail($id)]);
    }

    public function status(MLService $ml): JsonResponse { return response()->json(['data' => $ml->status()]); }

    /** Pour le tableau de bord ML : dernière analyse de chaque lot, nombre de lots à risque élevé. */
    public function summary(Request $r): JsonResponse
    {
        $farm = $this->farm($r);
        $latest = MlPrediction::where('exploitation_id', $farm)->whereIn('id', MlPrediction::where('exploitation_id', $farm)->selectRaw('MAX(id)')->groupBy('flock_id'))->with('flock:id,code,name')->get();
        return response()->json(['data' => [
            'flocks_analyzed' => $latest->count(), 'high_risk' => $latest->where('risk_level', 'high')->count(), 'medium_risk' => $latest->where('risk_level', 'medium')->count(),
            'latest' => $latest->sortByDesc('id')->take(5)->values(),
        ]]);
    }

    /** Une fois l'horizon écoulé, on note si un décès a réellement eu lieu (sert à juger le modèle plus tard). */
    private function resolveObserved(int $farm): void
    {
        MlPrediction::where('exploitation_id', $farm)->whereNull('observed_result')
            ->whereRaw('prediction_date <= ?', [now()->subDays(7)->toDateString()])->limit(200)->get()->each(function (MlPrediction $p) {
                $from = $p->prediction_date->copy()->addDay()->toDateString();
                $to = $p->prediction_date->copy()->addDays($p->horizon_days)->toDateString();
                $p->update(['observed_result' => MortalityRecord::where('flock_id', $p->flock_id)->whereBetween('recorded_at', [$from, $to])->where('quantity', '>', 0)->exists()]);
            });
    }
}
