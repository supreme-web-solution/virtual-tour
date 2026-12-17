<?php

use App\Contracts\Media\MediaStorage;
use App\Enums\AssetSource;
use App\Jobs\StitchPanoramaCapture;
use App\Models\MediaAsset;
use App\Models\PanoramaCapture;
use App\Models\User;
use App\Services\Media\StoredAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakeMediaStorage;

beforeEach(function () {
    Storage::fake('local');
    $this->app->instance(MediaStorage::class, new FakeMediaStorage);
    config([
        'capture.enabled' => true,
        'capture.min_frames' => 2,
        'services.cloudinary.cloud_name' => 'c',
        'services.cloudinary.api_key' => 'k',
        'services.cloudinary.api_secret' => 's',
    ]);

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
});

/** Starts a capture and sends it this many photos. */
function shoot(int $frames = 2): PanoramaCapture
{
    test()->postJson(route('capture.store'), ['name' => 'Lobby'])->assertCreated();
    $capture = PanoramaCapture::sole();

    foreach (range(0, $frames - 1) as $index) {
        test()->post(route('capture.frames', $capture), [
            'photo' => UploadedFile::fake()->image("{$index}.jpg", 720, 1280),
            'index' => $index,
            'yaw' => $index * 30,
            'pitch' => 0,
            'roll' => 1,
        ], ['Accept' => 'application/json'])->assertOk();
    }

    return $capture->refresh();
}

test('the camera does not exist while it is switched off', function () {
    config(['capture.enabled' => false]);

    $this->get(route('capture.index'))->assertNotFound();
    $this->postJson(route('capture.store'), ['name' => 'Lobby'])->assertNotFound();
});

test('photos are collected and queued for stitching once there are enough', function () {
    Queue::fake();
    $capture = shoot(1);

    $this->postJson(route('capture.finish', $capture))->assertJsonValidationErrorFor('photo');
    Queue::assertNothingPushed();

    PanoramaCapture::query()->delete();
    $capture = shoot(2);
    $this->postJson(route('capture.finish', $capture))->assertStatus(202)->assertJsonPath('status', 'stitching');

    Queue::assertPushed(StitchPanoramaCapture::class, 1);
    expect($capture->frames)->toHaveCount(2);
    Storage::disk('local')->assertExists($capture->folder().'/frame01.jpg');
});

test('another workspace cannot see or add to a capture', function () {
    $capture = shoot(1);

    $this->actingAs(User::factory()->withWorkspace()->create());

    $this->getJson(route('capture.show', $capture))->assertNotFound();
    $this->postJson(route('capture.finish', $capture))->assertNotFound();
});

test('a stitched capture becomes the workspace own panorama and the photos are removed', function () {
    Queue::fake();
    $capture = shoot();
    $capture->update(['status' => PanoramaCapture::STITCHING]);
    $folder = Storage::disk('local')->path($capture->folder());

    Process::fake(function ($process) use ($folder) {
        // Stands in for the files Hugin would write.
        if (str_contains($process->command[0], 'nona')) {
            file_put_contents($folder.'/part0000.tif', 'x');
        }

        if ($process->command[0] === 'enblend' || str_ends_with($process->command[0], 'enblend')) {
            imagejpeg(imagecreatetruecolor(200, 100), $folder.'/panorama.jpg');
        }

        return Process::result();
    });

    $this->app->instance(MediaStorage::class, $storage = new class extends FakeMediaStorage
    {
        public string $uploaded = '';

        public function uploadFile(string $path, string $folder, string $resourceType): StoredAsset
        {
            $this->uploaded = (string) file_get_contents($path);

            return $this->assets[$this->put($folder.'/stitched', width: 6000, height: 3000)];
        }
    });

    app()->call([new StitchPanoramaCapture($capture->refresh()), 'handle']);

    $asset = MediaAsset::sole();
    expect($capture->refresh()->status)->toBe('completed')
        ->and($asset->source_type)->toBe(AssetSource::Upload)
        ->and($asset->isEquirectangular())->toBeTrue()
        ->and($storage->uploaded)->toContain('<GPano:ProjectionType>equirectangular</GPano:ProjectionType>');
    Storage::disk('local')->assertMissing($capture->folder().'/frame00.jpg');
    Process::assertRan(fn ($process) => str_contains($process->command[0], 'pto_var') && str_contains(implode(' ', $process->command), 'y1=30,p1=0,r1=1'));
});

test('a stitch that fails says so', function () {
    Queue::fake();
    $capture = shoot();
    $capture->update(['status' => PanoramaCapture::STITCHING]);
    Process::fake(['*' => Process::result(exitCode: 1)]);

    $job = new StitchPanoramaCapture($capture);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
    $job->failed(null);

    expect($capture->refresh()->status)->toBe('failed')->and($capture->error)->not->toBeNull();
});

test('a result with holes is refused instead of being saved', function () {
    Queue::fake();
    $capture = shoot();
    $capture->update(['status' => PanoramaCapture::STITCHING]);
    $folder = Storage::disk('local')->path($capture->folder());

    Process::fake(function ($process) use ($folder) {
        // The small preview comes out entirely see-through.
        if (in_array('PNG', $process->command, true)) {
            $image = imagecreatetruecolor(360, 180);
            imagesavealpha($image, true);
            imagealphablending($image, false);
            imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
            imagepng($image, $folder.'/preview.png');
        }

        return Process::result();
    });

    app()->call([new StitchPanoramaCapture($capture->refresh()), 'handle']);

    expect($capture->refresh()->status)->toBe('failed')
        ->and($capture->error)->toContain('whole room')
        ->and(MediaAsset::count())->toBe(0);
});
