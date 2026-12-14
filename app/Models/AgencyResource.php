<?php

namespace App\Models;

use Database\Factories\AgencyResourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A guide, script or template the platform offers to every agency.
 *
 * @property int $id
 * @property string $category
 * @property string $title
 * @property string|null $summary
 * @property string $body
 * @property int $position
 * @property bool $is_published
 */
class AgencyResource extends Model
{
    /** @use HasFactory<AgencyResourceFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const CATEGORIES = ['guide' => 'Guides', 'script' => 'Sales scripts', 'template' => 'Templates'];

    protected $fillable = ['category', 'title', 'summary', 'body', 'position', 'is_published'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
