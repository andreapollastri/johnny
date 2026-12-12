<?php

namespace App\Notifications;

use App\Notify\Alert;
use Illuminate\Notifications\Notification;

/**
 * One line in the bell of the panel.
 */
class PanelAlert extends Notification
{
    public function __construct(public Alert $alert) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->alert->toArray();
    }
}
