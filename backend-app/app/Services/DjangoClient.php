<?php
namespace App\Services;

use App\Exceptions\ServiceUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Client HTTP commun vers le microservice Django : jeton interne, délai d'attente, erreurs normalisées. Ne journalise jamais les données. */
class DjangoClient
{
    public function __construct(private string $label) {}

    public function request(string $method, string $path, array $body = []): Response
    {
        $token = (string) config('services.crypto.token');
        if ($token === '') {
            throw new ServiceUnavailableException("Le service {$this->label} n'est pas configuré (CRYPTO_SERVICE_TOKEN manquant).", 'not_configured');
        }
        try {
            $http = Http::baseUrl(rtrim((string) config('services.crypto.url'), '/'))->acceptJson()->asJson()
                ->withHeader('X-Service-Token', $token)->timeout((int) config('services.crypto.timeout', 8));
            return $method === 'GET' ? $http->get($path) : $http->post($path, $body);
        } catch (ConnectionException $e) {
            Log::error('django_unreachable', ['service' => $this->label, 'path' => $path]);
            throw new ServiceUnavailableException("Le service {$this->label} est indisponible. Réessayez dans un instant.", 'service_unreachable', $e);
        }
    }

    /** Réponse JSON d'un appel réussi ; sinon exception contrôlée (sans jamais exposer le contenu envoyé). */
    public function json(string $method, string $path, array $body = []): array
    {
        $response = $this->request($method, $path, $body);
        if ($response->successful()) {
            return (array) $response->json();
        }
        $error = (array) $response->json('error', []);
        Log::error('django_error', ['service' => $this->label, 'path' => $path, 'status' => $response->status(), 'code' => $error['code'] ?? null]);
        $reason = $error['details']['reason'] ?? ($error['code'] ?? 'service_error');
        throw new ServiceUnavailableException($error['message'] ?? "Le service {$this->label} a refusé la demande.", (string) $reason);
    }
}
