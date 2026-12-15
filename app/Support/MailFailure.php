<?php

namespace App\Support;

use Throwable;

/**
 * Says why an email did not go out, so the sender is not told to check an
 * address when it is our own mail setup that is refusing it.
 */
class MailFailure
{
    public static function message(Throwable $exception): string
    {
        return preg_match('/not verified|api key|only send testing emails|authenticat|unauthorized/i', $exception->getMessage()) === 1
            ? __('Email sending is not set up correctly, so nothing was sent. The address is not the problem. Ask your administrator to check the email settings.')
            : __('The email could not be sent. Please check the address and try again.');
    }
}
