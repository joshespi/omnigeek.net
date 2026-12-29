<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RemovalRequestReceived extends Notification implements ShouldQueue
{
    use Queueable;

    // Takes strings, not the RemovalRequest: the requester's details must never
    // reach the mail or the queued job payload.
    public function __construct(public string $kindLabel, public ?string $postTitle) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New removal request on '.config('app.name'))
            ->line('Kind: '.$this->kindLabel)
            ->line('Post: '.($this->postTitle ?? 'none linked'))
            ->action('Review requests', route('admin.removal-requests'));
    }
}
