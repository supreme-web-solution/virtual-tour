<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One 360° photo being shot with a phone: its frames arrive one at a time and
 * are then stitched into a panorama in the media library.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int|null $user_id
 * @property int|null $media_asset_id
 * @property string $name
 * @property string $status
 * @property list<array{file: string, yaw: float, pitch: float, roll: float}>|null $frames
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Workspace $workspace
 * @property-read User|null $user
 * @property-read MediaAsset|null $asset
 */
class PanoramaCapture extends Model
{
    use HasPublicUlid;

    public const COLLECTING = 'collecting';

    public const STITCHING = 'stitching';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $fillable = ['name', 'status', 'frames', 'error'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['frames' => 'array'];
    }

    /** Folder on the local disk holding this capture's photos. */
    public function folder(): string
    {
        return "captures/{$this->ulid}";
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
