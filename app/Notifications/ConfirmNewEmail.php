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
            ->subject('Confirmez votre nouvelle adresse e-mail')
            ->greeting("Bonjour {$this->prenom},")
            ->line('Confirmez cette adresse pour qu’elle remplace l’ancienne sur votre compte.')
            ->action('Confirmer ma nouvelle adresse', config('app.frontend_url').'/changer-email/'.$this->token)
            ->line('Ce lien expire dans '.EmailChange::MINUTES.' minutes. Vous devrez être connecté à votre compte.')
            ->line('Si vous n’avez rien demandé, ignorez cet e-mail.')
            ->salutation(config('app.name'));
    }
}
