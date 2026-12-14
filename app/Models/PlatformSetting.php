<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A value an administrator saved in the admin console, overriding the server's
 * own configuration. Secrets are stored encrypted.
 *
 * @property string $key
 * @property string $value
 */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value'];
}
