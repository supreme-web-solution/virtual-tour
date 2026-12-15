<?php

namespace App\Services\Agency;

use App\Models\Client;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;

/**
 * Starts a proposal with sensible content, so it can be sent as it is or
 * rewritten by hand or with AI.
 */
class ProposalBuilder
{
    public function draft(Prospect|Client $for, User $user, ?ServicePackage $package): Proposal
    {
        $workspace = $for->workspace;
        $proposal = new Proposal([
            'title' => __('Virtual tour proposal for :name', ['name' => $for->name]),
            'recipient_name' => $for->contact_name,
            'recipient_email' => $for->email,
            'currency' => $package !== null ? $package->currency : $workspace->agencyProfile()['currency'],
            'valid_until' => now()->addDays(14)->toDateString(),
        ]);
        $proposal->workspace_id = $for->workspace_id;
        $proposal->user_id = $user->id;

        if ($for instanceof Client) {
            $proposal->client_id = $for->id;
        } else {
            $proposal->prospect_id = $for->id;
            $proposal->client_id = $for->client_id;
        }

        $proposal->content = [
            ...Proposal::EMPTY_CONTENT,
            'overview' => __(':agency will create an interactive 360° virtual tour of :name that customers can explore online before they visit.', ['agency' => $workspace->brandName(), 'name' => $for->name]),
            'payment_terms' => __('50% deposit to book the shoot, balance on delivery.'),
            'terms' => __('Prices are valid until the date shown. The shoot date is agreed once the deposit is paid. The tour stays online for the hosting period included in the package.'),
        ];
        $proposal->items = [];
        $this->applyPackage($proposal, $package);
        $proposal->save();

        return $proposal;
    }

    /**
     * Fill the price, scope and timeline from a package.
     */
    public function applyPackage(Proposal $proposal, ?ServicePackage $package): void
    {
        $proposal->service_package_id = $package?->id;

        if ($package === null) {
            return;
        }

        $billing = $package->billing->value === 'one_off' ? '' : ' ('.strtolower($package->billing->label()).')';
        $proposal->currency = $package->currency;
        $proposal->items = [['name' => $package->name.$billing, 'description' => $package->description, 'price_cents' => $package->price_cents]];
        /** @var list<string> $scope */
        $scope = array_values(array_filter([
            $package->scenes ? __('Photograph up to :count 360° scenes', ['count' => $package->scenes]) : __('Photograph the property in 360°'),
            $package->includes_hotspots ? __('Add interactive hotspots with information and links') : null,
            $package->includes_floor_plan ? __('Add a floor plan that shows where each scene is') : null,
            $package->includes_branding ? __('Brand the tour with your logo and colours') : null,
            __('Publish the tour and share the link and website embed code'),
        ]));
        /** @var list<string> $deliverables */
        $deliverables = array_values(array_filter([
            __('A hosted, shareable virtual tour'),
            __('Embed code for your website'),
            $package->hosting_months ? trans_choice('{1} :count month of hosting|[2,*] :count months of hosting', $package->hosting_months, ['count' => $package->hosting_months]) : null,
        ]));
        $proposal->content = [
            ...$proposal->sections(),
            'solution' => $package->description ?? '',
            'scope' => $scope,
            'deliverables' => $deliverables,
            'timeline' => $package->delivery_days ? (string) __('The tour is delivered within :count days of the shoot.', ['count' => $package->delivery_days]) : '',
        ];
    }
}
