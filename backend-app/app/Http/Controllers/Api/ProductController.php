<?php
namespace App\Http\Controllers\Api;
use App\Models\Input;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
/** Produits et intrants (/products) et vue des niveaux de stock (/stocks → index avec is_low). */
class ProductController extends FarmResourceController
{
    protected string $model = Input::class;
    protected array $search = ['name'], $filters = ['category'];
    public function __construct(private StockService $stock) {}
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        $rules = ['name' => 'required|string|max:120', 'category' => 'required|in:feed,vaccine,medicine,vitamin,cleaning,other',
            'unit' => 'required|string|max:20', 'minimum_quantity' => 'sometimes|numeric|min:0'];
        return $m ? $rules : $rules + ['initial_quantity' => 'sometimes|numeric|min:0'];
    }
    protected function query(Request $r)
    {
        $q = parent::query($r);
        if ($r->boolean('low')) $q->whereColumn('current_quantity', '<=', 'minimum_quantity');
        return $q;
    }
    public function index(Request $r): JsonResponse { return response()->json($this->query($r)->orderBy('name')->paginate(min(max((int) $r->query('per_page', 50), 1), 100))); }
    protected function create(array $d, Request $r, int $farm): Model
    {
        $initial = (float) ($d['initial_quantity'] ?? 0); unset($d['initial_quantity']);
        $input = Input::create($d);
        if ($initial > 0) $this->stock->move($input, 'initial', $initial, $r->user());
        return $input;
    }
    protected function beforeDelete(Model $m): void { abort_if($m->movements()->exists(), 409, "Ce produit a un historique de mouvements et ne peut pas être supprimé."); }
}
