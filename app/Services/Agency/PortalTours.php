<?php

namespace App\Services\Agency;

use App\Enums\ProjectStatus;
use App\Enums\TourVisibility;
use App\Models\Client;
use App\Models\Project;
use App\Models\VirtualTour;
use App\Services\Domains\PublicUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which tours a client may open from their portal: published tours of their
 * properties, and previews of work the agency has shared for review.
 */
class PortalTours
{
    public function __construct(protected PublicUrl $urls) {}

    /**
     * @return Collection<int, array{id: string, property_id: int, title: string, live: bool, url: string, embed_url: string|null}>
     */
    public function for(Client $client): Collection
    {
        $shared = $this->sharedPropertyIds($client);

        return $this->query($client)
            ->get()
            ->filter(fn (VirtualTour $tour): bool => $this->isLive($tour) || in_array($tour->property_id, $shared, true))
            ->map(function (VirtualTour $tour) use ($client): array {
                $live = $this->isLive($tour);
                $url = $live ? $this->urls->tour($tour) : route('portal.tour', [$client->portal_token, $tour]);

                return [
                    'id' => $tour->ulid,
                    'property_id' => (int) $tour->property_id,
                    'title' => $tour->title,
                    'live' => $live,
                    'url' => $url,
                    'embed_url' => $live ? $url.'?embed=1' : null,
                ];
            })
            ->values();
    }

    /**
     * The tour may be previewed: it belongs to the client and its work has
     * been shared.
     */
    public function canPreview(Client $client, VirtualTour $tour): bool
    {
        return $tour->workspace_id === $client->workspace_id
            && $this->query($client)->whereKey($tour->id)->exists()
            && ($this->isLive($tour) || in_array($tour->property_id, $this->sharedPropertyIds($client), true));
    }

    protected function isLive(VirtualTour $tour): bool
    {
        return $tour->isPublished() && $tour->visibility !== TourVisibility::Private;
    }

    /**
     * @return Builder<VirtualTour>
     */
    protected function query(Client $client): Builder
    {
        return VirtualTour::query()
            ->where('workspace_id', $client->workspace_id)
            ->whereHas('property', fn (Builder $query) => $query->where('client_id', $client->id))
            ->whereHas('scenes')
            ->latest();
    }

    /**
     * @return list<int>
     */
    protected function sharedPropertyIds(Client $client): array
    {
        $shared = array_values(array_filter(ProjectStatus::cases(), fn (ProjectStatus $status): bool => $status->isShared()));

        return array_values(Project::where('client_id', $client->id)
            ->whereIn('status', $shared)
            ->whereNotNull('property_id')
            ->pluck('property_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }
}
