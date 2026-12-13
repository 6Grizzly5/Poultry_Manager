<?php
namespace App\Listeners;
use App\Events\StockLow;
use App\Models\Alert;
use App\Models\Exploitation;
use App\Notifications\FarmNotification;
use Illuminate\Support\Facades\Notification;
class CreateStockAlert
{
    public function handle(StockLow $event): void
    {
        $i = $event->input;
        $alert = Alert::firstOrCreate(
            ['exploitation_id' => $i->exploitation_id, 'alert_type' => 'stock_low:'.$i->id, 'resolved_at' => null],
            ['severity' => 'warning', 'title' => "Stock faible : {$i->name}", 'message' => "{$i->current_quantity} {$i->unit} restants, seuil minimum {$i->minimum_quantity} {$i->unit}"]
        );
        if ($alert->wasRecentlyCreated) { // une seule notification par épisode de stock bas
            Notification::send(Exploitation::findOrFail($i->exploitation_id)->managers(), new FarmNotification($alert->title, $alert->message, ['type' => 'stock_low', 'input_id' => $i->id]));
        }
    }
}
