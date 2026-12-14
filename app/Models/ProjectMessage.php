<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message between the agency and the client about a project. The client
 * sees all of them; the agency's private notes live on the project.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property bool $from_client
 * @property string $author_name
 * @property string $kind comment, revision or approval
 * @property string $body
 * @property CarbonInterface|null $created_at
 */
class ProjectMessage extends Model
{
    protected $fillable = ['user_id', 'from_client', 'author_name', 'kind', 'body'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['from_client' => 'boolean'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return array{id: int, from_client: bool, author: string, kind: string, body: string, created_at: string|null}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'from_client' => $this->from_client,
            'author' => $this->author_name,
            'kind' => $this->kind,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
