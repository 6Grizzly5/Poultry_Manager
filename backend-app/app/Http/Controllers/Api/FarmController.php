<?php
namespace App\Http\Controllers\Api;

use App\Models\Exploitation;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Exploitations (/farms) : on ne voit et ne touche que celles auxquelles on appartient. */
class FarmController
{
    private function mine(Request $r, $id, string $role = 'agent'): Exploitation
    {
        $farm = $r->user()->exploitations()->whereKey($id)->firstOrFail();
        abort_unless(Roles::allows($farm->pivot->role, $role), 403, 'Droits insuffisants pour cette action.');
        return $farm;
    }

    public function index(Request $r): JsonResponse
    {
        return response()->json(['data' => $r->user()->exploitations()->get()->map(fn ($f) => $f->toArray() + ['role' => $f->pivot->role])]);
    }

    public function store(Request $r): JsonResponse
    {
        $farm = Exploitation::create($r->validate($this->rules()) + ['manager_name' => $r->user()->name]);
        $r->user()->exploitations()->attach($farm->id, ['role' => 'admin']);
        return response()->json(['data' => $farm], 201);
    }

    public function show(Request $r, $id): JsonResponse { return response()->json(['data' => $this->mine($r, $id)]); }

    public function update(Request $r, $id): JsonResponse
    {
        $farm = $this->mine($r, $id, 'admin');
        $farm->update($r->validate(collect($this->rules())->map(fn ($v) => 'sometimes|'.$v)->all()));
        return response()->json(['data' => $farm->fresh()]);
    }

    public function destroy(Request $r, $id)
    {
        $farm = $this->mine($r, $id, 'admin');
        abort_if($farm->flocks()->exists(), 409, "Cette exploitation contient des lots : supprimez-les ou archivez l'exploitation.");
        $farm->delete();
        return response()->noContent();
    }

    private function rules(): array
    {
        return ['name' => 'required|string|max:150', 'location' => 'required|string|max:180', 'type' => 'nullable|string|max:40',
            'size' => 'nullable|in:small,medium,large', 'status' => 'nullable|string|max:20'];
    }
}
