<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One workspace's calling preferences and any plan limits an admin set for it.
 *
 * @property int $id
 * @property int $workspace_id
 * @property bool $kill_switch
 * @property bool $recording_enabled
 * @property bool|null $unlimited
 * @property int|null $max_numbers
 */
class VoiceSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kill_switch' => 'boolean',
            'recording_enabled' => 'boolean',
            'unlimited' => 'boolean',
        ];
    }
}
