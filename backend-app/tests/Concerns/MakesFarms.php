<?php
namespace Tests\Concerns;

use App\Models\{Campaign, Exploitation, Flock, ProductionUnit, User};
use Laravel\Sanctum\Sanctum;

trait MakesFarms
{
    /** Crée une exploitation avec un utilisateur du rôle demandé, authentifié. */
    protected function farmWithUser(string $role = 'admin', string $name = 'Ferme'): array
    {
        $farm = Exploitation::create(['name' => $name, 'location' => 'Ivato']);
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => $role]);
        return [$farm, $user];
    }

    protected function as(User $user, ?Exploitation $farm = null): static
    {
        Sanctum::actingAs($user);
        return $farm ? $this->withHeader('X-Exploitation-Id', (string) $farm->id) : $this;
    }

    protected function makeFlock(Exploitation $farm, int $count = 100): Flock
    {
        $unit = ProductionUnit::create(['exploitation_id' => $farm->id, 'code' => 'U'.uniqid(), 'name' => 'Poulailler', 'unit_type' => 'mixte', 'capacity' => 500]);
        $cycle = Campaign::create(['exploitation_id' => $farm->id, 'name' => 'Cycle', 'production_type' => 'chair', 'start_date' => now()]);
        return Flock::create(['exploitation_id' => $farm->id, 'production_unit_id' => $unit->id, 'campaign_id' => $cycle->id, 'code' => 'L'.uniqid(), 'name' => 'Lot', 'production_type' => 'chair',
            'initial_count' => $count, 'current_count' => $count, 'entry_date' => now()->subDays(10), 'status' => 'active']);
    }
}
