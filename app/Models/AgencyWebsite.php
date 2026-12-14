<?php

namespace App\Models;

use App\Enums\WebsiteTemplate;
use Carbon\CarbonInterface;
use Database\Factories\AgencyWebsiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agency's public website, served at /{address} and on its custom domain.
 *
 * @property int $id
 * @property int $workspace_id
 * @property WebsiteTemplate $template
 * @property string $font
 * @property array<string, mixed>|null $content
 * @property CarbonInterface|null $published_at
 * @property-read Workspace $workspace
 */
class AgencyWebsite extends Model
{
    /** @use HasFactory<AgencyWebsiteFactory> */
    use HasFactory;

    public const FONTS = ['sans', 'serif', 'rounded'];

    protected $fillable = ['template', 'font', 'content'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template' => WebsiteTemplate::class,
            'content' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}
