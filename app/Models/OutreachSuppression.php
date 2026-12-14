<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An email address the agency must not send outreach to (it unsubscribed).
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $email
 * @property string $reason
 */
class OutreachSuppression extends Model
{
    public const REASONS = ['unsubscribed', 'bounced', 'complained', 'manual'];

    protected $fillable = ['workspace_id', 'email', 'reason'];

    /**
     * Whether the workspace may not email this address.
     */
    public static function blocks(int $workspaceId, ?string $email): bool
    {
        return $email !== null && $email !== ''
            && static::where('workspace_id', $workspaceId)->where('email', mb_strtolower(trim($email)))->exists();
    }
}
