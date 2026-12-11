<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ExceptionExpired extends Notification
{
    public function __construct(public readonly string $formTitle)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('form-marshal::messages.expiry_subject', ['form' => $this->formTitle]))
            ->line(__('form-marshal::messages.expiry_message', ['form' => $this->formTitle]));
    }
}
