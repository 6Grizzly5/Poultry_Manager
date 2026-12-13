<?php
namespace App\Http\Controllers\Api;

use App\Models\Exploitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController
{
    /** Inscription. Avec `exploitation_name`, le compte crée aussi sa ferme et en devient administrateur. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
            'exploitation_name' => 'nullable|string|max:150', 'location' => 'nullable|string|max:180',
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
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

    private function payload(User $user): array
    {
        return ['token' => $user->createToken('poultry-manager')->plainTextToken] + $this->profile($user);
    }

    private function profile(User $user): array
    {
        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'exploitations' => $user->exploitations()->get()->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'role' => $f->pivot->role])->values(),
        ];
    }
}
