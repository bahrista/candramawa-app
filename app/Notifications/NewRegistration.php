<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells Superadmins that someone registered and is waiting for approval. */
class NewRegistration extends Notification
{
    public function __construct(public User $registrant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New registration waiting for approval')
            ->line("{$this->registrant->name} ({$this->registrant->username}) registered and is waiting for approval.")
            ->action('Review registrations', route('users.index'));
    }
}
