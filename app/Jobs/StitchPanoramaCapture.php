<?php

namespace App\Jobs;

use App\Models\PanoramaCapture;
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

        $path = $stitcher->stitch(Storage::disk('local')->path($this->capture->folder()), $this->capture->frames ?? []);
        $asset = $library->registerCapture($this->capture, $path);

        $this->capture->forceFill(['status' => PanoramaCapture::COMPLETED, 'media_asset_id' => $asset->id, 'error' => null])->save();
        Storage::disk('local')->deleteDirectory($this->capture->folder());
    }

    public function failed(?Throwable $exception): void
    {
        $this->capture->forceFill([
            'status' => PanoramaCapture::FAILED,
            'error' => __('The photos could not be joined into a 360° image. Try again, turning slowly from one spot.'),
        ])->save();
        Storage::disk('local')->deleteDirectory($this->capture->folder());
    }
}
