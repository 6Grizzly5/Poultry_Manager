<?php
namespace App\Listeners;
use App\Events\CampaignCreated;
use App\Models\Exploitation;
use App\Notifications\FarmNotification;
use Illuminate\Support\Facades\Notification;
class NotifyCampaignCreated
{
    public function handle(CampaignCreated $event): void
    {
        $c = $event->campaign;
        Notification::send(Exploitation::findOrFail($c->exploitation_id)->managers(),
            new FarmNotification('Nouveau cycle : '.$c->name, 'Début le '.$c->start_date->format('d/m/Y').'.', ['type' => 'campaign_created', 'campaign_id' => $c->id]));
    }
}
