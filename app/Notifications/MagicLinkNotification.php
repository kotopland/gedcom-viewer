<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MagicLinkNotification extends Notification
{
    use Queueable;

    public string $url;

    /**
     * Create a new notification instance.
     */
    public function __construct(string $url)
    {
        $this->url = $url;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $name = ($notifiable instanceof User) ? $notifiable->name : __('there');

        return (new MailMessage)
            ->subject((string) config('app.name', __('Family Archive')))
            ->greeting(__('Hello :name!', ['name' => $name]))
            ->line(__('You can access the Family Genealogy Archive by clicking the button below'))
            ->action(__('Access Family Archive'), $this->url)
            ->line(__('This login link will expire in 15 minutes for your security.'))
            ->line(__('If you did not request this, no further action is required.'));
    }
}
