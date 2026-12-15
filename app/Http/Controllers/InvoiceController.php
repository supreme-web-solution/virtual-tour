<?php

namespace App\Http\Controllers;

use App\Enums\HostingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PackageBilling;
use App\Enums\PaymentProvider;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\Client;
use App\Models\HostingSubscription;
use App\Models\Invoice;
use App\Models\PaymentAccount;
use App\Models\Project;
use App\Models\ServicePackage;
use App\Models\VirtualTour;
use App\Models\Workspace;
use App\Services\Agency\Billing;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's "Invoices & hosting" page: what clients owe, what renews and
 * how they pay.
 */
class InvoiceController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected Billing $billing) {}

    public function index(Request $request): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);

        $invoices = Invoice::where('workspace_id', $workspace->id)->with('client:id,name,category,email')->latest('id')->get();
        $hosting = HostingSubscription::where('workspace_id', $workspace->id)->with(['client:id,name', 'tour:id,title'])->orderBy('next_renewal_on')->get();

        return Inertia::render('invoices/Index', [
            'invoices' => $invoices->take(200)->map(fn (Invoice $invoice): array => [
                ...$invoice->toRow(),
                'client' => $invoice->client->name,
                'can_email' => (bool) $invoice->client->email,
            ])->values(),
            'hosting' => $hosting->map(fn (HostingSubscription $item): array => [
                ...$item->toRow(),
                'client' => $item->client->name,
                'tour' => $item->tour?->title,
            ])->values(),
            'summary' => $this->summary($invoices, $hosting),
            'settings' => Billing::settings($workspace),
            'providers' => $this->providers($workspace, $role->canManage()),
            'prefill' => $this->prefill($request, $workspace),
            'currency' => $workspace->agencyProfile()['currency'],
            'clients' => Client::where('workspace_id', $workspace->id)->orderBy('name')->get(['ulid', 'name'])
                ->map(fn (Client $client): array => ['value' => $client->ulid, 'label' => $client->name])->values(),
            'tours' => VirtualTour::where('workspace_id', $workspace->id)->with('property.client:id,ulid')->orderBy('title')->get()
                ->map(fn (VirtualTour $tour): array => ['value' => $tour->ulid, 'label' => $tour->title, 'client' => $tour->property?->client?->ulid])->values(),
            'plans' => ServicePackage::where('workspace_id', $workspace->id)->where('is_active', true)->where('billing', '!=', PackageBilling::OneOff)->orderBy('position')->get()
                ->map(fn (ServicePackage $package): array => ['value' => $package->ulid, 'label' => $package->name, 'price' => $package->price_cents / 100, 'billing' => $package->billing->value])->values(),
            'canEdit' => $role->canEdit(),
            'canManage' => $role->canManage(),
        ]);
    }

    /**
     * Every payment provider, with what is connected. Keys are never sent back.
     *
     * @return list<array<string, mixed>>
     */
    protected function providers(Workspace $workspace, bool $canManage): array
    {
        $accounts = PaymentAccount::where('workspace_id', $workspace->id)->get()->keyBy(fn (PaymentAccount $account): string => $account->provider->value);
        $currency = $workspace->agencyProfile()['currency'];

        return array_map(function (PaymentProvider $provider) use ($accounts, $currency, $canManage): array {
            $account = $accounts->get($provider->value);

            return [
                'value' => $provider->value,
                'label' => $provider->label(),
                'best_for' => $provider->bestFor(),
                'keys_url' => $provider->keysUrl(),
                'fields' => $provider->fields(),
                'works_with_currency' => in_array($currency, $provider->currencies(), true),
                'connected' => $account !== null,
                'enabled' => (bool) $account?->enabled,
                'test_mode' => (bool) $account?->isTestMode(),
                'hint' => $canManage ? $account?->hint() : null,
                'webhook_url' => $canManage && $account ? route('webhooks.payments', $account->webhook_key) : null,
            ];
        }, PaymentProvider::cases());
    }

    /**
     * "Bill this project" arrives with the project's client and agreed price.
     *
     * @return array{client: string, project: string, description: string, amount: float|null}|null
     */
    protected function prefill(Request $request, Workspace $workspace): ?array
    {
        $project = Project::where('workspace_id', $workspace->id)->where('ulid', (string) $request->query('project'))->with(['client:id,ulid', 'proposal'])->first();

        if ($project === null) {
            return null;
        }

        $total = (int) ($project->proposal->total_cents ?? 0);

        return ['client' => $project->client->ulid, 'project' => $project->ulid, 'description' => $project->title, 'amount' => $total > 0 ? $total / 100 : null];
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'client' => ['required', 'string'],
            'project' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'due_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'send' => ['boolean'],
        ]);

        $client = $this->client($workspace, $data['client']);
        $project = isset($data['project']) ? Project::where('client_id', $client->id)->where('ulid', $data['project'])->first() : null;

        $items = array_values(array_map(fn (array $item): array => [
            'description' => (string) $item['description'],
            'quantity' => (int) $item['quantity'],
            'unit_cents' => (int) round((float) $item['amount'] * 100),
        ], $data['items']));

        if (collect($items)->sum(fn (array $item): int => $item['quantity'] * $item['unit_cents']) <= 0) {
            throw ValidationException::withMessages(['items' => __('The total must be more than zero.')]);
        }

        $invoice = $this->billing->invoice($client, $items, CarbonImmutable::parse($data['due_on']), project: $project, notes: $data['notes'] ?? null);

        if ($request->boolean('send')) {
            $this->billing->send($invoice, $user)
                ? $this->toast(__(':number sent to :email.', ['number' => $invoice->number, 'email' => $client->email]))
                : $this->toast(__(':number was created, but the email could not be sent. Copy its link instead.', ['number' => $invoice->number]), 'error');
        } else {
            $this->toast(__(':number created.', ['number' => $invoice->number]));
        }

        return back();
    }

    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($invoice->workspace_id, $workspace);
        abort_unless($invoice->status === InvoiceStatus::Open, 422);

        if (! $this->billing->send($invoice, $user)) {
            throw ValidationException::withMessages(['send' => __('The email could not be sent. Check the client has an email address, or copy the invoice link.')]);
        }

        $this->toast(__('Invoice emailed.'));

        return back();
    }

    public function paid(Request $request, Invoice $invoice): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($invoice->workspace_id, $workspace);

        $data = $request->validate([
            'method' => ['required', Rule::in(Invoice::PAYMENT_METHODS)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $this->billing->markPaid($invoice, $data['method'], CarbonImmutable::parse($data['paid_on']), $user);
        $this->toast(__(':number marked as paid.', ['number' => $invoice->number]));

        return back();
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($invoice->workspace_id, $workspace);

        $this->billing->void($invoice);
        $this->toast(__(':number cancelled.', ['number' => $invoice->number]));

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'manage');

        $data = $request->validate([
            // Only https links: the address is shown to clients as a button.
            'payment_link' => ['nullable', 'url:https', 'max:500'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'send_reminders' => ['required', 'boolean'],
            'suspend_unpaid' => ['required', 'boolean'],
            'grace_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);

        $workspace->forceFill(['payment_settings' => $data])->save();
        $this->toast(__('Payment settings saved.'));

        return back();
    }

    /**
     * Start charging a client every month or year.
     */
    public function storeHosting(Request $request): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'client' => ['required', 'string'],
            'tour' => ['nullable', 'string'],
            'plan' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'billing' => ['required', Rule::in([PackageBilling::Monthly->value, PackageBilling::Yearly->value])],
            'next_renewal_on' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $client = $this->client($workspace, $data['client']);
        $tour = empty($data['tour']) ? null : VirtualTour::where('workspace_id', $workspace->id)->where('ulid', $data['tour'])->first();
        $plan = empty($data['plan']) ? null : ServicePackage::where('workspace_id', $workspace->id)->where('ulid', $data['plan'])->first();

        $hosting = new HostingSubscription([
            'name' => $data['name'],
            'price_cents' => (int) round((float) $data['amount'] * 100),
            'billing' => $data['billing'],
            'next_renewal_on' => $data['next_renewal_on'],
        ]);
        $hosting->forceFill([
            'workspace_id' => $workspace->id,
            'client_id' => $client->id,
            'virtual_tour_id' => $tour?->id,
            'service_package_id' => $plan?->id,
            'currency' => $plan->currency ?? $workspace->agencyProfile()['currency'],
            'status' => HostingStatus::Active,
        ])->save();

        $this->toast(__('Hosting added. The first invoice goes out :days days before it is due.', ['days' => Billing::INVOICE_DAYS_AHEAD]));

        return back();
    }

    public function updateHosting(Request $request, HostingSubscription $hosting): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($hosting->workspace_id, $workspace);

        $data = $request->validate(['status' => ['required', Rule::enum(HostingStatus::class)]]);
        $hosting->forceFill(['status' => HostingStatus::from($data['status'])])->save();

        return back();
    }

    public function destroyHosting(Request $request, HostingSubscription $hosting): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($hosting->workspace_id, $workspace);

        $hosting->delete();

        return back();
    }

    /**
     * Headline money figures, each split by currency so amounts are never
     * added across currencies.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, HostingSubscription>  $hosting
     * @return array<string, mixed>
     */
    protected function summary(Collection $invoices, Collection $hosting): array
    {
        $totals = fn (Collection $rows): array => $rows->groupBy('currency')->map(fn (Collection $group): int => (int) $group->sum('total_cents'))->all();
        $paid = $invoices->where('status', InvoiceStatus::Paid);
        $open = $invoices->where('status', InvoiceStatus::Open);

        return [
            'paid_this_month' => $totals($paid->filter(fn (Invoice $invoice): bool => (bool) $invoice->paid_at?->isSameMonth(today()))),
            'paid_all_time' => $totals($paid),
            'outstanding' => $totals($open),
            'overdue' => $totals($open->filter(fn (Invoice $invoice): bool => $invoice->isOverdue())),
            'monthly_recurring' => $hosting->where('status', HostingStatus::Active)->groupBy('currency')
                ->map(fn (Collection $group): int => (int) round($group->sum(fn (HostingSubscription $item): float => $item->billing === PackageBilling::Yearly ? $item->price_cents / 12 : $item->price_cents)))
                ->all(),
            'by_industry' => $paid->groupBy(fn (Invoice $invoice): string => ($invoice->client->category ?: 'other').'|'.$invoice->currency)
                ->map(fn (Collection $group, string $key): array => [
                    'industry' => explode('|', $key)[0],
                    'currency' => explode('|', $key)[1],
                    'total_cents' => (int) $group->sum('total_cents'),
                ])->sortByDesc('total_cents')->values()->take(6)->all(),
        ];
    }

    protected function client(Workspace $workspace, string $ulid): Client
    {
        return Client::where('workspace_id', $workspace->id)->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['client' => __('Choose one of your clients.')]);
    }

    protected function ensureBelongs(int $workspaceId, Workspace $workspace): void
    {
        abort_unless($workspaceId === $workspace->id, 404);
    }

    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
