<?php

namespace App\Services\Agency\Discovery;

/**
 * Addresses scraped off a website are often not anyone's: error trackers,
 * page builder keys, template placeholders and image names.
 */
class ContactEmail
{
    public static function isReal(string $email): bool
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        [$name, $domain] = explode('@', strtolower($email), 2);

        return preg_match('/^[a-f0-9-]{20,}$/', $name) !== 1
            && preg_match('/(^|\.)(sentry\.io|sentry\.wixpress\.com|sentry-next\.wixpress\.com|wixpress\.com|example\.(com|org|net)|domain\.com|yourdomain\.com)$/', $domain) !== 1
            && preg_match('/\.(png|jpe?g|gif|webp|svg)$/', $domain) !== 1;
    }
}
