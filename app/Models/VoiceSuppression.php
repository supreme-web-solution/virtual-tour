<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $phone_e164
 * @property string|null $reason
 * @property string|null $source
 * @property int|null $call_session_id
 */
class VoiceSuppression extends Model
{
    protected $guarded = [];
}
