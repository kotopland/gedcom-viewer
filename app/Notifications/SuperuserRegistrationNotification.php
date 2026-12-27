<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SuperuserRegistrationNotification extends Notification
{
    use Queueable;

    public function __construct(public User $newUser) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New User Pending Verification: :name', ['name' => $this->newUser->name]))
            ->greeting(__('Hello Superuser,'))
            ->line(__('A new user has registered on the platform and is waiting for your verification.'))
            ->line(__('Name: :name', ['name' => $this->newUser->name]))
            ->line(__('Email: :email', ['email' => $this->newUser->email]))
            ->action(__('Review User in Admin Panel'), url('/admin/users'))
            ->line(__('Thank you!'));
    }
}
