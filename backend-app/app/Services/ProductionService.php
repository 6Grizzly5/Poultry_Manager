<?php
namespace App\Services;

use App\Models\Flock;
use App\Models\MortalityRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Effectif d'un lot : `current_count` ne bouge que dans une transaction qui trace aussi la mortalité. */
class ProductionService
{
    public function recordMortality(array $data): MortalityRecord
    {
        return DB::transaction(function () use ($data) {
            $flock = Flock::whereKey($data['flock_id'])->lockForUpdate()->firstOrFail();
            if ($data['quantity'] > $flock->current_count) {
                throw ValidationException::withMessages(['quantity' => ["La mortalité dépasse l'effectif actuel ({$flock->current_count})."]]);
            }
            $flock->decrement('current_count', (int) $data['quantity']);
            return MortalityRecord::create($data);
        });
    }

    public function cancelMortality(MortalityRecord $record): void
    {
        DB::transaction(function () use ($record) {
            Flock::whereKey($record->flock_id)->lockForUpdate()->first()?->increment('current_count', $record->quantity);
            $record->delete();
        });
    }
}
