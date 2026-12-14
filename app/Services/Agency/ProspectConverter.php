<?php

namespace App\Services\Agency;

use App\Enums\ActivityType;
use App\Enums\ProspectStage;
use App\Models\Client;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Turns a won prospect into a client, once.
 */
class ProspectConverter
{
    public function __construct(protected CrmTimeline $timeline, protected ActivityLogger $activity) {}

    /**
     * Return the prospect's client, creating it if this is the first win.
     * The user is null when the business accepted a proposal themselves.
     */
    public function convert(Prospect $prospect, ?User $user): Client
    {
        if ($prospect->client_id !== null && ($existing = $prospect->client) !== null) {
            return $existing;
        }

        $client = DB::transaction(function () use ($prospect, $user): Client {
            $client = new Client($prospect->only(Client::CONTACT_FIELDS));
            $client->workspace_id = $prospect->workspace_id;
            $client->save();

            $prospect->forceFill(['client_id' => $client->id])->save();
            $this->timeline->changeStage($prospect, ProspectStage::Won, $user);
            $this->timeline->record($prospect, ActivityType::Converted, $user);

            return $client;
        });

        $prospect->setRelation('client', $client);
        $this->activity->log($prospect->workspace_id, $user, 'client.created', "Won {$client->name} as a client", $client);

        return $client;
    }
}
