<?php

namespace App\Services\Agency;

use App\Enums\ActivityType;
use App\Enums\HostingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ProjectStatus;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Models\HostingSubscription;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

/**
 * What an agency's clients owe: raising invoices, emailing them, recording
 * payment, renewing hosting and pausing it when it goes unpaid. Money moves
 * between the client and the agency directly, never through the platform.
 */
class Billing
{
    /** Renewal invoices go out this many days before the period starts. */
    public const INVOICE_DAYS_AHEAD = 7;

    /** Days after the due date on which a reminder is emailed. */
    public const REMINDER_DAYS = [1, 7];

    public function __construct(protected CrmTimeline $timeline) {}

    /**
     * How a workspace wants to be paid.
     *
     * @return array{payment_link: string|null, instructions: string|null, send_reminders: bool, suspend_unpaid: bool, grace_days: int}
     */
    public static function settings(Workspace $workspace): array
    {
        /** @var array<string, mixed> $saved */
        $saved = $workspace->payment_settings ?? [];

        return [
            'payment_link' => isset($saved['payment_link']) ? (string) $saved['payment_link'] : null,
            'instructions' => isset($saved['instructions']) ? (string) $saved['instructions'] : null,
            'send_reminders' => (bool) ($saved['send_reminders'] ?? true),
            'suspend_unpaid' => (bool) ($saved['suspend_unpaid'] ?? false),
            'grace_days' => (int) ($saved['grace_days'] ?? 14),
        ];
    }

    /**
     * @param  list<array{description: string, quantity: int, unit_cents: int}>  $items
     */
    public function invoice(
        Client $client,
        array $items,
        CarbonInterface $dueOn,
        ?string $currency = null,
        ?Project $project = null,
        ?HostingSubscription $hosting = null,
        ?CarbonInterface $periodStart = null,
        ?string $notes = null,
    ): Invoice {
        return DB::transaction(function () use ($client, $items, $dueOn, $currency, $project, $hosting, $periodStart, $notes): Invoice {
            // Locking the workspace keeps invoice numbers in sequence.
            $workspace = Workspace::whereKey($client->workspace_id)->lockForUpdate()->firstOrFail();
            $last = (int) Str::after((string) Invoice::where('workspace_id', $workspace->id)->orderByDesc('id')->value('number'), '-');

            $invoice = new Invoice(['items' => $items, 'due_on' => $dueOn, 'notes' => $notes]);
            $invoice->forceFill([
                'workspace_id' => $workspace->id,
                'client_id' => $client->id,
                'project_id' => $project?->id,
                'hosting_subscription_id' => $hosting?->id,
                'period_start' => $periodStart,
                'number' => 'INV-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT),
                'token' => Str::random(40),
                'total_cents' => (int) collect($items)->sum(fn (array $item): int => $item['quantity'] * $item['unit_cents']),
                'currency' => $currency ?? $workspace->agencyProfile()['currency'],
                'status' => InvoiceStatus::Open,
            ])->save();

            return $invoice;
        });
    }

    /**
     * Email the invoice. Returns false when there is no address or the mail
     * service refused it.
     */
    public function send(Invoice $invoice, ?User $sender = null, bool $reminder = false): bool
    {
        $client = $invoice->client;
        $workspace = $invoice->workspace;
        $sender ??= $workspace->owner;

        if (! $client->email) {
            return false;
        }

        $amount = $this->money($invoice->total_cents, $invoice->currency);
        $subject = $reminder
            ? __('Reminder: invoice :number from :agency', ['number' => $invoice->number, 'agency' => $workspace->brandName()])
            : __('Invoice :number from :agency', ['number' => $invoice->number, 'agency' => $workspace->brandName()]);
        $body = __("Hi :name,\n\n:opening :number for :amount, due :date.\n\nYou can see it, and how to pay, from the button below.\n\nThank you,\n:agency", [
            'name' => $client->contact_name ?: $client->name,
            'opening' => $reminder ? __('This is a reminder about invoice') : __('Here is invoice'),
            'number' => $invoice->number,
            'amount' => $amount,
            'date' => $invoice->due_on->format('j F Y'),
            'agency' => $workspace->brandName(),
        ]);

        try {
            Mail::to($client->email, $client->contact_name ?: $client->name)
                ->send(ClientMail::compose($workspace, $sender, $subject, $body, $invoice->publicUrl(), __('View invoice')));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $invoice->forceFill($reminder
            ? ['reminders_sent' => $invoice->reminders_sent + 1, 'reminded_at' => now()]
            : ['sent_at' => now()])->save();

        if (! $reminder) {
            $this->timeline->record($client, ActivityType::InvoiceSent, $sender, ['subject' => $invoice->number.': '.$amount]);
        }

        return true;
    }

    /**
     * Record that the money arrived. A project waiting for payment moves on,
     * and paused hosting with nothing else overdue comes back.
     */
    public function markPaid(Invoice $invoice, string $method, CarbonInterface $paidAt, ?User $by = null): void
    {
        if ($invoice->status !== InvoiceStatus::Open) {
            return;
        }

        $invoice->forceFill(['status' => InvoiceStatus::Paid, 'paid_method' => $method, 'paid_at' => $paidAt])->save();

        $this->timeline->record($invoice->client, ActivityType::InvoicePaid, $by, ['subject' => $invoice->number.': '.$this->money($invoice->total_cents, $invoice->currency)]);

        $project = $invoice->project_id ? Project::find($invoice->project_id) : null;

        if ($project !== null && $project->status === ProjectStatus::AwaitingPayment) {
            $project->forceFill(['status' => ProjectStatus::AwaitingAssets])->save();
        }

        $this->reactivate($invoice);
    }

    public function void(Invoice $invoice): void
    {
        if ($invoice->status !== InvoiceStatus::Open) {
            return;
        }

        $invoice->forceFill(['status' => InvoiceStatus::Void])->save();
        $this->reactivate($invoice);
    }

    /**
     * The daily run: bill renewals that are coming up, remind about overdue
     * invoices and pause hosting that has gone unpaid too long.
     *
     * @return array{invoiced: int, reminded: int, suspended: int}
     */
    public function run(): array
    {
        return ['invoiced' => $this->billRenewals(), 'reminded' => $this->sendReminders(), 'suspended' => $this->suspendUnpaid()];
    }

    public function billRenewals(): int
    {
        $count = 0;

        HostingSubscription::query()
            ->where('status', '!=', HostingStatus::Cancelled)
            ->whereDate('next_renewal_on', '<=', today()->addDays(self::INVOICE_DAYS_AHEAD))
            ->with('client')
            ->get()
            ->each(function (HostingSubscription $hosting) use (&$count): void {
                $start = $hosting->next_renewal_on;

                if (! $hosting->invoices()->whereDate('period_start', $start)->exists()) {
                    $end = $hosting->after($start)->subDay();
                    $invoice = $this->invoice(
                        $hosting->client,
                        [['description' => __(':name, :from to :to', ['name' => $hosting->name, 'from' => $start->format('j M Y'), 'to' => $end->format('j M Y')]), 'quantity' => 1, 'unit_cents' => $hosting->price_cents]],
                        $start->lt(today()) ? today() : $start,
                        $hosting->currency,
                        hosting: $hosting,
                        periodStart: $start,
                    );
                    $this->send($invoice);
                    $count++;
                }

                $hosting->forceFill(['next_renewal_on' => $hosting->after($start)])->save();
            });

        return $count;
    }

    public function sendReminders(): int
    {
        $count = 0;

        Invoice::query()
            ->where('status', InvoiceStatus::Open)
            ->whereNotNull('sent_at')
            ->whereDate('due_on', '<', today())
            ->where('reminders_sent', '<', count(self::REMINDER_DAYS))
            ->with(['client', 'workspace.owner'])
            ->get()
            ->each(function (Invoice $invoice) use (&$count): void {
                $due = self::REMINDER_DAYS[$invoice->reminders_sent];

                if (self::settings($invoice->workspace)['send_reminders']
                    && $invoice->due_on->copy()->addDays($due)->lte(today())
                    && ! $invoice->reminded_at?->isToday()
                    && $this->send($invoice, reminder: true)) {
                    $count++;
                }
            });

        return $count;
    }

    public function suspendUnpaid(): int
    {
        $count = 0;

        HostingSubscription::query()
            ->where('status', HostingStatus::Active)
            ->whereHas('invoices', fn ($query) => $query->where('status', InvoiceStatus::Open)->whereDate('due_on', '<', today()))
            ->with('workspace')
            ->get()
            ->each(function (HostingSubscription $hosting) use (&$count): void {
                $settings = self::settings($hosting->workspace);

                if ($settings['suspend_unpaid'] && $this->hasOverdue($hosting, $settings['grace_days'])) {
                    $hosting->forceFill(['status' => HostingStatus::Suspended])->save();
                    $count++;
                }
            });

        return $count;
    }

    public function money(int $cents, string $currency): string
    {
        return (string) Number::currency($cents / 100, $currency, precision: $cents % 100 === 0 ? 0 : 2);
    }

    protected function hasOverdue(HostingSubscription $hosting, int $graceDays): bool
    {
        return $hosting->invoices()
            ->where('status', InvoiceStatus::Open)
            ->whereDate('due_on', '<', today()->subDays($graceDays))
            ->exists();
    }

    protected function reactivate(Invoice $invoice): void
    {
        $hosting = $invoice->hosting_subscription_id ? HostingSubscription::with('workspace')->find($invoice->hosting_subscription_id) : null;

        if ($hosting?->status === HostingStatus::Suspended && ! $this->hasOverdue($hosting, self::settings($hosting->workspace)['grace_days'])) {
            $hosting->forceFill(['status' => HostingStatus::Active])->save();
        }
    }
}
