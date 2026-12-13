<?php
namespace App\Http\Middleware;

use App\Support\Roles;
use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        abort_unless(Roles::allows($request->attributes->get('farm_role'), $role), 403, 'Droits insuffisants pour cette action.');
        return $next($request);
    }
}
