<?php
namespace App\Services;

use App\Exceptions\ServiceUnavailableException;

/** Appels vers le module ML de Django. Laravel envoie des caractéristiques, Django renvoie probabilité + niveau + version du modèle. */
class MLService
{
    private DjangoClient $client;

    public function __construct()
    {
        $this->client = new DjangoClient("d'analyse");
    }

    public function predict(array $features): array
    {
        return $this->client->json('POST', '/v1/ml/mortality/predict/', $features);
    }

    /** Jamais d'exception : l'écran d'analyse doit pouvoir afficher « modèle indisponible » plutôt que planter. */
    public function status(): array
    {
        try {
            return $this->client->json('GET', '/v1/ml/model/status/')['model'];
        } catch (ServiceUnavailableException $e) {
            return ['trained' => false, 'available' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        }
    }

    public function metrics(): array
    {
        return $this->client->json('GET', '/v1/ml/model/metrics/')['metrics'];
    }
}
