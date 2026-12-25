<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Warns the owner about a sensitive change, so they can react if it was not them. */
class AccountAlert extends Notification
{
    public function __construct(private string $prenom, private string $subject, private string $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->greeting(__('Bonjour :prenom,', ['prenom' => $this->prenom]))
            ->line($this->message)
            ->line(__('Si c’était vous, vous n’avez rien à faire.'))
            ->line(__('Sinon, changez tout de suite votre mot de passe depuis « Mot de passe oublié » et prévenez l’administration.'))
            ->salutation(config('app.name'));
    }
}
