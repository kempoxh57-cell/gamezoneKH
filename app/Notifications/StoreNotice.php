<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StoreNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $message, public string $link, public bool $email = false)
    {
        $this->afterCommit();
    }

    public function via($notifiable): array
    {
        return $this->email ? ['database', 'mail'] : ['database'];
    }

    public function shouldSend($notifiable, string $channel): bool
    {
        return ! $notifiable->trashed();
    }

    public function toArray($notifiable): array
    {
        return ['text' => $this->message, 'link' => $this->link];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)->subject('GameZone KH · Order update')->line($this->message)->action('View your order', url($this->link));
    }
}
