<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Workspaces per user
    |--------------------------------------------------------------------------
    |
    | Each workspace is an independent agency with its own tours, media,
    | team, branding and plan. This caps how many a single user can own
    | (workspaces they were invited to don't count).
    |
    */

    'max_owned' => (int) env('WORKSPACES_MAX_OWNED', 10),

];
