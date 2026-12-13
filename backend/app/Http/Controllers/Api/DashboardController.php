<?php
namespace App\Http\Controllers\Api;

use App\Models\Flock;
use Illuminate\Http\JsonResponse;

class DashboardController
{
    public function __invoke(): JsonResponse
    {
        $user = request()->user();
        $allowed = $user->exploitations()->pluck('exploitations.id');
        $requested = request()->header('X-Exploitation-Id');
        $exploitationId = $requested ? (int) $requested : (int) $allowed->first();
        abort_unless($exploitationId && $allowed->contains($exploitationId), 404);
        $flocks = Flock::query()->where('exploitation_id',$exploitationId)->with('productionUnit')->latest()->limit(5)->get();
        return response()->json([
            'stats' => [
                ['label'=>'Animaux vivants','value'=>(string) Flock::where('exploitation_id',$exploitationId)->sum('current_count'),'note'=>'Effectif actuel','icon'=>'feather','trend'=>'Suivi','up'=>true],
                ['label'=>"Production d'œufs",'value'=>'82','suffix'=>' œufs / jour','note'=>'Donnée de démonstration','icon'=>'egg','trend'=>'Aujourd’hui','up'=>true],
                ['label'=>'Stock disponible','value'=>'420','suffix'=>' kg','note'=>'Donnée de démonstration','icon'=>'boxes','trend'=>'À surveiller','up'=>false],
                ['label'=>'Résultat du mois','value'=>'385 000','suffix'=>' Ar','note'=>'Donnée de démonstration','icon'=>'wallet','trend'=>'Estimation','up'=>true],
            ],
            'flocks' => $flocks->map(fn ($flock) => [
                'code'=>$flock->code, 'name'=>$flock->name, 'type'=>$flock->production_type === 'ponte' ? 'Ponte' : 'Chair',
                'count'=>$flock->current_count, 'age'=>'Lot actif', 'unit'=>$flock->productionUnit?->name ?? 'Unité non définie', 'status'=>$flock->status === 'active' ? 'En cours' : $flock->status,
            ]),
            'alerts' => [],
        ]);
    }
}
