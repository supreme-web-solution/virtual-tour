<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Http\Middleware\HandleCustomDomain;
use App\Models\AgencyWebsite;
use App\Models\WebsiteEnquiry;
use App\Models\Workspace;
use App\Models\WorkspaceDomain;
use App\Notifications\NewWebsiteEnquiryNotification;
use App\Services\Agency\WebsitePresenter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An agency's public website at tourverse.com/{address} (and on its custom
 * domain), plus the contact and booking forms on it.
 */
class AgencySiteController extends Controller
{
    protected const MIN_FORM_SECONDS = 3;

    protected const MAX_FORM_SECONDS = 21600;

    public function __construct(protected WebsitePresenter $presenter) {}

    public function show(Request $request, string $agency): Response
    {
        $website = $this->publishedSite($agency);

        return $this->render($website, route('agency.site', $agency));
    }

    /**
     * The home page of a custom domain whose agency website is live.
     */
    public function showForDomain(WorkspaceDomain $domain): Response
    {
        /** @var AgencyWebsite $website */
        $website = $domain->workspace->website;

        return $this->render($website, $domain->url());
    }

    public function enquire(Request $request, string $agency): RedirectResponse
    {
        $website = $this->publishedSite($agency);
        $domain = HandleCustomDomain::current($request);
        abort_if($domain && $domain->workspace_id !== $website->workspace_id, 404);

        $data = $request->validate([
            'kind' => ['required', Rule::in(WebsiteEnquiry::KINDS)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]{5,40}$/'],
            'company' => ['nullable', 'string', 'max:120'],
            'business_type' => ['nullable', Rule::enum(AgencyMarket::class)],
            'location' => ['nullable', 'string', 'max:255'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'message' => [$request->input('kind') === 'contact' ? 'required' : 'nullable', 'string', 'max:2000'],
            // Spam traps: a hidden field bots fill in, and a minimum fill time.
            'hp_note' => ['nullable', 'max:0'],
            'form_token' => ['required', 'string', 'max:500'],
        ], ['hp_note.max' => __('Your message could not be sent.')]);

        if (! $this->formTokenIsValid($data['form_token'])) {
            throw ValidationException::withMessages(['message' => __('Your message could not be sent. Please try again.')]);
        }

        $enquiry = new WebsiteEnquiry(Arr::except($data, ['hp_note', 'form_token']));
        $enquiry->workspace_id = $website->workspace_id;
        $enquiry->save();

        // The enquiry is saved either way: a mail problem must never fail the visitor.
        rescue(fn () => $website->workspace->owner->notify(new NewWebsiteEnquiryNotification($enquiry)));

        Inertia::flash('enquirySent', $enquiry->kind);

        return back();
    }

    protected function publishedSite(string $agency): AgencyWebsite
    {
        $workspace = Workspace::where('channel_slug', strtolower($agency))->first();
        $website = $workspace?->website;

        abort_unless($website instanceof AgencyWebsite && $website->isPublished(), 404);
        $website->setRelation('workspace', $workspace);

        return $website;
    }

    protected function render(AgencyWebsite $website, string $url): Response
    {
        $page = $this->presenter->page($website);

        return Inertia::render('public/AgencySite', $page)->withViewData([
            'seo' => [
                ...$this->presenter->seo($website),
                'url' => $url,
                'indexable' => true,
                'site_name' => $page['site']['brand']['site_name'],
            ],
        ]);
    }

    protected function formTokenIsValid(string $token): bool
    {
        try {
            $issuedAt = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->getTimestamp() - $issuedAt;

        return $age >= self::MIN_FORM_SECONDS && $age <= self::MAX_FORM_SECONDS;
    }
}
