<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Notifikasi database umum di dalam aplikasi (bukan WhatsApp/push). */
class FamilyEvent extends Notification
{
    public function __construct(
        public string $kind,
        public string $title,
        public string $message,
        public ?string $url = null,
        public array $extra = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return array_merge([
            'kind' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ], $this->extra);
    }
}
