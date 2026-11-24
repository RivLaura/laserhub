<?php

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Http\Responses\EmailVerificationNotificationSentResponse as FortifyVerificationNotificationSentResponse;
use Symfony\Component\HttpFoundation\Response;

class VerificationNotificationSentResponse extends FortifyVerificationNotificationSentResponse
{
    public function toResponse($request): Response
    {
        if (! $request->attributes->get(User::VERIFICATION_MAIL_FAILED)) {
            return parent::toResponse($request);
        }

        return $request->wantsJson()
            ? response()->json(['verification_email_sent' => false], 503)
            : back()->with('status', User::VERIFICATION_MAIL_FAILED);
    }
}
