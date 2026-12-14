<?php

namespace App\Enums;

/**
 * Agency mode unlocks the Agency Hub; creator mode is the plain tour maker.
 */
enum WorkspaceMode: string
{
    case Agency = 'agency';
    case Creator = 'creator';
}
