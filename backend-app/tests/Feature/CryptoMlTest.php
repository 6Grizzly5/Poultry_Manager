<?php
namespace Tests\Feature;

use App\Models\{Expense, FlockDailyMetric, MlPrediction, MortalityRecord, TechnicalActivity, User, WeightRecord};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\{FakesDjango, MakesFarms};
use Tests\TestCase;

class CryptoMlTest extends TestCase
{
    use RefreshDatabase, MakesFarms, FakesDjango;

    private function expense(array $over = []): array
    {
        return $over + ['category' => 'Santé', 'description' => 'Vaccins Newcastle chez M. Rakoto', 'amount' => 45000, 'spent_at' => now()->toDateString()];
    }

    // ---------------- CRYPTO ----------------
    public function test_expense_description_is_encrypted_in_mysql_and_readable_through_the_api(): void
    {
        $this->fakeDjango();
        [$farm, $manager] = $this->farmWithUser('manager');
        $id = $this->as($manager, $farm)->postJson('/api/expenses', $this->expense())->assertCreated()->assertJsonPath('data.description', 'Vaccins Newcastle chez M. Rakoto')->json('data.id');
        $raw = DB::table('expenses')->where('id', $id)->value('description');
        $this->assertStringStartsWith('gAAAAA', $raw);                                   // ce qui est dans la base
        $this->assertStringNotContainsString('Rakoto', $raw);
        $this->assertSame(45000.0, (float) DB::table('expenses')->where('id', $id)->value('amount')); // les montants restent en clair
        $this->as($manager, $farm)->getJson('/api/expenses')->assertJsonPath('data.0.description', 'Vaccins Newcastle chez M. Rakoto');
        $this->as($manager, $farm)->getJson("/api/expenses/$id")->assertJsonPath('data.description', 'Vaccins Newcastle chez M. Rakoto');
        $this->as($manager, $farm)->putJson("/api/expenses/$id", ['description' => 'Nouveau détail'])->assertOk()->assertJsonPath('data.description', 'Nouveau détail');
        $this->assertStringStartsWith('gAAAAA', DB::table('expenses')->where('id', $id)->value('description'));
    }

    public function test_revenues_are_protected_too(): void
    {
        $this->fakeDjango();
        [$farm, $manager] = $this->farmWithUser('manager');
        $id = $this->as($manager, $farm)->postJson('/api/revenues', ['category' => 'Œufs', 'description' => 'Vente à un grossiste', 'amount' => 1000, 'received_at' => now()->toDateString()])->assertCreated()->json('data.id');
        $this->assertStringStartsWith('gAAAAA', DB::table('revenues')->where('id', $id)->value('description'));
    }

    public function test_nothing_is_stored_in_clear_when_django_is_down(): void
    {
        $this->djangoDown();
        [$farm, $manager] = $this->farmWithUser('manager');
        $this->as($manager, $farm)->postJson('/api/expenses', $this->expense())->assertStatus(503)->assertJsonStructure(['message', 'reason']);
        $this->assertDatabaseCount('expenses', 0);                                       // jamais de valeur en clair en secours
    }

    public function test_reading_degrades_gracefully_when_django_is_down(): void
    {
        $this->fakeDjango();
        [$farm, $manager] = $this->farmWithUser('manager');
        $this->as($manager, $farm)->postJson('/api/expenses', $this->expense())->assertCreated();
        $this->djangoDown();
        $this->as($manager, $farm)->getJson('/api/expenses')->assertOk()->assertJsonPath('data.0.description', null)->assertJsonPath('data.0.amount', 45000)->assertJsonStructure(['warning']);
    }

    public function test_legacy_plaintext_rows_still_display_and_can_be_encrypted_by_command(): void
    {
        $this->fakeDjango();
        [$farm, $manager] = $this->farmWithUser('manager');
        Expense::create(['exploitation_id' => $farm->id, 'category' => 'Ancien', 'description' => 'Texte en clair historique', 'amount' => 10, 'spent_at' => now()]);
        $this->as($manager, $farm)->getJson('/api/expenses')->assertJsonPath('data.0.description', 'Texte en clair historique');
        $this->artisan('crypto:encrypt-existing')->assertSuccessful();
        $this->assertStringStartsWith('gAAAAA', DB::table('expenses')->value('description'));
        $this->as($manager, $farm)->getJson('/api/expenses')->assertJsonPath('data.0.description', 'Texte en clair historique');
        $this->artisan('crypto:encrypt-existing')->assertSuccessful();                   // idempotent : pas de double chiffrement
        $this->as($manager, $farm)->getJson('/api/expenses')->assertJsonPath('data.0.description', 'Texte en clair historique');
    }

    public function test_phone_is_encrypted_and_returned_only_to_its_owner_or_admins(): void
    {
        $this->fakeDjango();
        $token = $this->postJson('/api/auth/register', ['name' => 'Aina', 'email' => 'aina@test.mg', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'exploitation_name' => 'Ferme', 'phone' => '034 12 345 67'])->assertCreated()->assertJsonPath('data.user.phone', '034 12 345 67')->json('data.token');
        $raw = DB::table('users')->where('email', 'aina@test.mg')->value('phone');
        $this->assertStringStartsWith('gAAAAA', $raw);
        $this->assertStringNotContainsString('345', $raw);
        $this->assertArrayNotHasKey('phone', User::where('email', 'aina@test.mg')->first()->toArray());    // jamais sérialisé par accident
        $this->withToken($token)->getJson('/api/auth/me')->assertJsonPath('data.user.phone', '034 12 345 67');
        $this->withToken($token)->putJson('/api/auth/me', ['phone' => '032 00 000 00'])->assertOk()->assertJsonPath('data.user.phone', '032 00 000 00');
        $this->withToken($token)->putJson('/api/auth/me', ['phone' => null])->assertOk()->assertJsonPath('data.user.phone', null);
        $this->assertNull(DB::table('users')->where('email', 'aina@test.mg')->value('phone'));
        $this->postJson('/api/auth/register', ['name' => 'X', 'email' => 'x@test.mg', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'phone' => 'abc'])->assertStatus(422);
    }

    public function test_members_phone_visible_to_admin_only(): void
    {
        $this->fakeDjango();
        [$farm, $admin] = $this->farmWithUser('admin');
        $manager = User::factory()->create(['phone' => 'gAAAAA'.base64_encode('034 11 111 11')]);
        $farm->users()->attach($manager->id, ['role' => 'manager']);
        $names = fn ($res) => collect($res->json('data'))->pluck('phone', 'id');
        $this->assertSame('034 11 111 11', $names($this->as($admin, $farm)->getJson('/api/members'))[$manager->id]);
        $this->assertNull($names($this->as($manager, $farm)->getJson('/api/members'))[$manager->id]);
    }

    public function test_register_with_phone_fails_cleanly_when_django_is_down(): void
    {
        $this->djangoDown();
        $this->postJson('/api/auth/register', ['name' => 'Aina', 'email' => 'aina@test.mg', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'phone' => '034 12 345 67'])->assertStatus(503);
        $this->assertDatabaseCount('users', 0);
    }

    // ---------------- ML ----------------
    public function test_prediction_builds_features_from_existing_tables_and_is_saved(): void
    {
        $this->fakeDjango();
        [$farm, $agent] = $this->farmWithUser('agent');
        $flock = $this->makeFlock($farm, 200);                  // arrivé il y a 10 jours
        $flock->update(['current_count' => 190]);
        $today = now()->toDateString();
        MortalityRecord::create(['flock_id' => $flock->id, 'recorded_at' => $today, 'quantity' => 2]);
        MortalityRecord::create(['flock_id' => $flock->id, 'recorded_at' => now()->subDays(5)->toDateString(), 'quantity' => 3]);
        MortalityRecord::create(['flock_id' => $flock->id, 'recorded_at' => now()->subDays(20)->toDateString(), 'quantity' => 9]);   // hors fenêtre
        WeightRecord::create(['flock_id' => $flock->id, 'recorded_at' => now()->subDays(2)->toDateString(), 'sample_count' => 10, 'total_weight_kg' => 5, 'average_weight_kg' => 0.5]);
        FlockDailyMetric::create(['flock_id' => $flock->id, 'recorded_at' => $today, 'feed_consumption_kg' => 19, 'water_consumption_l' => 38]);
        TechnicalActivity::create(['exploitation_id' => $farm->id, 'flock_id' => $flock->id, 'activity_type' => 'Vaccination Gumboro', 'performed_at' => now()->subDays(2), 'cost' => 0]);

        $res = $this->as($agent, $farm)->postJson('/api/ml/mortality/predict', ['flock_id' => $flock->id])->assertCreated();
        $res->assertJsonPath('data.risk_level', 'high')->assertJsonPath('data.model_version', '1.0.0')->assertJsonPath('data.data_source', 'synthetic');
        $sent = $this->mlRequests[0];
        $this->assertSame(['age_days' => 10, 'initial_count' => 200, 'current_count' => 190, 'mortality_last_3d' => 2, 'mortality_last_7d' => 5, 'avg_weight' => 0.5,
            'feed_consumption' => 100.0, 'water_consumption' => 200.0, 'recent_health_activity' => 1], $sent);   // 19 kg / 190 oiseaux = 100 g ; 38 L / 190 = 200 mL
        $this->assertDatabaseHas('ml_predictions', ['flock_id' => $flock->id, 'exploitation_id' => $farm->id, 'risk_level' => 'high']);
    }

    public function test_prediction_with_missing_measures_reports_them(): void
    {
        $this->fakeDjango(['missing_features' => ['avg_weight', 'feed_consumption']]);
        [$farm, $manager] = $this->farmWithUser('manager');
        $flock = $this->makeFlock($farm);
        $this->as($manager, $farm)->postJson('/api/ml/mortality/predict', ['flock_id' => $flock->id])->assertCreated()->assertJsonPath('missing_features', ['avg_weight', 'feed_consumption']);
        $this->assertNull($this->mlRequests[0]['avg_weight']);
    }

    public function test_prediction_refused_for_other_farm_empty_flock_and_when_django_down(): void
    {
        $this->fakeDjango();
        [$farmA, $userA] = $this->farmWithUser('manager', 'A');
        [$farmB, $userB] = $this->farmWithUser('manager', 'B');
        $flockA = $this->makeFlock($farmA);
        $this->as($userB, $farmB)->postJson('/api/ml/mortality/predict', ['flock_id' => $flockA->id])->assertStatus(422);   // isolation
        $this->as($userA, $farmA)->getJson("/api/ml/predictions")->assertJsonCount(0, 'data');
        $flockA->update(['current_count' => 0]);
        $this->as($userA, $farmA)->postJson('/api/ml/mortality/predict', ['flock_id' => $flockA->id])->assertStatus(422);
        $flockA->update(['current_count' => 10]);
        $this->djangoDown();
        $this->as($userA, $farmA)->postJson('/api/ml/mortality/predict', ['flock_id' => $flockA->id])->assertStatus(503);
        $this->assertDatabaseCount('ml_predictions', 0);                                  // aucune fausse prédiction enregistrée
        $this->as($userA, $farmA)->getJson('/api/ml/model/status')->assertOk()->assertJsonPath('data.available', false);   // l'écran peut afficher « indisponible »
    }

    public function test_history_summary_isolation_and_observed_result(): void
    {
        $this->fakeDjango();
        [$farmA, $userA] = $this->farmWithUser('manager', 'A');
        [$farmB, $userB] = $this->farmWithUser('manager', 'B');
        $flock = $this->makeFlock($farmA);
        $old = MlPrediction::create(['exploitation_id' => $farmA->id, 'flock_id' => $flock->id, 'risk_probability' => 0.4, 'risk_level' => 'medium', 'model_version' => '1.0.0',
            'horizon_days' => 7, 'prediction_date' => now()->subDays(9)->toDateString(), 'features' => []]);
        MortalityRecord::create(['flock_id' => $flock->id, 'recorded_at' => now()->subDays(6)->toDateString(), 'quantity' => 1]);    // un décès dans l'horizon
        $this->as($userA, $farmA)->postJson('/api/ml/mortality/predict', ['flock_id' => $flock->id])->assertCreated();
        $list = $this->as($userA, $farmA)->getJson('/api/ml/predictions')->assertOk();
        $list->assertJsonCount(2, 'data');
        $this->assertTrue($old->fresh()->observed_result);                               // résultat réel renseigné après 7 jours
        $this->as($userA, $farmA)->getJson('/api/ml/predictions?risk_level=high')->assertJsonCount(1, 'data');
        $this->as($userA, $farmA)->getJson('/api/ml/summary')->assertJsonPath('data.flocks_analyzed', 1)->assertJsonPath('data.high_risk', 1);
        $this->as($userB, $farmB)->getJson('/api/ml/predictions')->assertJsonCount(0, 'data');
        $this->as($userB, $farmB)->getJson("/api/ml/predictions/{$old->id}")->assertNotFound();
    }

    public function test_daily_metrics_one_per_day_and_isolated(): void
    {
        [$farm, $agent] = $this->farmWithUser('agent');
        $flock = $this->makeFlock($farm);
        $body = ['flock_id' => $flock->id, 'recorded_at' => now()->toDateString(), 'feed_consumption_kg' => 12, 'water_consumption_l' => 25];
        $this->as($agent, $farm)->postJson('/api/daily-metrics', $body)->assertCreated();
        $this->as($agent, $farm)->postJson('/api/daily-metrics', $body)->assertStatus(422)->assertJsonValidationErrors('recorded_at');
        [$farmB, $userB] = $this->farmWithUser('manager', 'B');
        $this->as($userB, $farmB)->postJson('/api/daily-metrics', $body)->assertStatus(422);
        $this->as($userB, $farmB)->getJson('/api/daily-metrics')->assertJsonCount(0, 'data');
    }
}
