<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountAlreadyActive extends Notification
{
    public function __construct(private string $prenom) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Votre compte est déjà actif'))
            ->greeting(__('Bonjour :prenom,', ['prenom' => $this->prenom]))
            ->line(__('Une activation a été demandée, mais votre compte existe déjà.'))
            ->action(__('Se connecter'), config('app.frontend_url').'/connexion')
            ->line(__('Mot de passe perdu ? Utilisez « Mot de passe oublié » sur la page de connexion.'))
            ->line(__('Si vous n’avez rien demandé, ignorez cet e-mail.'))
            ->salutation(config('app.name'));
    }
}
