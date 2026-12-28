<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class WalletFrozen extends Notification
{
    public function __construct(public User $member) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'wallet_frozen',
            'title' => 'Dompet dibekukan darurat',
            'message' => "{$this->member->name} membekukan dompetnya. "
                . 'Hubungi beliau untuk memastikan keadaannya, lalu buka '
                . 'bekukan dari Guardian View bila sudah aman.',
            'member_id' => $this->member->id,
            'url' => route('orang-tua.guardian-view'),
        ];
    }
}
