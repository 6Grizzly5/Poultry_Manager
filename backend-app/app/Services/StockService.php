<?php
namespace App\Services;

use App\Events\StockLow;
use App\Models\Alert;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Seul point d'entrée pour modifier un stock : transaction + verrou + interdiction du stock négatif. */
class StockService
{
    public function move(Input $input, string $type, float $quantity, ?User $user = null, ?int $flockId = null, ?string $reference = null, ?string $notes = null): StockMovement
    {
        [$movement, $stock] = DB::transaction(function () use ($input, $type, $quantity, $user, $flockId, $reference, $notes) {
            $stock = Input::whereKey($input->id)->lockForUpdate()->firstOrFail();
            $delta = match ($type) {
                'entry', 'initial' => abs($quantity),
                'exit', 'consumption' => -abs($quantity),
                'adjustment' => $quantity, // ajustement signé : + ou -
                default => throw new InvalidArgumentException("Type de mouvement inconnu : $type"),
            };
            $new = round($stock->current_quantity + $delta, 3);
            if ($new < 0) {
                throw ValidationException::withMessages(['quantity' => [sprintf('Stock insuffisant : %s %s disponible(s).', round($stock->current_quantity, 3), $stock->unit)]]);
            }
            $stock->forceFill(['current_quantity' => $new])->save();
            $movement = StockMovement::create([
                'input_id' => $stock->id, 'flock_id' => $flockId, 'user_id' => $user?->id,
                'movement_type' => $type === 'initial' ? 'entry' : $type,
                'quantity' => $type === 'adjustment' ? $quantity : abs($quantity),
                'reference' => $type === 'initial' ? ($reference ?? 'stock_initial') : $reference, 'notes' => $notes,
            ]);
            return [$movement, $stock];
        });
        $this->syncAlert($stock);
        DashboardService::forget($stock->exploitation_id);
        return $movement;
    }

    /** Stock sous le seuil : événement (alerte + notification). Stock reconstitué : l'alerte est résolue. */
    private function syncAlert(Input $stock): void
    {
        if ($stock->current_quantity <= $stock->minimum_quantity) {
            event(new StockLow($stock));
        } else {
            Alert::where('exploitation_id', $stock->exploitation_id)->where('alert_type', 'stock_low:'.$stock->id)
                ->whereNull('resolved_at')->update(['resolved_at' => now()]);
        }
    }
}
