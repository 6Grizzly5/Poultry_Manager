<?php
namespace App\Http\Controllers\Api;

use App\Models\Flock;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class FlockController
{
    private function exploitationId(Request $request): int
    {
        $allowed = $request->user()->exploitations()->pluck('exploitations.id');
        $requested = $request->header('X-Exploitation-Id');
        $id = $requested ? (int) $requested : (int) $allowed->first();
        abort_unless($id && $allowed->contains($id), 404);
        return $id;
    }
    private function ensureSameFarm(Flock $flock, int $exploitationId): void
    {
        abort_unless((int) $flock->exploitation_id === $exploitationId, 404);
    }
    public function index(Request $request): JsonResponse
    {
        $id = $this->exploitationId($request);
        return response()->json(Flock::query()->where('exploitation_id',$id)->latest()->paginate(10));
    }
    public function store(Request $request): JsonResponse
    {
        $exploitationId = $this->exploitationId($request);
        $data = $request->validate([
            'exploitation_id'=>'required|integer|exists:exploitations,id',
            'production_unit_id'=>'required|integer|exists:production_units,id',
            'campaign_id'=>'required|integer|exists:campaigns,id',
            'code'=>'required|string|max:40', 'name'=>'required|string|max:120',
            'production_type'=>'required|in:chair,ponte',
            'initial_count'=>'required|integer|min:1', 'entry_date'=>'required|date',
        ]);
        abort_unless((int) \App\Models\ProductionUnit::whereKey($data['production_unit_id'])->value('exploitation_id') === $exploitationId, 422, 'Unité hors exploitation.');
        abort_unless((int) \App\Models\Campaign::whereKey($data['campaign_id'])->value('exploitation_id') === $exploitationId, 422, 'Campagne hors exploitation.');
        abort_unless((int) $data['exploitation_id'] === $exploitationId, 422, 'Exploitation non autorisée.');
        $data['current_count'] = $data['initial_count'];
        $flock = Flock::create($data);
        return response()->json($flock, 201);
    }
    public function show(Request $request, Flock $flock): JsonResponse { $this->ensureSameFarm($flock,$this->exploitationId($request)); return response()->json($flock); }
    public function update(Request $request, Flock $flock): JsonResponse
    {
        $this->ensureSameFarm($flock,$this->exploitationId($request));
        $data = $request->validate(['name'=>'sometimes|string|max:120','status'=>'sometimes|in:active,completed,suspended']);
        $flock->update($data); return response()->json($flock);
    }
    public function destroy(Request $request, Flock $flock): JsonResponse
    {
        $this->ensureSameFarm($flock,$this->exploitationId($request));
        abort_if($flock->weightRecords()->exists(), 409, 'Ce lot possède un historique et ne peut pas être supprimé.');
        $flock->delete(); return response()->json(null, 204);
    }
}
