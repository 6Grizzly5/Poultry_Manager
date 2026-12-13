<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Isolation SaaS : l'exploitation active est déduite des appartenances de l'utilisateur.
 * L'en-tête X-Exploitation-Id n'est qu'un choix parmi SES exploitations, jamais une confiance aveugle.
 */
class ResolveFarm
{
    public function handle(Request $request, Closure $next)
    {
        $farms = $request->user()->exploitations()->get(['exploitations.id']);
        $wanted = $request->header('X-Exploitation-Id');
        $farm = $wanted ? $farms->firstWhere('id', (int) $wanted) : $farms->first();
        abort_unless($farm, 403, $wanted ? 'Exploitation non autorisée.' : "Aucune exploitation n'est associée à ce compte.");
        $request->attributes->set('farm_id', (int) $farm->id);
        $request->attributes->set('farm_role', $farm->pivot->role);
        return $next($request);
    }
}
