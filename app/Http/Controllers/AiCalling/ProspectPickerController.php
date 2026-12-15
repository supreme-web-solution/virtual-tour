<?php

namespace App\Http\Controllers\AiCalling;

use App\Enums\ProspectStage;
use App\Models\Workspace;
use App\Services\Voice\VoiceProspectSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProspectPickerController extends AiCallingController
{
    /** A page of the workspace's prospects that can be called, for choosing who to ring. */
    public function __invoke(Request $request, Workspace $currentWorkspace, VoiceProspectSource $prospects): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stage' => ['nullable', Rule::enum(ProspectStage::class)],
            'no_email' => ['boolean'],
            'not_called' => ['boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);

        return response()->json($prospects->people($currentWorkspace, $filters, $page) + [
            // Only needed to build the filters, so sent with the first page.
            'searches' => $page === 1 ? $prospects->searches($currentWorkspace) : null,
            'stages' => $page === 1 ? ProspectStage::options() : null,
        ]);
    }
}
