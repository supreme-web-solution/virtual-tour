<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\AgencyMarket;
use App\Enums\GenerationType;
use App\Enums\OutreachChannel;
use App\Enums\OutreachKind;
use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Enums\TourPresence;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Jobs\Agency\LookupProspectEmail;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\OutreachSuppression;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;
use App\Models\WebsiteEnquiry;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\CrmTimeline;
use App\Services\Agency\Discovery\WebsiteEmailLookup;
use App\Services\Agency\ProspectConverter;
use App\Services\Agency\ProspectImporter;
use App\Services\Agency\SalesMessageWriter;
use App\Services\Agency\SpreadsheetFile;
use App\Services\Credits\CreditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The agency's prospect list: businesses to sell virtual tours to, with
 * filters, bulk actions, CSV import and export, and conversion to clients.
 */
class ProspectController extends Controller
{
    use ResolvesCurrentWorkspace;

    public const PER_PAGE = 25;

    public function __construct(protected ActivityLogger $activity, protected CrmTimeline $timeline) {}

    public function index(Request $request): Response
    {
        [$user, $workspace, $role] = $this->workspaceContext($request);
        $filters = $this->filters($request);

        $prospects = $this->filtered($workspace, $filters, $user)
            ->with(['assignee:id,name', 'client:id,ulid,name'])
            ->tap(fn (Builder $query) => match ($filters['sort']) {
                'name' => $query->orderBy('name'),
                'rating' => $query->orderByDesc('rating')->orderByDesc('reviews_count'),
                'value' => $query->orderByDesc('deal_value_cents'),
                default => $query->latest('id'),
            })
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Prospect $prospect): array => $this->present($prospect));

        $counts = Prospect::where('workspace_id', $workspace->id)
            ->select('stage', DB::raw('count(*) as total'))
            ->groupBy('stage')
            ->pluck('total', 'stage');

        return Inertia::render('prospects/Index', [
            'prospects' => $prospects,
            'filters' => $filters,
            'stageCounts' => $counts,
            'total' => (int) $counts->sum(),
            'options' => [
                'stages' => ProspectStage::options(),
                'categories' => AgencyMarket::options(),
                'tourStatuses' => TourPresence::options(),
                'members' => $this->memberOptions($workspace),
            ],
            'currency' => $workspace->agencyProfile()['currency'],
            'canEdit' => $role->canEdit(),
            'importLimit' => ProspectImporter::MAX_ROWS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $prospect = new Prospect($this->validated($request, $workspace));
        $prospect->workspace_id = $workspace->id;
        $prospect->assigned_to = $request->integer('assigned_to') ?: null;
        $prospect->source = ProspectSource::Manual;
        $prospect->save();

        $this->activity->log($workspace->id, $user, 'prospect.created', "Added the prospect {$prospect->name}", $prospect);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prospect added.')]);

        return to_route('prospects.show', $prospect);
    }

    public function update(Request $request, Prospect $prospect): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($prospect, $workspace);

        $data = $this->validated($request, $workspace);
        $stage = ProspectStage::from($data['stage']);
        unset($data['stage']);

        $prospect->fill($data);
        $prospect->assigned_to = $request->integer('assigned_to') ?: null;
        $prospect->save();
        $this->timeline->changeStage($prospect, $stage, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prospect saved.')]);

        return back();
    }

    /**
     * One prospect: details, timeline, the AI message writer and email sending.
     */
    public function show(Request $request, Prospect $prospect, SalesMessageWriter $writer, CreditService $credits): Response
    {
        [$user, $workspace, $role] = $this->workspaceContext($request);
        $this->ensureBelongs($prospect, $workspace);
        $prospect->load(['assignee:id,name', 'client:id,ulid,name']);

        return Inertia::render('prospects/Show', [
            'prospect' => [
                ...$this->present($prospect),
                'last_contacted_at' => $prospect->last_contacted_at?->toIso8601String(),
                'unsubscribed' => OutreachSuppression::blocks($workspace->id, $prospect->email),
                'email_lookup_status' => $prospect->email_lookup_status,
                'email_lookup_empty' => $prospect->email_lookup_empty,
            ],
            'activities' => $this->timeline->for($prospect)->limit(200)->get()->map(fn (CrmActivity $activity): array => $activity->present($user)),
            'packages' => $workspace->servicePackages()->where('is_active', true)->orderBy('position')->get()
                ->map(fn (ServicePackage $package): array => ['value' => $package->ulid, 'label' => $package->name]),
            'options' => [
                'stages' => ProspectStage::options(),
                'categories' => AgencyMarket::options(),
                'tourStatuses' => TourPresence::options(),
                'members' => $this->memberOptions($workspace),
                'kinds' => OutreachKind::options(),
                'channels' => OutreachChannel::options(),
                'tones' => array_map(fn (string $tone): array => ['value' => $tone, 'label' => ucfirst($tone)], SalesMessageWriter::TONES),
            ],
            'ai' => [
                'available' => $writer->isAvailable(),
                'cost' => GenerationType::SalesMessage->credits(),
                'credits' => $credits->available($workspace->id),
            ],
            'currency' => $workspace->agencyProfile()['currency'],
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function destroy(Request $request, Prospect $prospect): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($prospect, $workspace);

        $prospect->delete();

        $this->activity->log($workspace->id, $user, 'prospect.deleted', "Deleted the prospect {$prospect->name}");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prospect deleted.')]);

        return to_route('prospects.index');
    }

    /**
     * Move a prospect to another stage, from the pipeline board.
     */
    public function stage(Request $request, Prospect $prospect): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($prospect, $workspace);

        $data = $request->validate(['stage' => ['required', Rule::enum(ProspectStage::class)]]);
        $this->timeline->changeStage($prospect, ProspectStage::from($data['stage']), $user);

        return back();
    }

    /**
     * Change the stage, change the assignee or delete many prospects at once.
     */
    public function bulk(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['string', 'size:26'],
            'action' => ['required', Rule::in(['stage', 'assign', 'delete'])],
            'stage' => ['required_if:action,stage', 'nullable', Rule::enum(ProspectStage::class)],
            'assigned_to' => ['nullable', 'integer', $this->memberRule($workspace)],
        ]);

        $query = Prospect::where('workspace_id', $workspace->id)->whereIn('ulid', $data['ids']);

        $action = $request->string('action')->toString();

        $count = match ($action) {
            'stage' => $query->get()->filter(fn (Prospect $prospect): bool => $this->timeline->changeStage($prospect, ProspectStage::from($data['stage']), $user))->count(),
            'assign' => $query->update(['assigned_to' => $data['assigned_to'] ?? null]),
            default => (int) $query->delete(),
        };

        $this->activity->log($workspace->id, $user, "prospect.bulk_{$action}", "Updated {$count} prospects ({$action})");
        Inertia::flash('toast', ['type' => 'success', 'message' => $action === 'delete'
            ? trans_choice('{1} :count prospect deleted.|[2,*] :count prospects deleted.', $count, ['count' => $count])
            : trans_choice('{1} :count prospect updated.|[2,*] :count prospects updated.', $count, ['count' => $count])]);

        return back();
    }

    public function import(Request $request, ProspectImporter $importer): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt,xlsx,xlsm', 'max:5120']]);

        $file = $request->file('file');
        $result = $importer->import($workspace, $file->getRealPath(), $file->getClientOriginalExtension());

        $this->activity->log($workspace->id, $user, 'prospect.imported', "Imported {$result['imported']} prospects from a file");

        $message = __(':imported imported, :skipped skipped (duplicates or rows without a name).', ['imported' => $result['imported'], 'skipped' => $result['skipped']]);
        Inertia::flash('toast', ['type' => $result['imported'] ? 'success' : 'info', 'message' => $message]);
        Inertia::flash('importResult', $result);

        return back();
    }

    /**
     * Look for the prospect's public email on its Maps listing, then its
     * website. Runs in the background; the page checks back until it is done.
     */
    public function lookupEmail(Request $request, Prospect $prospect, WebsiteEmailLookup $lookup): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($prospect, $workspace);

        if (filled($prospect->email) || $prospect->email_lookup_status === 'queued') {
            return back();
        }

        $website = trim((string) $request->input('website', ''));
        $website = $website !== '' ? $website : $prospect->website;

        if (blank($website) && blank($prospect->maps_url)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Add a website or a Google Maps link first. The lookup reads the email published there.')]);

            return back();
        }

        if (! $lookup->isConfigured()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Email lookup is not available right now.')]);

            return back();
        }

        if (filled($website) && $website !== $prospect->website) {
            $prospect->website = $website;
        }

        $prospect->forceFill(['email_lookup_status' => 'queued', 'email_lookup_empty' => false])->save();

        LookupProspectEmail::dispatch($prospect);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Looking up the email.')]);

        return back();
    }

    /**
     * A ready-to-fill example file, so people know how to lay out their list.
     */
    public function importTemplate(Request $request, string $format, SpreadsheetFile $spreadsheet): BinaryFileResponse|StreamedResponse
    {
        $this->workspaceContext($request, 'edit');
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        $rows = [
            ['Business name', 'Contact name', 'Email', 'Phone', 'Website', 'Address', 'City', 'Country', 'Category', 'Rating', 'Reviews', 'Notes'],
            ['Seaside Boutique Hotel', 'Jordan Smith', 'jordan@seasidehotel.example', '+1 555 0100', 'https://seasidehotel.example', '12 Ocean Drive', 'Miami', 'United States', 'Hotel', '4.6', '312', 'Wants a tour of the rooftop pool'],
            ['Maple Street Realty', 'Alex Rivera', 'alex@maplerealty.example', '+1 555 0111', 'https://maplerealty.example', '48 Maple Street', 'Austin', 'United States', 'Real estate', '4.8', '97', ''],
        ];

        if ($format === 'xlsx') {
            $path = $spreadsheet->writeExcel($rows);

            return response()->download($path, 'prospects-template.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '\\');
            }

            fclose($out);
        }, 'prospects-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $request): StreamedResponse
    {
        [$user, $workspace] = $this->workspaceContext($request);
        $query = $this->filtered($workspace, $this->filters($request), $user)->with('assignee:id,name')->latest('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['Name', 'Category', 'Contact name', 'Email', 'Phone', 'Website', 'Address', 'City', 'Country', 'Rating', 'Reviews', 'Virtual tour', 'Stage', 'Deal value', 'Assigned to', 'Source', 'Notes', 'Added'], escape: '\\');

            $query->chunk(500, function ($prospects) use ($out): void {
                foreach ($prospects as $prospect) {
                    /** @var Prospect $prospect */
                    fputcsv($out, [
                        $prospect->name,
                        $prospect->category ? AgencyMarket::tryFrom($prospect->category)?->label() : null,
                        $prospect->contact_name,
                        $prospect->email,
                        $prospect->phone,
                        $prospect->website,
                        $prospect->address,
                        $prospect->city,
                        $prospect->country,
                        $prospect->rating,
                        $prospect->reviews_count,
                        $prospect->tour_status->label(),
                        $prospect->stage->label(),
                        $prospect->deal_value_cents !== null ? number_format($prospect->deal_value_cents / 100, 2, '.', '') : null,
                        $prospect->assignee?->name,
                        $prospect->source->label(),
                        $prospect->notes,
                        $prospect->created_at?->toDateString(),
                    ], escape: '\\');
                }
            });

            fclose($out);
        }, 'prospects-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Turn a prospect into a client, keeping its details, and mark it won.
     */
    public function convert(Request $request, Prospect $prospect, ProspectConverter $converter): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($prospect, $workspace);

        if ($prospect->client_id === null) {
            $client = $converter->convert($prospect, $user);
            Inertia::flash('toast', ['type' => 'success', 'message' => __(':name is now a client.', ['name' => $client->name])]);
        }

        return to_route('clients.show', $prospect->fresh()?->client);
    }

    /**
     * Add the sender of a website enquiry to the prospect list.
     */
    public function fromEnquiry(Request $request, WebsiteEnquiry $enquiry): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($enquiry->workspace_id === $workspace->id, 404);

        $prospect = Prospect::where('workspace_id', $workspace->id)
            ->where('source', ProspectSource::Website)
            ->where('source_ref', $enquiry->ulid)
            ->first();

        if ($prospect === null) {
            $prospect = new Prospect;
            $prospect->forceFill(['workspace_id' => $workspace->id, 'source' => ProspectSource::Website, 'source_ref' => $enquiry->ulid]);
            $prospect->fill([
                'name' => $enquiry->company ?: $enquiry->name,
                'contact_name' => $enquiry->name,
                'email' => $enquiry->email,
                'phone' => $enquiry->phone,
                'address' => $enquiry->location,
                'category' => $enquiry->business_type,
                'stage' => ProspectStage::Responded,
                'notes' => trim(($enquiry->kind === 'booking' ? 'Booking request' : 'Website message').
                    ($enquiry->preferred_date ? ' for '.$enquiry->preferred_date->toDateString() : '').
                    ($enquiry->message ? ":\n{$enquiry->message}" : '')),
            ]);
            $prospect->assigned_to = $user->id;
            $prospect->save();

            $this->timeline->record($prospect, ActivityType::Note, $user, [
                'subject' => $enquiry->kind === 'booking' ? __('Booking request from your website') : __('Message from your website'),
                'body' => $enquiry->message,
                'occurred_at' => $enquiry->created_at,
            ]);

            $this->activity->log($workspace->id, $user, 'prospect.created', "Added {$prospect->name} from a website enquiry", $prospect);
        }

        $enquiry->forceFill(['read_at' => $enquiry->read_at ?? now()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name is in your prospects.', ['name' => $prospect->name])]);

        return to_route('prospects.show', $prospect);
    }

    /**
     * @return array{search: string, stage: string, category: string, tour_status: string, assigned: string, sort: string}
     */
    protected function filters(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stage' => ['nullable', Rule::enum(ProspectStage::class)],
            'category' => ['nullable', Rule::enum(AgencyMarket::class)],
            'tour_status' => ['nullable', Rule::enum(TourPresence::class)],
            'assigned' => ['nullable', 'string', 'max:20'],
            'sort' => ['nullable', Rule::in(['latest', 'name', 'rating', 'value'])],
        ]);

        return [
            'search' => $data['search'] ?? '',
            'stage' => $data['stage'] ?? '',
            'category' => $data['category'] ?? '',
            'tour_status' => $data['tour_status'] ?? '',
            'assigned' => $data['assigned'] ?? '',
            'sort' => $data['sort'] ?? 'latest',
        ];
    }

    /**
     * @param  array{search: string, stage: string, category: string, tour_status: string, assigned: string, sort: string}  $filters
     * @return Builder<Prospect>
     */
    protected function filtered(Workspace $workspace, array $filters, User $user): Builder
    {
        return Prospect::query()
            ->where('workspace_id', $workspace->id)
            ->search($filters['search'])
            ->when($filters['stage'], fn (Builder $query, string $stage) => $query->where('stage', $stage))
            ->when($filters['category'], fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['tour_status'], fn (Builder $query, string $status) => $query->where('tour_status', $status))
            ->when($filters['assigned'] === 'me', fn (Builder $query) => $query->where('assigned_to', $user->id))
            ->when($filters['assigned'] === 'none', fn (Builder $query) => $query->whereNull('assigned_to'))
            ->when(ctype_digit($filters['assigned']), fn (Builder $query) => $query->where('assigned_to', (int) $filters['assigned']));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, Workspace $workspace): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', Rule::enum(AgencyMarket::class)],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:80'],
            'maps_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
            'rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'reviews_count' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'tour_status' => ['required', Rule::enum(TourPresence::class)],
            'stage' => ['required', Rule::enum(ProspectStage::class)],
            'deal_value' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer', $this->memberRule($workspace)],
        ]);

        $data['deal_value_cents'] = isset($data['deal_value']) ? (int) round($data['deal_value'] * 100) : null;
        unset($data['deal_value'], $data['assigned_to']);

        return $data;
    }

    /**
     * The assignee must be a member of the workspace.
     */
    protected function memberRule(Workspace $workspace): Exists
    {
        return Rule::exists('workspace_members', 'user_id')->where('workspace_id', $workspace->id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(Prospect $prospect): array
    {
        return [
            'id' => $prospect->ulid,
            'name' => $prospect->name,
            'category' => $prospect->category,
            'contact_name' => $prospect->contact_name,
            'email' => $prospect->email,
            'phone' => $prospect->phone,
            'website' => $prospect->website,
            'address' => $prospect->address,
            'city' => $prospect->city,
            'country' => $prospect->country,
            'maps_url' => $prospect->maps_url,
            'rating' => $prospect->rating !== null ? (float) $prospect->rating : null,
            'reviews_count' => $prospect->reviews_count,
            'tour_status' => $prospect->tour_status->value,
            'stage' => $prospect->stage->value,
            'deal_value' => $prospect->deal_value_cents !== null ? $prospect->deal_value_cents / 100 : null,
            'source' => $prospect->source->label(),
            'retrieved_at' => $prospect->retrieved_at?->toIso8601String(),
            'notes' => $prospect->notes,
            'assigned_to' => $prospect->assigned_to ? (string) $prospect->assigned_to : '',
            'assignee' => $prospect->assignee?->name,
            'client' => $prospect->client ? ['id' => $prospect->client->ulid, 'name' => $prospect->client->name] : null,
            'created_at' => $prospect->created_at?->toIso8601String(),
        ];
    }

    protected function ensureBelongs(Prospect $prospect, Workspace $workspace): void
    {
        abort_unless($prospect->workspace_id === $workspace->id, 404);
    }
}
