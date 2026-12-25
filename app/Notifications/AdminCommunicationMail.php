<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Institutional email sent by the ENSET Administration, always paired with an in-app message.
 */
class AdminCommunicationMail extends Notification
{
    public function __construct(
        private string $recipientFirstName,
        private string $senderName,
        private string $category,
        private string $subject,
        private string $body,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $prefix = match ($this->category) {
            'officiel' => '['.__('Officiel').'] ',
            'important' => '['.__('Important').'] ',
            'avertissement' => '['.__('Avertissement').'] ',
            default => '',
        };

        $mail = (new MailMessage)
            ->subject($prefix.$this->subject)
            ->greeting(__('Bonjour :prenom,', ['prenom' => $this->recipientFirstName]));

        $fromAddress = config('mail.from.address');
        if (is_string($fromAddress) && $fromAddress !== '') {
            $mail->from($fromAddress, $this->senderName);
        }

        // Split plain text paragraphs safely so newlines render cleanly without raw HTML/Markdown injection.
        foreach (preg_split('/\R{2,}/', trim($this->body)) ?: [] as $paragraph) {
            $safe = str_replace(['[', ']', '(', ')', '<', '>'], ['\[', '\]', '\(', '\)', '&lt;', '&gt;'], trim($paragraph));
            if ($safe !== '') {
                $mail->line($safe);
            }
        }

        return $mail
            ->action(__('Consulter dans ma messagerie'), config('app.frontend_url').'/messagerie')
            ->line(__('Ce message officiel a également été déposé dans votre messagerie interne sur la plateforme.'))
            ->salutation($this->senderName);
    }
}
