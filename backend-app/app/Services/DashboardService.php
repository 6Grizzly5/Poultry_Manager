<?php
namespace App\Services;

use App\Models\Alert;
use App\Models\Flock;
use App\Models\Input;
use App\Models\ProductionRecord;
use Illuminate\Support\Facades\Cache;

/** Indicateurs du tableau de bord, mis en cache par exploitation (jamais partagés entre fermes). */
class DashboardService
{
    public const TTL = 60;

    public static function key(int $farmId): string { return "dashboard:$farmId"; }
    public static function forget(int $farmId): void { Cache::forget(self::key($farmId)); }

    public function summary(int $farmId): array
    {
        return Cache::remember(self::key($farmId), self::TTL, fn () => $this->compute($farmId));
    }

    private function compute(int $farmId): array
    {
        $active = Flock::where('exploitation_id', $farmId)->where('status', 'active');
        $alive = (int) (clone $active)->sum('current_count');
        $initial = (int) (clone $active)->sum('initial_count');

        // Œufs : total par jour sur les 14 derniers jours relevés.
        $perDay = ProductionRecord::whereIn('flock_id', Flock::where('exploitation_id', $farmId)->select('id'))
            ->where('product_type', 'eggs')->selectRaw('recorded_at as d, SUM(quantity) as q')
            ->groupBy('recorded_at')->orderByDesc('recorded_at')->limit(14)->pluck('q', 'd')->reverse();
        $today = (float) ($perDay->last() ?? 0);
        $previous = $perDay->slice(0, -1)->take(-7);
        $trend = $previous->count() && $previous->avg() > 0 ? round(($today / $previous->avg() - 1) * 100, 1) : null;

        $feed = (float) Input::where('exploitation_id', $farmId)->where('category', 'feed')->sum('current_quantity');
        $lowCount = Input::where('exploitation_id', $farmId)->whereColumn('current_quantity', '<=', 'minimum_quantity')->count();
        $balance = (new FinanceService)->balanceForMonth($farmId);

        return [
            'stats' => [
                ['label' => 'Animaux vivants', 'value' => (string) $alive, 'note' => "sur $initial au départ", 'icon' => 'feather', 'up' => true],
                ['label' => "Production d'œufs", 'value' => (string) round($today), 'suffix' => ' œufs', 'note' => $trend === null ? 'dernier relevé' : sprintf('%+.1f %% vs la semaine', $trend), 'icon' => 'egg', 'up' => ($trend ?? 0) >= 0],
                ['label' => 'Aliments en réserve', 'value' => (string) round($feed), 'suffix' => ' kg', 'note' => $lowCount ? "$lowCount produit(s) sous le seuil" : 'niveaux corrects', 'icon' => 'boxes', 'up' => $lowCount === 0],
                ['label' => 'Résultat du mois', 'value' => number_format($balance, 0, ',', ' '), 'suffix' => ' Ar', 'note' => 'recettes moins dépenses', 'icon' => 'wallet', 'up' => $balance >= 0],
            ],
            'flocks' => (clone $active)->with('productionUnit:id,name')->latest('id')->limit(6)->get()->map(function (Flock $f) {
                $days = (int) $f->entry_date->diffInDays(now());
                return [
                    'id' => $f->id, 'code' => $f->code, 'name' => $f->name, 'type' => $f->production_type === 'ponte' ? 'Ponte' : 'Chair',
                    'count' => $f->current_count, 'initial' => $f->initial_count, 'unit' => $f->productionUnit?->name ?? 'Unité non définie',
                    'age' => $f->production_type === 'ponte' ? 'Semaine '.(intdiv($days, 7) + 1) : 'Jour '.($days + 1),
                    'status' => $f->production_type === 'ponte' ? 'En production' : 'En croissance',
                ];
            })->values(),
            'alerts' => Alert::where('exploitation_id', $farmId)->whereNull('resolved_at')->latest('id')->limit(6)->get()
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'detail' => $a->message, 'severity' => $a->severity])->values(),
            'eggs_series' => $perDay->map(fn ($q) => (float) $q)->values(),
        ];
    }
}
