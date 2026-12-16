<?php
namespace App\Http\Controllers\Api;

use App\Models\Exploitation;
use App\Exceptions\ServiceUnavailableException;
use App\Models\User;
use App\Services\CryptoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Équipe de l'exploitation active : lecture pour tous, gestion réservée à l'administrateur (route middleware role:admin). */
class MemberController
{
    private function farm(Request $r): Exploitation { return Exploitation::findOrFail($r->attributes->get('farm_id')); }
    private function row($u, ?string $phone = null): array { return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $phone, 'role' => $u->pivot->role]; }

    public function index(Request $r): JsonResponse
    {
        $users = $this->farm($r)->users()->orderBy('name')->get();
        $phones = [];
        $warning = null;
        if ($r->attributes->get('farm_role') === 'admin') { // coordonnées privées : réservées à l'administrateur
            try { $phones = app(CryptoService::class)->decryptMany($users->mapWithKeys(fn ($u) => [$u->id => $u->phone])->all()); }
            catch (ServiceUnavailableException) { $warning = 'Les téléphones sont momentanément indisponibles.'; }
        }
        return response()->json(['data' => $users->values()->map(fn ($u) => $this->row($u, $phones[$u->id] ?? null))] + ($warning ? ['warning' => $warning] : []));
    }

    /** Ajoute un compte existant (par e-mail) ou en crée un nouveau (nom + mot de passe). */
    public function store(Request $r): JsonResponse
    {
        $d = $r->validate(['email' => 'required|email', 'role' => 'required|in:admin,manager,agent', 'phone' => ['nullable', 'string', 'regex:/^[0-9+\s().-]{6,30}$/']]);
        $user = User::where('email', $d['email'])->first();
        if (! $user) {
            $extra = Validator::make($r->all(), ['name' => 'required|string|max:255', 'password' => ['required', Password::min(8)]])->validate();
            $user = User::create(['name' => $extra['name'], 'email' => $d['email'], 'password' => $extra['password'], 'phone' => ! empty($d['phone']) ? app(CryptoService::class)->encrypt($d['phone']) : null]);
        }
        $this->farm($r)->users()->syncWithoutDetaching([$user->id => ['role' => $d['role']]]);
        return response()->json(['data' => $this->row($this->farm($r)->users()->whereKey($user->id)->first())], 201);
    }

    public function update(Request $r, $user): JsonResponse
    {
        $role = $r->validate(['role' => 'required|in:admin,manager,agent'])['role'];
        $farm = $this->farm($r);
        $member = $farm->users()->whereKey($user)->firstOrFail();
        $this->guardLastAdmin($farm, $member, $role !== 'admin');
        $farm->users()->updateExistingPivot($member->id, ['role' => $role]);
        return response()->json(['data' => $this->row($farm->users()->whereKey($member->id)->first())]);
    }

    public function destroy(Request $r, $user)
    {
        $farm = $this->farm($r);
        $member = $farm->users()->whereKey($user)->firstOrFail();
        $this->guardLastAdmin($farm, $member, true);
        $farm->users()->detach($member->id);
        return response()->noContent();
    }

    private function guardLastAdmin(Exploitation $farm, User $member, bool $losingAdmin): void
    {
        $isAdmin = $member->pivot->role === 'admin';
        abort_if($losingAdmin && $isAdmin && $farm->users()->wherePivot('role', 'admin')->count() <= 1, 422, "L'exploitation doit garder au moins un administrateur.");
    }
}
