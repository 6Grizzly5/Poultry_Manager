<?php
namespace App\Services;

use App\Exceptions\ServiceUnavailableException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Seul point de contact avec le chiffrement (Django/Fernet). Règle : si Django ne répond pas, on N'ÉCRIT JAMAIS en clair
 * (encrypt() lève une exception, la requête échoue en 503). En lecture, on peut dégrader proprement (voir revealModels).
 */
class CryptoService
{
    private DjangoClient $client;

    public function __construct()
    {
        $this->client = new DjangoClient('de chiffrement');
    }

    /** Un jeton Fernet commence toujours par « gAAAA » : permet de laisser passer les anciennes valeurs encore en clair. */
    public static function looksEncrypted(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'gAAAA');
    }

    public function encrypt(string $value): string
    {
        return (string) $this->client->json('POST', '/v1/crypto/encrypt/', ['value' => $value])['encrypted_value'];
    }

    /** null si la valeur est illisible (altérée, autre clé). Lève ServiceUnavailableException si Django est indisponible. */
    public function decrypt(string $encrypted): ?string
    {
        try {
            return (string) $this->client->json('POST', '/v1/crypto/decrypt/', ['encrypted_value' => $encrypted])['decrypted_value'];
        } catch (ServiceUnavailableException $e) {
            if ($e->reason === 'invalid_ciphertext') {
                Log::warning('crypto_unreadable_value');
                return null;
            }
            throw $e;
        }
    }

    /** Déchiffre plusieurs valeurs en un seul appel. Clés conservées ; null = illisible ; valeur non chiffrée = renvoyée telle quelle. */
    public function decryptMany(array $values): array
    {
        $out = $values;
        $todo = array_filter($values, fn ($v) => self::looksEncrypted($v));
        foreach (array_chunk($todo, 200, true) as $chunk) {
            $plain = $this->client->json('POST', '/v1/crypto/decrypt-batch/', ['items' => array_values($chunk)])['decrypted_values'];
            foreach (array_keys($chunk) as $i => $key) {
                $out[$key] = $plain[$i];
            }
        }
        return $out;
    }

    public function reveal(?string $value): ?string
    {
        return self::looksEncrypted($value) ? $this->decrypt($value) : $value;
    }

    /**
     * Remplace, EN MÉMOIRE SEULEMENT, les champs chiffrés des modèles par leur valeur claire pour la réponse JSON.
     * Retourne false si le service était indisponible (champs mis à null : lecture dégradée plutôt qu'erreur globale).
     */
    public function revealModels(Collection $models, array $fields): bool
    {
        $pending = [];
        foreach ($models as $i => $model) {
            foreach ($fields as $f) {
                if (self::looksEncrypted($model->getAttribute($f))) {
                    $pending["$i|$f"] = $model->getAttribute($f);
                }
            }
        }
        if (! $pending) {
            return true;
        }
        try {
            $plain = $this->decryptMany($pending);
            $ok = true;
        } catch (ServiceUnavailableException) {
            $plain = array_fill_keys(array_keys($pending), null);
            $ok = false;
        }
        foreach ($plain as $key => $value) {
            [$i, $f] = explode('|', $key, 2);
            $models[(int) $i]->setAttribute($f, $value);
        }
        return $ok;
    }
}
