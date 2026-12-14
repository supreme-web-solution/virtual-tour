<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Operating currencies
    |--------------------------------------------------------------------------
    |
    | Currencies an agency can price its services in (ISO 4217 codes).
    |
    */

    'currencies' => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NGN', 'GHS', 'KES', 'ZAR', 'AED', 'INR', 'NZD', 'SGD'],

    /*
    |--------------------------------------------------------------------------
    | Outreach
    |--------------------------------------------------------------------------
    |
    | One-off sales emails sent from the platform domain under the agency's
    | name. The daily cap protects the shared sending reputation.
    |
    */

    'outreach' => [
        'daily_email_limit' => (int) env('OUTREACH_DAILY_EMAIL_LIMIT', 50),
    ],

];
