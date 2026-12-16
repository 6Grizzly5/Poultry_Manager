<?php
namespace Tests\Feature;

use App\Jobs\BuildMonthlyReport;
use App\Models\{Alert, Input, Revenue};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\{FakesDjango, MakesFarms};
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase, MakesFarms, FakesDjango;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDjango();   // les dépenses/recettes passent par le chiffrement : Django est simulé dans ces tests
    }

    public function test_health_is_public_and_private_routes_return_json_401(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJson(['status' => 'ok']);
        $this->getJson('/api/dashboard')->assertStatus(401)->assertJsonStructure(['message']);
    }

    public function test_register_login_me_logout(): void
    {
        $payload = ['name' => 'Aina', 'email' => 'aina@test.mg', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'exploitation_name' => 'Ma ferme'];
        $token = $this->postJson('/api/auth/register', $payload)->assertCreated()->assertJsonPath('data.exploitations.0.role', 'admin')->json('data.token');
        $this->assertDatabaseMissing('users', ['password' => 'secret-pass-1']); // mot de passe haché
        $this->postJson('/api/auth/login', ['email' => 'aina@test.mg', 'password' => 'mauvais'])->assertStatus(422)->assertJsonValidationErrors('email');
        $login = $this->postJson('/api/auth/login', ['email' => 'aina@test.mg', 'password' => 'secret-pass-1'])->assertOk()->json('data.token');
        $this->withToken($login)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.user.email', 'aina@test.mg');
        $this->withToken($login)->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1); // seul le jeton utilisé est révoqué
        $this->assertNotEmpty($token);
    }

    public function test_farms_are_isolated(): void
    {
        [$farmA, $userA] = $this->farmWithUser('admin', 'A');
        [$farmB, $userB] = $this->farmWithUser('admin', 'B');
        $flockA = $this->makeFlock($farmA);

        $this->as($userB, $farmB)->getJson("/api/flocks/{$flockA->id}")->assertNotFound();            // lecture d'une autre ferme
        $this->as($userB, $farmB)->putJson("/api/flocks/{$flockA->id}", ['name' => 'X'])->assertNotFound();
        $this->as($userB, $farmB)->deleteJson("/api/flocks/{$flockA->id}")->assertNotFound();
        $this->as($userB, $farmA)->getJson('/api/flocks')->assertForbidden();                          // en-tête hostile
        $this->as($userB, $farmB)->getJson('/api/flocks')->assertOk()->assertJsonCount(0, 'data');
        // Référence croisée : créer un lot dans B avec l'unité de A
        $this->as($userB, $farmB)->postJson('/api/flocks', ['production_unit_id' => $flockA->production_unit_id, 'campaign_id' => $flockA->campaign_id,
            'code' => 'Z1', 'name' => 'Pirate', 'production_type' => 'chair', 'initial_count' => 10, 'entry_date' => '2026-12-01'])->assertStatus(422);
    }

    public function test_roles_are_enforced_server_side(): void
    {
        [$farm, $agent] = $this->farmWithUser('agent');
        $flock = $this->makeFlock($farm, 50);
        $this->as($agent, $farm)->postJson('/api/production-units', ['code' => 'N', 'name' => 'N', 'unit_type' => 'chair', 'capacity' => 10])->assertForbidden();
        $this->as($agent, $farm)->postJson('/api/expenses', ['category' => 'x', 'description' => 'x', 'amount' => 5, 'spent_at' => '2026-12-01'])->assertForbidden();
        $this->as($agent, $farm)->getJson('/api/expenses')->assertOk();                                   // lecture permise
        $this->as($agent, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => now()->toDateString(), 'quantity' => 2])->assertCreated();
        $this->as($agent, $farm)->postJson('/api/members', ['email' => 'a@b.mg', 'role' => 'admin'])->assertForbidden();
    }

    public function test_mortality_updates_flock_count_transactionally(): void
    {
        [$farm, $user] = $this->farmWithUser('manager');
        $flock = $this->makeFlock($farm, 20);
        $id = $this->as($user, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => now()->toDateString(), 'quantity' => 5])->assertCreated()->json('data.id');
        $this->assertSame(15, $flock->fresh()->current_count);
        $this->as($user, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => now()->toDateString(), 'quantity' => 99])->assertStatus(422);
        $this->assertSame(15, $flock->fresh()->current_count);
        $this->as($user, $farm)->deleteJson("/api/mortalities/$id")->assertNoContent();
        $this->assertSame(20, $flock->fresh()->current_count);                                              // effectif restitué
    }

    public function test_stock_never_goes_negative_and_alerts_fire(): void
    {
        [$farm, $manager] = $this->farmWithUser('manager');
        $product = $this->as($manager, $farm)->postJson('/api/products', ['name' => 'Aliment', 'category' => 'feed', 'unit' => 'kg', 'minimum_quantity' => 20, 'initial_quantity' => 100])
            ->assertCreated()->json('data');
        $this->assertSame(100.0, (float) $product['current_quantity']);
        $move = fn (string $type, float $q) => $this->as($manager, $farm)->postJson('/api/stock-movements', ['input_id' => $product['id'], 'movement_type' => $type, 'quantity' => $q]);

        $move('exit', 500)->assertStatus(422)->assertJsonValidationErrors('quantity');                      // refusé
        $this->assertSame(100.0, Input::find($product['id'])->current_quantity);                           // inchangé
        $this->assertSame(0, Alert::count());
        $move('consumption', 85)->assertCreated();                                                         // 15 <= seuil 20
        $this->assertSame(1, Alert::whereNull('resolved_at')->count());
        $this->assertSame(1, $manager->notifications()->count());
        $move('consumption', 1)->assertCreated();
        $this->assertSame(1, Alert::count());                                                              // pas de doublon
        $move('entry', 200)->assertCreated();                                                              // reconstitué
        $this->assertSame(0, Alert::whereNull('resolved_at')->count());
        $this->as($manager, $farm)->getJson('/api/stocks?low=1')->assertJsonCount(0, 'data');
    }

    public function test_agent_can_only_consume_stock(): void
    {
        [$farm, $manager] = $this->farmWithUser('manager');
        $agent = \App\Models\User::factory()->create(); $farm->users()->attach($agent->id, ['role' => 'agent']);
        $input = Input::create(['exploitation_id' => $farm->id, 'name' => 'V', 'category' => 'vaccine', 'unit' => 'dose']);
        $this->as($manager, $farm)->postJson('/api/stock-movements', ['input_id' => $input->id, 'movement_type' => 'entry', 'quantity' => 10])->assertCreated();
        $this->as($agent, $farm)->postJson('/api/stock-movements', ['input_id' => $input->id, 'movement_type' => 'entry', 'quantity' => 10])->assertForbidden();
        $this->as($agent, $farm)->postJson('/api/stock-movements', ['input_id' => $input->id, 'movement_type' => 'adjustment', 'quantity' => -3])->assertForbidden();
        $this->as($agent, $farm)->postJson('/api/stock-movements', ['input_id' => $input->id, 'movement_type' => 'consumption', 'quantity' => 4])->assertCreated();
        $this->assertSame(6.0, $input->fresh()->current_quantity);
    }

    public function test_dashboard_is_real_cached_per_farm_and_invalidated(): void
    {
        [$farm, $user] = $this->farmWithUser('admin', 'A');
        [$other] = $this->farmWithUser('admin', 'B');
        $this->makeFlock($farm, 80);
        $res = $this->as($user, $farm)->getJson('/api/dashboard')->assertOk()->assertJsonStructure(['stats' => [['label', 'value']], 'flocks', 'alerts', 'eggs_series']);
        $this->assertSame('80', $res->json('stats.0.value'));
        $this->assertTrue(Cache::has("dashboard:{$farm->id}"));
        $this->assertFalse(Cache::has("dashboard:{$other->id}"));
        $this->as($user, $farm)->postJson('/api/revenues', ['category' => 'Œufs', 'description' => 'Vente', 'amount' => 100000, 'received_at' => now()->toDateString()])->assertCreated();
        $this->assertFalse(Cache::has("dashboard:{$farm->id}"));                                           // cache invalidé après écriture
        $this->as($user, $farm)->getJson('/api/dashboard')->assertJsonPath('stats.3.value', '100 000');
    }

    public function test_finance_summary_and_monthly_report_job(): void
    {
        [$farm, $user] = $this->farmWithUser('manager');
        Revenue::create(['exploitation_id' => $farm->id, 'category' => 'Œufs', 'description' => 'v', 'amount' => 500, 'received_at' => now()]);
        $this->as($user, $farm)->postJson('/api/expenses', ['category' => 'Aliments', 'description' => 'sacs', 'amount' => 200, 'spent_at' => now()->toDateString()])->assertCreated();
        $this->as($user, $farm)->getJson('/api/finance/summary')->assertOk()->assertJsonPath('data.balance', 300);
        $month = now()->format('Y-m');
        $this->as($user, $farm)->postJson('/api/reports/monthly', ['month' => $month])->assertStatus(202); // file "sync" en test
        $this->assertNotNull(Cache::get(BuildMonthlyReport::key($farm->id, $month)));
        $this->as($user, $farm)->getJson("/api/reports/monthly?month=$month")->assertOk()->assertJsonPath('data.finance.balance', 300);
    }

    public function test_validation_errors_are_json_and_last_admin_is_protected(): void
    {
        [$farm, $admin] = $this->farmWithUser('admin');
        $this->as($admin, $farm)->postJson('/api/production-units', [])->assertStatus(422)->assertJsonValidationErrors(['code', 'name', 'unit_type', 'capacity']);
        $this->as($admin, $farm)->deleteJson("/api/members/{$admin->id}")->assertStatus(422);
        $this->as($admin, $farm)->postJson('/api/members', ['email' => 'new@test.mg', 'role' => 'agent', 'name' => 'Nouveau', 'password' => 'password-123'])->assertCreated();
        $this->as($admin, $farm)->getJson('/api/members')->assertJsonCount(2, 'data');
    }

    public function test_every_list_endpoint_responds(): void
    {
        [$farm, $admin] = $this->farmWithUser('admin');
        $flock = $this->makeFlock($farm);
        $today = now()->toDateString();
        $this->as($admin, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => $today, 'quantity' => 1])->assertCreated();
        $this->as($admin, $farm)->postJson('/api/weights', ['flock_id' => $flock->id, 'recorded_at' => $today, 'sample_count' => 5, 'total_weight_kg' => 7])->assertCreated();
        $this->as($admin, $farm)->postJson('/api/productions', ['flock_id' => $flock->id, 'recorded_at' => $today, 'product_type' => 'eggs', 'quantity' => 10, 'unit' => 'oeufs'])->assertCreated();
        foreach (['farms', 'production-units', 'production-cycles', 'flocks', 'weights', 'mortalities', 'productions', 'activities', 'products', 'stocks', 'stock-movements',
                  'expenses', 'revenues', 'finance/summary', 'alerts', 'members', 'notifications', 'dashboard'] as $path) {
            $this->as($admin, $farm)->getJson("/api/$path")->assertOk();
        }
        $this->as($admin, $farm)->getJson('/api/mortalities')->assertJsonPath('data.0.flock.code', $flock->code);
    }

    public function test_records_can_be_edited_and_keep_counts_consistent(): void
    {
        [$farm, $manager] = $this->farmWithUser('manager');
        $flock = $this->makeFlock($farm, 30);
        $today = now()->toDateString();
        $mid = $this->as($manager, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => $today, 'quantity' => 4])->json('data.id');
        $this->as($manager, $farm)->putJson("/api/mortalities/$mid", ['quantity' => 10])->assertOk();
        $this->assertSame(20, $flock->fresh()->current_count);                                   // 30 - 10
        $this->as($manager, $farm)->putJson("/api/mortalities/$mid", ['quantity' => 2])->assertOk();
        $this->assertSame(28, $flock->fresh()->current_count);                                   // effectif restitué
        $this->as($manager, $farm)->putJson("/api/mortalities/$mid", ['quantity' => 500])->assertStatus(422);
        $this->assertSame(28, $flock->fresh()->current_count);
        $wid = $this->as($manager, $farm)->postJson('/api/weights', ['flock_id' => $flock->id, 'recorded_at' => $today, 'sample_count' => 10, 'total_weight_kg' => 12])->json('data.id');
        $this->as($manager, $farm)->putJson("/api/weights/$wid", ['total_weight_kg' => 15])->assertOk()->assertJsonPath('data.average_weight_kg', 1.5);
        $this->as($manager, $farm)->putJson("/api/flocks/{$flock->id}", ['name' => 'Renommé', 'status' => 'suspended'])->assertOk()->assertJsonPath('data.name', 'Renommé');
        $eid = $this->as($manager, $farm)->postJson('/api/expenses', ['category' => 'a', 'description' => 'b', 'amount' => 10, 'spent_at' => $today])->json('data.id');
        $this->as($manager, $farm)->putJson("/api/expenses/$eid", ['amount' => 99])->assertOk()->assertJsonPath('data.amount', 99);
    }

    public function test_agent_cannot_edit_and_other_farm_cannot_edit(): void
    {
        [$farm, $manager] = $this->farmWithUser('manager');
        $agent = \App\Models\User::factory()->create(); $farm->users()->attach($agent->id, ['role' => 'agent']);
        [$farmB, $userB] = $this->farmWithUser('admin', 'B');
        $flock = $this->makeFlock($farm, 30);
        $id = $this->as($agent, $farm)->postJson('/api/mortalities', ['flock_id' => $flock->id, 'recorded_at' => now()->toDateString(), 'quantity' => 1])->assertCreated()->json('data.id');
        $this->as($agent, $farm)->putJson("/api/mortalities/$id", ['quantity' => 2])->assertForbidden();
        $this->as($userB, $farmB)->putJson("/api/mortalities/$id", ['quantity' => 2])->assertNotFound();
    }
}
