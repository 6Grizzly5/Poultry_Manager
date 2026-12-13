<?php
namespace App\Http\Controllers\Api;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
/** Garde son format historique (stats / flocks / alerts) : c'est celui que consomme déjà React. */
class DashboardController
{
    public function __invoke(Request $r, DashboardService $dashboard): JsonResponse
    {
        return response()->json($dashboard->summary((int) $r->attributes->get('farm_id')));
    }
}
