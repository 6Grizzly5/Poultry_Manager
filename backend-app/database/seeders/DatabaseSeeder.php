<?php
namespace Database\Seeders;

use App\Models\{Campaign, Exploitation, Expense, Flock, Input, MortalityRecord, ProductionRecord, Revenue, TechnicalActivity, User, WeightRecord};
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * Données de DÉMONSTRATION (fictives). Comptes (mot de passe : ChangeMe123!) :
 *   admin@aviculture-ivato.test · manager@aviculture-ivato.test · agent@aviculture-ivato.test
 *   autre@ferme-tamatave.test (autre exploitation : sert à tester l'isolation)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pwd = 'ChangeMe123!';
        $admin = User::firstOrCreate(['email' => 'admin@aviculture-ivato.test'], ['name' => 'Prosper Andriniaina', 'password' => $pwd]);
        $manager = User::firstOrCreate(['email' => 'manager@aviculture-ivato.test'], ['name' => 'Hery Rakoto', 'password' => $pwd]);
        $agent = User::firstOrCreate(['email' => 'agent@aviculture-ivato.test'], ['name' => 'Soa Rasoa', 'password' => $pwd]);
        $other = User::firstOrCreate(['email' => 'autre@ferme-tamatave.test'], ['name' => 'Jean Tamatave', 'password' => $pwd]);

        $farm = Exploitation::firstOrCreate(['name' => "Aviculture d'Ivato"], ['location' => 'Ivato, Madagascar', 'type' => 'aviculture_mixte', 'size' => 'small', 'status' => 'active', 'manager_name' => 'Prosper Andriniaina']);
        $farm->users()->syncWithoutDetaching([$admin->id => ['role' => 'admin'], $manager->id => ['role' => 'manager'], $agent->id => ['role' => 'agent']]);
        $tam = Exploitation::firstOrCreate(['name' => 'Ferme de Tamatave'], ['location' => 'Toamasina, Madagascar']);
        $tam->users()->syncWithoutDetaching([$other->id => ['role' => 'admin']]);

        if (Flock::where('exploitation_id', $farm->id)->exists()) return; // déjà semé : on ne duplique pas

        $chairUnit = $farm->productionUnits()->create(['code' => 'AVIC-01', 'name' => 'Poulailler chair', 'unit_type' => 'chair', 'capacity' => 200]);
        $layerUnit = $farm->productionUnits()->create(['code' => 'AVIC-02', 'name' => 'Poulailler pondeuses', 'unit_type' => 'ponte', 'capacity' => 120]);
        $farm->productionUnits()->create(['code' => 'AVIC-03', 'name' => 'Magasin aliments', 'unit_type' => 'stockage', 'capacity' => 1]);

        $chairCycle = Campaign::create(['exploitation_id' => $farm->id, 'name' => 'Cycle chair 2026', 'production_type' => 'chair', 'start_date' => now()->subDays(28), 'planned_end_date' => now()->addDays(14), 'status' => 'active']);
        $layerCycle = Campaign::create(['exploitation_id' => $farm->id, 'name' => 'Cycle ponte 2026', 'production_type' => 'ponte', 'start_date' => now()->subMonths(8), 'planned_end_date' => now()->addMonths(4), 'status' => 'active']);
        $chair = Flock::create(['exploitation_id' => $farm->id, 'production_unit_id' => $chairUnit->id, 'campaign_id' => $chairCycle->id, 'code' => 'CHA-001', 'name' => 'Poulets de chair · Lot 01', 'production_type' => 'chair', 'initial_count' => 200, 'current_count' => 186, 'entry_date' => now()->subDays(28), 'status' => 'active']);
        $layers = Flock::create(['exploitation_id' => $farm->id, 'production_unit_id' => $layerUnit->id, 'campaign_id' => $layerCycle->id, 'code' => 'PON-001', 'name' => 'Poules pondeuses · Lot 01', 'production_type' => 'ponte', 'initial_count' => 110, 'current_count' => 100, 'entry_date' => now()->subMonths(8), 'status' => 'active']);

        foreach ([[10, 'Chaleur'], [4, 'Maladie']] as $i => [$q, $cause]) MortalityRecord::create(['flock_id' => $chair->id, 'recorded_at' => now()->subDays(12 - $i * 6), 'quantity' => $q, 'cause' => $cause]);
        MortalityRecord::create(['flock_id' => $layers->id, 'recorded_at' => now()->subDays(40), 'quantity' => 10, 'cause' => 'Vieillesse']);
        foreach ([[21, 0.62], [14, 0.95], [7, 1.2], [1, 1.45]] as [$ago, $avg]) WeightRecord::create(['flock_id' => $chair->id, 'recorded_at' => now()->subDays($ago), 'sample_count' => 20, 'total_weight_kg' => $avg * 20, 'average_weight_kg' => $avg]);
        foreach ([71, 74, 70, 76, 78, 75, 79, 77, 80, 78, 81, 79, 84, 82] as $i => $eggs) {
            ProductionRecord::create(['flock_id' => $layers->id, 'recorded_at' => now()->subDays(13 - $i), 'product_type' => 'eggs', 'quantity' => $eggs, 'unit' => 'œufs', 'rejected_quantity' => $i % 4]);
        }

        // Stocks : toujours via StockService (transaction + registre des mouvements)
        $stock = app(StockService::class);
        $feedG = Input::create(['exploitation_id' => $farm->id, 'name' => 'Aliment croissance', 'category' => 'feed', 'unit' => 'kg', 'minimum_quantity' => 50]);
        $feedP = Input::create(['exploitation_id' => $farm->id, 'name' => 'Aliment ponte', 'category' => 'feed', 'unit' => 'kg', 'minimum_quantity' => 120]);
        $vacc = Input::create(['exploitation_id' => $farm->id, 'name' => 'Vaccin Newcastle', 'category' => 'vaccine', 'unit' => 'dose', 'minimum_quantity' => 4]);
        $vit = Input::create(['exploitation_id' => $farm->id, 'name' => 'Vitamines', 'category' => 'vitamin', 'unit' => 'sachet', 'minimum_quantity' => 5]);
        $stock->move($feedG, 'initial', 400, $manager); $stock->move($feedP, 'initial', 380, $manager);
        $stock->move($vacc, 'initial', 10, $manager);  $stock->move($vit, 'initial', 12, $manager);
        $stock->move($feedG, 'consumption', 358, $agent, $chair->id, 'Consommation du mois'); // → 42 kg : sous le seuil, génère l'alerte
        $stock->move($vit, 'consumption', 9, $agent, $layers->id);                           // → 3 sachets : sous le seuil

        foreach ([['Cleaning', 'Désinfection du poulailler A', 15000, 3], ['Vaccination', 'Rappel Gumboro', 22000, 6]] as [$t, $d, $c, $ago]) {
            TechnicalActivity::create(['exploitation_id' => $farm->id, 'flock_id' => $chair->id, 'user_id' => $agent->id, 'activity_type' => $t, 'performed_at' => now()->subDays($ago), 'description' => $d, 'cost' => $c]);
        }
        Expense::create(['exploitation_id' => $farm->id, 'flock_id' => $chair->id, 'category' => 'Aliments', 'description' => 'Sacs croissance', 'amount' => 180000, 'spent_at' => now()->subDays(5)]);
        Expense::create(['exploitation_id' => $farm->id, 'category' => 'Santé', 'description' => 'Vaccins', 'amount' => 45000, 'spent_at' => now()->subDays(8)]);
        Revenue::create(['exploitation_id' => $farm->id, 'flock_id' => $layers->id, 'category' => 'Œufs', 'description' => 'Vente au marché', 'amount' => 410000, 'received_at' => now()->subDays(3)]);
    }
}
