<?php

namespace App\Services\Voice;

use App\Enums\ProspectStage;
use App\Models\Prospect;
use App\Models\VoiceContact;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which prospects can be rung, how they are listed in the picker, and how they
 * become call contacts. Only prospects with a usable phone number are callable.
 */
class VoiceProspectSource
{
    public const MAX_PER_ADD = 2000;

    public const PEOPLE_PER_PAGE = 50;

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Prospect>
     */
    public function query(Workspace $workspace, array $filters = []): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Prospect::query()
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('phone_e164')
            ->when(
                $filters['stage'] ?? null,
                fn (Builder $q, $stage) => $q->where('stage', $stage),
                // Closed deals are left alone unless asked for by stage.
                fn (Builder $q) => $q->whereNotIn('stage', [ProspectStage::Won->value, ProspectStage::Lost->value]),
            )
            ->when($filters['no_email'] ?? false, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('email')->orWhere('email', '')))
            ->when($filters['not_called'] ?? false, fn (Builder $q) => $q->whereNotIn('id', $this->calledProspectIds($workspace)))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{people: list<array<string, mixed>>, next: int|null, total: int}
     */
    public function people(Workspace $workspace, array $filters, int $page = 1): array
    {
        $rows = $this->query($workspace, $filters)
            ->orderByDesc('id')
            ->offset((max(1, $page) - 1) * self::PEOPLE_PER_PAGE)
            ->limit(self::PEOPLE_PER_PAGE + 1)
            ->get();

        $shown = $rows->take(self::PEOPLE_PER_PAGE);
        $blocked = VoiceContact::query()->where('workspace_id', $workspace->id)->where('do_not_call', true)
            ->whereIn('phone_e164', $shown->pluck('phone_e164'))->pluck('phone_e164')->flip();

        return [
            'people' => array_values($shown->map(fn (Prospect $prospect) => $this->present($prospect) + [
                'blocked' => $blocked->has($prospect->phone_e164),
            ])->all()),
            'next' => $rows->count() > self::PEOPLE_PER_PAGE ? max(1, $page) + 1 : null,
            'total' => $this->query($workspace, $filters)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function present(Prospect $prospect): array
    {
        return [
            'id' => $prospect->id,
            'name' => $prospect->name,
            'category' => $prospect->category,
            'city' => $prospect->city,
            'number' => $prospect->phone_e164,
            'has_email' => filled($prospect->email),
            'status' => $prospect->stage->label(),
        ];
    }

    /**
     * Placeholder kept for the picker: prospects are not tied to one search.
     *
     * @return list<array{id: string, name: string, ready: int}>
     */
    public function searches(Workspace $workspace): array
    {
        return [];
    }

    /** @return array{callable: int, no_email: int, bad_number: int} */
    public function counts(Workspace $workspace): array
    {
        return [
            'callable' => $this->query($workspace)->count(),
            'no_email' => $this->query($workspace, ['no_email' => true])->count(),
            'bad_number' => $this->badNumberCount($workspace),
        ];
    }

    public function badNumberCount(Workspace $workspace): int
    {
        return Prospect::query()
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNull('phone_e164')
            ->count();
    }

    /**
     * @param  array<string, mixed>  $selection
     * @return list<int>
     */
    public function selected(Workspace $workspace, array $selection): array
    {
        $query = ($selection['select_all'] ?? false)
            ? $this->query($workspace, $selection['filters'] ?? [])->whereNotIn('id', $selection['excluded_ids'] ?? [])
            // Ticked by hand: any of this workspace's prospects with a number, whatever their stage.
            : Prospect::query()->where('workspace_id', $workspace->id)->whereNotNull('phone_e164')->whereIn('id', $selection['prospect_ids'] ?? []);

        return array_values($query->orderBy('id')->limit(self::MAX_PER_ADD + 1)->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Make sure each prospect has a call contact; returns the contact ids.
     *
     * @param  list<int>  $prospectIds
     * @return list<int>
     */
    public function contactsFor(Workspace $workspace, array $prospectIds): array
    {
        $ids = [];

        foreach (array_chunk($prospectIds, 500) as $chunk) {
            $prospects = Prospect::query()->where('workspace_id', $workspace->id)->whereNotNull('phone_e164')
                ->whereIn('id', $chunk)->orderBy('id')->get(['id', 'name', 'phone_e164']);

            foreach ($prospects as $prospect) {
                $contact = VoiceContact::query()->firstOrNew(['workspace_id' => $workspace->id, 'phone_e164' => $prospect->phone_e164]);

                if (! $contact->prospect_id) {
                    $contact->prospect_id = $prospect->id;
                }

                $contact->name = $contact->prospect_id === $prospect->id ? $prospect->name : $contact->name;
                $contact->save();
                $ids[$contact->id] = $contact->id;
            }
        }

        return array_values($ids);
    }

    /** @return Builder<VoiceContact> */
    private function calledProspectIds(Workspace $workspace): Builder
    {
        return VoiceContact::query()
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('prospect_id')
            ->whereHas('sessions', fn (Builder $q) => $q->where('duration_seconds', '>', 0))
            ->select('prospect_id');
    }
}
