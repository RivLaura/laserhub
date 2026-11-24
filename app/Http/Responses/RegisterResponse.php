<?php

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Http\Responses\RegisterResponse as FortifyRegisterResponse;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse extends FortifyRegisterResponse
{
    public function toResponse($request): Response
    {
        if (! $request->attributes->get(User::VERIFICATION_MAIL_FAILED)) {
            return parent::toResponse($request);
        }

        return $request->wantsJson()
            ? response()->json(['verification_email_sent' => false], 201)
            : redirect()->route('verification.notice')->with('status', User::VERIFICATION_MAIL_FAILED);
    }
}
