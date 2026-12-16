<?php
namespace App\Services;

use App\Models\{Flock, FlockDailyMetric, MortalityRecord, StockMovement, TechnicalActivity, WeightRecord};
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Construit, à partir des tables EXISTANTES, les variables du modèle de mortalité pour un lot à une date donnée.
 * Seules les informations connues à cette date servent (jamais l'avenir). Unités : voir ml_api/ml/schema.py.
 */
class FlockFeatureService
{
    private const HEALTH_WORDS = ['vaccin', 'traitement', 'soin', 'médic', 'medic', 'antibio'];

    public function build(Flock $flock, CarbonInterface $asOf): array
    {
        if ($flock->current_count < 1) {
            throw ValidationException::withMessages(['flock_id' => ["Ce lot n'a plus d'effectif : aucune analyse possible."]]);
        }
        $day = $asOf->toDateString();
        $since = fn (int $days) => $asOf->copy()->subDays($days - 1)->toDateString();
        $dead = fn (int $days) => (int) MortalityRecord::where('flock_id', $flock->id)->whereBetween('recorded_at', [$since($days), $day])->sum('quantity');
        $m7 = min($dead(7), $flock->initial_count);
        $weight = WeightRecord::where('flock_id', $flock->id)->where('recorded_at', '<=', $day)->orderByDesc('recorded_at')->first();

        $metrics = FlockDailyMetric::where('flock_id', $flock->id)->whereBetween('recorded_at', [$since(7), $day])->get();
        $feedKg = $metrics->whereNotNull('feed_consumption_kg')->avg('feed_consumption_kg') ?? $this->feedFromStock($flock, $since(7), $day);
        $waterL = $metrics->whereNotNull('water_consumption_l')->avg('water_consumption_l');
        $perBird = fn (?float $total, int $factor) => $total === null ? null : round($total * $factor / $flock->current_count, 1);

        return [
            'age_days' => max(0, (int) $flock->entry_date->diffInDays($asOf)),
            'initial_count' => $flock->initial_count,
            'current_count' => $flock->current_count,
            'mortality_last_3d' => min($dead(3), $m7),
            'mortality_last_7d' => $m7,
            'avg_weight' => $weight?->average_weight_kg,
            'feed_consumption' => $perBird($feedKg, 1000),     // g / oiseau / jour
            'water_consumption' => $perBird($waterL, 1000),    // mL / oiseau / jour
            'recent_health_activity' => (int) TechnicalActivity::where('flock_id', $flock->id)->whereBetween('performed_at', [$since(7).' 00:00:00', $day.' 23:59:59'])
                ->where(function ($q) { foreach (self::HEALTH_WORDS as $w) $q->orWhere('activity_type', 'like', "%$w%"); })->exists(),
        ];
    }

    /** À défaut de relevé quotidien : consommations d'aliment (en kg) enregistrées sur ce lot dans le registre des stocks, moyennées par jour. */
    private function feedFromStock(Flock $flock, string $from, string $to): ?float
    {
        $moves = StockMovement::where('flock_id', $flock->id)->where('movement_type', 'consumption')
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->whereHas('input', fn ($q) => $q->where('category', 'feed')->where('unit', 'kg'))->sum('quantity');
        return $moves > 0 ? $moves / 7 : null;
    }
}
