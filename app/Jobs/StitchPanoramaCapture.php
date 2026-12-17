<?php

namespace App\Jobs;

use App\Models\PanoramaCapture;
use App\Services\Capture\CaptureHasGaps;
use App\Services\Capture\PanoramaStitcher;
use App\Services\Media\MediaLibraryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Turns a finished capture into a panorama in the media library, then removes
 * the separate photos.
 */
class StitchPanoramaCapture implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1700;

    public function __construct(public PanoramaCapture $capture)
    {
        $this->onConnection((string) config('queue.long_connection', 'redis-long'));
        $this->onQueue('video-rendering');
    }

    public function handle(PanoramaStitcher $stitcher, MediaLibraryService $library): void
    {
        if ($this->capture->status !== PanoramaCapture::STITCHING) {
            return;
        }

        try {
            $path = $stitcher->stitch(Storage::disk('local')->path($this->capture->folder()), $this->capture->frames ?? []);
        } catch (CaptureHasGaps) {
            $this->giveUp(__('The photos did not cover the whole room. Shoot again, taking every dot from one spot.'));

            return;
        }
        $asset = $library->registerCapture($this->capture, $path);

        $this->capture->forceFill(['status' => PanoramaCapture::COMPLETED, 'media_asset_id' => $asset->id, 'error' => null])->save();
        Storage::disk('local')->deleteDirectory($this->capture->folder());
    }

    public function failed(?Throwable $exception): void
    {
        $this->giveUp(__('The photos could not be joined into a 360° image. Try again, turning slowly from one spot.'));
    }

    protected function giveUp(string $message): void
    {
        $this->capture->forceFill(['status' => PanoramaCapture::FAILED, 'error' => $message])->save();
        Storage::disk('local')->deleteDirectory($this->capture->folder());
    }
}
