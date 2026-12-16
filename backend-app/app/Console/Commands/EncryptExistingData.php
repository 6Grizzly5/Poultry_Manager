<?php
namespace App\Console\Commands;

use App\Models\{Expense, Revenue, User};
use App\Services\CryptoService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/** Chiffre les valeurs qui existaient AVANT l'activation du chiffrement (données de démo, anciens enregistrements). Idempotent. */
class EncryptExistingData extends Command
{
    protected $signature = 'crypto:encrypt-existing {--dry-run : compter sans rien modifier}';
    protected $description = 'Chiffre les champs sensibles encore en clair (users.phone, expenses.description, revenues.description).';

    public function handle(CryptoService $crypto): int
    {
        $targets = [[User::class, 'phone'], [Expense::class, 'description'], [Revenue::class, 'description']];
        foreach ($targets as [$model, $field]) {
            $count = 0;
            /** @var Model $model */
            $model::whereNotNull($field)->where($field, '!=', '')->where($field, 'not like', 'gAAAA%')->chunkById(100, function ($rows) use ($crypto, $field, &$count) {
                foreach ($rows as $row) {
                    $count++;
                    if (! $this->option('dry-run')) {
                        $row->forceFill([$field => $crypto->encrypt($row->getRawOriginal($field))])->saveQuietly();
                    }
                }
            });
            $this->line(sprintf('%-28s %d valeur(s) %s', class_basename($model).'.'.$field, $count, $this->option('dry-run') ? 'à chiffrer' : 'chiffrée(s)'));
        }
        return self::SUCCESS;
    }
}
