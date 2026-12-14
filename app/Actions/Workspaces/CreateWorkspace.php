<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\SubscriptionService;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\DB;

/**
 * Creates a workspace (an agency) owned by the user and makes it their
 * current one. Starter credits go to the personal workspace only, so extra
 * workspaces can't be used to collect free credits.
 */
class CreateWorkspace
{
    public function __construct(
        protected CreditService $credits,
        protected SubscriptionService $subscriptions,
    ) {}

    public function handle(User $user, string $name, bool $isPersonal = false): Workspace
    {
        return DB::transaction(function () use ($user, $name, $isPersonal): Workspace {
            $workspace = Workspace::create([
                'name' => $name,
                'owner_id' => $user->id,
                'is_personal' => $isPersonal,
            ]);

            $workspace->addMember($user, WorkspaceRole::Owner);
            $user->flushWorkspaceRoles();
            $user->switchWorkspace($workspace);

            $starter = (int) config('ai.credits.starter_balance', 0);

            if ($isPersonal && $starter > 0) {
                $this->credits->grant($workspace->id, $starter, 'Starter credits');
            }

            $this->subscriptions->startDefault($workspace);

            return $workspace;
        });
    }
}
