<?php
namespace App\Http\Controllers\Api;

use App\Models\Exploitation;
use App\Exceptions\ServiceUnavailableException;
use App\Models\User;
use App\Services\CryptoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController
{
    private const PHONE = ['nullable', 'string', 'regex:/^[0-9+\s().-]{6,30}$/'];

    /** Inscription. Avec `exploitation_name`, le compte crée aussi sa ferme et en devient administrateur. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
            'exploitation_name' => 'nullable|string|max:150', 'location' => 'nullable|string|max:180', 'phone' => self::PHONE,
        ]);
        $phone = ! empty($data['phone']) ? app(CryptoService::class)->encrypt($data['phone']) : null; // 503 et rien d'enregistré si Django est indisponible
        $user = DB::transaction(function () use ($data, $phone) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'phone' => $phone]);
            if (! empty($data['exploitation_name'])) {
                $farm = Exploitation::create(['name' => $data['exploitation_name'], 'location' => $data['location'] ?? '', 'manager_name' => $user->name]);
                $user->exploitations()->attach($farm->id, ['role' => 'admin']);
            }
            return $user;
        });
        return response()->json(['data' => $this->payload($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $c = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', $c['email'])->first();
        if (! $user || ! Hash::check($c['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Identifiants incorrects.']]);
        }
        return response()->json(['data' => $this->payload($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete(); // révoque uniquement le jeton utilisé
        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profile($request->user())]);
    }

    /** Modifie son profil. Un téléphone vide le supprime. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'sometimes|required|string|max:255', 'phone' => self::PHONE]);
        $user = $request->user();
        if ($request->has('phone')) $user->phone = ! empty($data['phone']) ? app(CryptoService::class)->encrypt($data['phone']) : null;
        if (isset($data['name'])) $user->name = $data['name'];
        $user->save();
        return response()->json(['data' => $this->profile($user)]);
    }

    private function payload(User $user): array
    {
        return ['token' => $user->createToken('poultry-manager')->plainTextToken] + $this->profile($user);
    }

    private function profile(User $user): array
    {
        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $this->phoneOf($user)],
            'exploitations' => $user->exploitations()->get()->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'role' => $f->pivot->role])->values(),
        ];
    }

    /** Le téléphone est lisible par son propriétaire uniquement ; si Django est indisponible, la connexion ne doit pas échouer pour autant. */
    private function phoneOf(User $user): ?string
    {
        try { return app(CryptoService::class)->reveal($user->phone); } catch (ServiceUnavailableException) { return null; }
    }
}
