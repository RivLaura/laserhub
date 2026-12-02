<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AuthMailMessage
{
    public static function make(string $purpose, string $name, string $url, int $expiration): MailMessage
    {
        $content = trans("auth-mail.{$purpose}", locale: 'es');
        $common = trans('auth-mail.common', locale: 'es');

        return (new MailMessage)
            ->subject($content['subject'])
            ->action($content['action'], $url)
            ->view([
                'html' => 'mail.auth.transactional',
                'text' => 'mail.auth.transactional-text',
            ], [
                'content' => $content,
                'common' => $common,
                'greeting' => trans('auth-mail.common.greeting', ['name' => str_replace(["\r", "\n"], ' ', $name)], 'es'),
                'expiration' => trans('auth-mail.common.expiration', ['minutes' => $expiration], 'es'),
            ]);
    }
}
