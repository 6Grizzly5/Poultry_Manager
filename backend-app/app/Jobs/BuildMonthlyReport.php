<?php
namespace App\Jobs;

use App\Models\Flock;
use App\Models\MortalityRecord;
use App\Models\ProductionRecord;
use App\Services\FinanceService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** Rapport mensuel calculé en différé, puis déposé en cache 24 h (lu via GET /api/reports/monthly). */
class BuildMonthlyReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;
    public function __construct(public int $farmId, public string $month) {}

    public static function key(int $farmId, string $month): string { return "report:$farmId:$month"; }

    public function handle(FinanceService $finance): void
    {
        $from = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $flocks = Flock::where('exploitation_id', $this->farmId)->select('id');
        $range = [$from->toDateString(), $to->toDateString()];
        Cache::put(self::key($this->farmId, $this->month), [
            'month' => $this->month, 'generated_at' => now()->toIso8601String(),
            'finance' => $finance->summary($this->farmId, ...$range),
            'production' => ProductionRecord::whereIn('flock_id', $flocks)->whereBetween('recorded_at', $range)->selectRaw('product_type, SUM(quantity) as total, SUM(rejected_quantity) as rejected')->groupBy('product_type')->get(),
            'mortality_total' => (int) MortalityRecord::whereIn('flock_id', $flocks)->whereBetween('recorded_at', $range)->sum('quantity'),
        ], now()->addDay());
    }
}
