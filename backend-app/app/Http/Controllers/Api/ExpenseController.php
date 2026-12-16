<?php
namespace App\Http\Controllers\Api;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
class ExpenseController extends FarmResourceController
{
    protected string $model = Expense::class;
    protected array $encrypted = ['description'];   // chiffrée dans MySQL → pas de recherche SQL dessus (voir README)
    protected array $search = ['category'], $filters = ['category', 'flock_id'];
    protected function rules(Request $r, int $farm, ?Model $m): array
    {
        return ['category' => 'required|string|max:80', 'description' => 'required|string|max:255', 'amount' => 'required|numeric|min:0.01',
            'spent_at' => 'required|date', 'flock_id' => ['nullable', $this->ownedId('flocks', $farm)]];
    }
    protected function query(Request $r)
    {
        $q = parent::query($r);
        if ($r->filled('from')) $q->where('spent_at', '>=', $r->query('from'));
        if ($r->filled('to')) $q->where('spent_at', '<=', $r->query('to'));
        return $q;
    }
}
