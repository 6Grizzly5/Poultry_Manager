<?php
namespace Tests\Concerns;

use Illuminate\Support\Facades\Http;

/** Simule le microservice Django : « chiffrement » réversible reconnaissable (préfixe gAAAAA) + réponses ML configurables. */
trait FakesDjango
{
    protected array $mlRequests = [];

    protected function fakeDjango(array $ml = []): void
    {
        config(['services.crypto.url' => 'http://django.test', 'services.crypto.token' => 'tok']);
        $enc = fn (string $v) => 'gAAAAA'.base64_encode($v);
        $dec = fn (string $t) => base64_decode(substr($t, 6));
        Http::fake([
            'django.test/v1/crypto/encrypt/' => fn ($r) => Http::response(['success' => true, 'encrypted_value' => $enc($r['value'])]),
            'django.test/v1/crypto/decrypt/' => fn ($r) => Http::response(['success' => true, 'decrypted_value' => $dec($r['encrypted_value'])]),
            'django.test/v1/crypto/decrypt-batch/' => fn ($r) => Http::response(['success' => true, 'decrypted_values' => array_map($dec, $r['items']), 'failed_indexes' => []]),
            'django.test/v1/ml/mortality/predict/' => function ($r) use ($ml) {
                $this->mlRequests[] = $r->data();
                return Http::response($ml + ['success' => true, 'prediction' => ['risk_probability' => 0.72, 'risk_level' => 'high', 'horizon_days' => 7],
                    'model' => ['name' => 'mortality_random_forest', 'version' => '1.0.0', 'data_source' => 'synthetic'], 'missing_features' => []]);
            },
            'django.test/v1/ml/model/status/' => Http::response(['success' => true, 'model' => ['trained' => true, 'available' => true, 'version' => '1.0.0', 'data_source' => 'synthetic']]),
        ]);
    }

    protected function djangoDown(): void
    {
        config(['services.crypto.url' => 'http://django.test', 'services.crypto.token' => 'tok']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection refused'));
    }
}
