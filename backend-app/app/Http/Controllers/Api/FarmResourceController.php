<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flock;
use App\Models\Input;
use App\Services\DashboardService;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD générique d'une ressource de l'exploitation active.
 * Les contrôleurs concrets ne déclarent que : modèle, règles de validation et rôles requis.
 * Réponses : liste paginée {data, links, meta} | élément {data} | suppression 204.
 */
abstract class FarmResourceController extends Controller
{
    protected string $model;
    protected ?string $via = null;          // null = exploitation_id direct ; 'flock' ou 'input' = via le parent
    protected array $with = [], $search = [], $filters = [];
    protected string $storeRole = 'manager', $editRole = 'manager';

    abstract protected function rules(Request $r, int $farm, ?Model $m): array;

    protected function farm(Request $r): int { return (int) $r->attributes->get('farm_id'); }

    protected function need(Request $r, string $role): void
    {
        abort_unless(Roles::allows($r->attributes->get('farm_role'), $role), 403, 'Droits insuffisants pour cette action.');
    }

    protected function scope(Builder $q, int $farm): Builder
    {
        return match ($this->via) {
            'flock' => $q->whereIn('flock_id', Flock::where('exploitation_id', $farm)->select('id')),
            'input' => $q->whereIn('input_id', Input::where('exploitation_id', $farm)->select('id')),
            default => $q->where('exploitation_id', $farm),
        };
    }

    protected function prepare(array $d, Request $r, int $farm): array { return $this->via ? $d : $d + ['exploitation_id' => $farm]; }
    protected function create(array $d, Request $r, int $farm): Model { return $this->model::create($d); }
    protected function beforeDelete(Model $m): void {}
    protected function destroyModel(Model $m): void { $m->delete(); }

    /** Règle "cet id existe ET appartient à mon exploitation" : empêche les références croisées. */
    protected function ownedId(string $table, int $farm): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('exploitation_id', $farm);
    }

    protected function find(Request $r, $id): Model
    {
        return $this->scope($this->model::query(), $this->farm($r))->with($this->with)->findOrFail($id);
    }

    protected function query(Request $r)
    {
        $q = $this->scope($this->model::query(), $this->farm($r))->with($this->with);
        foreach ($this->filters as $f) { if ($r->filled($f)) $q->where($f, $r->query($f)); }
        if ($r->filled('q') && $this->search) {
            $like = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';
            $q->where(function ($w) use ($like) { foreach ($this->search as $c) $w->orWhere($c, 'like', $like); });
        }
        return $q;
    }

    public function index(Request $r): JsonResponse
    {
        return response()->json($this->query($r)->latest('id')->paginate(min(max((int) $r->query('per_page', 15), 1), 100)));
    }

    public function show(Request $r, $id): JsonResponse { return response()->json(['data' => $this->find($r, $id)]); }

    public function store(Request $r): JsonResponse
    {
        $this->need($r, $this->storeRole);
        $farm = $this->farm($r);
        $m = $this->create($this->prepare($r->validate($this->rules($r, $farm, null)), $r, $farm), $r, $farm);
        DashboardService::forget($farm);
        return response()->json(['data' => $m->fresh($this->with)], 201);
    }

    public function update(Request $r, $id): JsonResponse
    {
        $this->need($r, $this->editRole);
        $farm = $this->farm($r);
        $m = $this->find($r, $id);
        $rules = collect($this->rules($r, $farm, $m))->map(fn ($v) => is_array($v) ? ['sometimes', ...$v] : 'sometimes|'.$v)->all();
        $m->update($r->validate($rules));
        DashboardService::forget($farm);
        return response()->json(['data' => $m->fresh($this->with)]);
    }

    public function destroy(Request $r, $id): JsonResponse|\Illuminate\Http\Response
    {
        $this->need($r, $this->editRole);
        $m = $this->find($r, $id);
        $this->beforeDelete($m);
        $this->destroyModel($m);
        DashboardService::forget($this->farm($r));
        return response()->noContent();
    }
}
