<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
/** Notification stockée en base, envoyée via la file d'attente (php artisan queue:work). */
class FarmNotification extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public string $title, public string $message, public array $meta = []) {}
    public function via(object $notifiable): array { return ['database']; }
    public function toArray(object $notifiable): array { return ['title' => $this->title, 'message' => $this->message] + $this->meta; }
}
