<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OneTimeCode extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $code, public string $purpose) {}

    public function via(object $n): array { return ['mail']; }

    public function toMail(object $n): MailMessage
    {
        return (new MailMessage)->subject(__("order.code.$this->purpose"))->line(__("order.code.$this->purpose").':')->line("**$this->code**")->line(__('order.code.expires'))->salutation('Khurana Plywood');
    }
}
