<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ActivateAccount extends Notification
{
    public function __construct(private string $prenom, public readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Activez votre compte étudiant'))
            ->greeting(__('Bonjour :prenom,', ['prenom' => $this->prenom]))
            ->line(__('Votre compte ENSET Mohammedia est prêt. Il ne reste qu’à choisir votre mot de passe.'))
            ->action(__('Activer mon compte'), $this->url)
            ->line(__('Ce lien expire dans :minutes minutes.', ['minutes' => config('auth.verification.expire', 60)]))
            ->line(__('Si vous n’avez rien demandé, ignorez cet e-mail.'))
            ->salutation(config('app.name'));
    }
}
