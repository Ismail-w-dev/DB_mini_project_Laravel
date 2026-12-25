<?php

namespace App\Notifications;

use App\Support\EmailChange;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the new address: the change only happens once its owner opens the link. */
class ConfirmNewEmail extends Notification
{
    public function __construct(private string $prenom, private string $token) {}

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
            ->subject(__('Confirmez votre nouvelle adresse e-mail'))
            ->greeting(__('Bonjour :prenom,', ['prenom' => $this->prenom]))
            ->line(__('Confirmez cette adresse pour qu’elle remplace l’ancienne sur votre compte.'))
            ->action(__('Confirmer ma nouvelle adresse'), config('app.frontend_url').'/changer-email/'.$this->token)
            ->line(__('Ce lien expire dans :minutes minutes. Vous devrez être connecté à votre compte.', ['minutes' => EmailChange::MINUTES]))
            ->line(__('Si vous n’avez rien demandé, ignorez cet e-mail.'))
            ->salutation(config('app.name'));
    }
}
