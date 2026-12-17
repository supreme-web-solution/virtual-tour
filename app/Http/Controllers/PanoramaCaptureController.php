<?php

namespace App\Http\Controllers;

use App\Enums\Entitlement;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Jobs\StitchPanoramaCapture;
use App\Models\PanoramaCapture;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shoot a 360° photo with the phone camera: start a capture, send the photos
 * one by one, then have them stitched.
 */
class PanoramaCaptureController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function index(Request $request): Response
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');

        return Inertia::render('capture/Index', [
            'captures' => PanoramaCapture::where('workspace_id', $workspace->id)
                ->where('status', '!=', PanoramaCapture::COLLECTING)
                ->with('asset:id,thumbnail_url')
                ->latest('id')
                ->limit(12)
                ->get()
                ->map(fn (PanoramaCapture $capture): array => $this->present($capture))
                ->values(),
            'minFrames' => (int) config('capture.min_frames'),
            'fieldOfView' => (int) config('capture.field_of_view'),
        ]);
    }

    public function store(Request $request, EntitlementService $entitlements): JsonResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        // Fail before they shoot thirty photos, not after.
        $entitlements->ensureCanAdd($workspace->id, Entitlement::StorageMb, 5 * 1024 * 1024);

        $capture = new PanoramaCapture(['name' => $data['name'], 'status' => PanoramaCapture::COLLECTING, 'frames' => []]);
        $capture->workspace_id = $workspace->id;
        $capture->user_id = $user->id;
        $capture->save();

        return response()->json(['id' => $capture->ulid], 201);
    }

    public function frame(Request $request, PanoramaCapture $capture): JsonResponse
    {
        $this->ensureCollecting($request, $capture);

        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg', 'max:4096', 'dimensions:min_width=480,min_height=640'],
            'index' => ['required', 'integer', 'min:0', 'max:'.((int) config('capture.max_frames') - 1)],
            'yaw' => ['required', 'numeric', 'between:-360,360'],
            'pitch' => ['required', 'numeric', 'between:-90,90'],
            'roll' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $file = sprintf('frame%02d.jpg', $data['index']);
        $request->file('photo')->storeAs($capture->folder(), $file, 'local');

        // A photo sent twice replaces the first.
        $frames = collect($capture->frames)->keyBy('file')->put($file, [
            'file' => $file,
            'yaw' => round((float) $data['yaw'], 2),
            'pitch' => round((float) $data['pitch'], 2),
            'roll' => round((float) $data['roll'], 2),
        ])->sortKeys()->values()->all();

        $capture->update(['frames' => $frames]);

        return response()->json(['count' => count($frames)]);
    }

    public function finish(Request $request, PanoramaCapture $capture): JsonResponse
    {
        $this->ensureCollecting($request, $capture);

        if (count($capture->frames ?? []) < (int) config('capture.min_frames')) {
            throw ValidationException::withMessages(['photo' => __('Take at least :count photos first.', ['count' => config('capture.min_frames')])]);
        }

        $capture->update(['status' => PanoramaCapture::STITCHING]);
        StitchPanoramaCapture::dispatch($capture);

        return response()->json($this->present($capture->refresh()), 202);
    }

    public function show(Request $request, PanoramaCapture $capture): JsonResponse
    {
        $this->ensureOwned($request, $capture);

        return response()->json($this->present($capture));
    }

    public function destroy(Request $request, PanoramaCapture $capture): JsonResponse
    {
        $this->ensureOwned($request, $capture);

        // The finished panorama stays in the media library.
        Storage::disk('local')->deleteDirectory($capture->folder());
        $capture->delete();

        return response()->json(['deleted' => true]);
    }

    protected function ensureOwned(Request $request, PanoramaCapture $capture): void
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($capture->workspace_id === $workspace->id, 404);
    }

    protected function ensureCollecting(Request $request, PanoramaCapture $capture): void
    {
        $this->ensureOwned($request, $capture);
        abort_unless($capture->status === PanoramaCapture::COLLECTING, 409);
    }

    /**
     * @return array{id: string, name: string, status: string, error: string|null, thumbnail_url: string|null, created_at: string|null}
     */
    protected function present(PanoramaCapture $capture): array
    {
        return [
            'id' => $capture->ulid,
            'name' => $capture->name,
            'status' => $capture->status,
            'error' => $capture->error,
            'thumbnail_url' => $capture->asset?->thumbnail_url,
            'created_at' => $capture->created_at?->toIso8601String(),
        ];
    }
}
