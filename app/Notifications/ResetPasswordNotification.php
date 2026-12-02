<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function __construct(#[\SensitiveParameter] string $token, private readonly string $name)
    {
        parent::__construct($token);
    }

    protected function buildMailMessage($url): MailMessage
    {
        $broker = config('fortify.passwords');

        return AuthMailMessage::make('reset', $this->name, $url, config("auth.passwords.{$broker}.expire", 60));
    }
}
