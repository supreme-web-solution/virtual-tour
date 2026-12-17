<?php

namespace App\Services\Capture;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Joins the phone photos into one 2:1 panorama with Hugin. The direction the
 * phone reported for each photo is the starting point, so plain walls with
 * nothing to match still land in the right place.
 */
class PanoramaStitcher
{
    /**
     * @param  string  $folder  Absolute path holding the photos.
     * @param  list<array{file: string, yaw: float, pitch: float, roll: float}>  $frames
     * @return string Absolute path of the finished JPEG.
     *
     * @throws RuntimeException
     */
    public function stitch(string $folder, array $frames): string
    {
        $width = (int) config('capture.width');
        $height = intdiv($width, 2);
        $positions = [];

        foreach ($frames as $index => $frame) {
            $positions[] = "y{$index}={$frame['yaw']},p{$index}={$frame['pitch']},r{$index}={$frame['roll']}";
        }

        $this->run($folder, ['pto_gen', '--projection=0', '--fov='.config('capture.field_of_view'), '-o', 'start.pto', ...array_column($frames, 'file')]);
        $this->run($folder, ['pto_var', '--set', implode(',', $positions), '-o', 'placed.pto', 'start.pto']);

        $project = 'placed.pto';

        // Fine alignment from matching details. A bare room may have none; the
        // phone's own angles are then used as they are.
        try {
            $this->run($folder, ['cpfind', '--prealigned', '-o', 'matched.pto', 'placed.pto']);
            $this->run($folder, ['cpclean', '-o', 'cleaned.pto', 'matched.pto']);
            $this->run($folder, ['pto_var', '--opt', 'y,p,r,v', '-o', 'variables.pto', 'cleaned.pto']);
            $this->run($folder, ['autooptimiser', '-n', '-o', 'aligned.pto', 'variables.pto']);
            $project = 'aligned.pto';
        } catch (RuntimeException $exception) {
            report($exception);
        }

        $this->run($folder, ['pano_modify', '--projection=2', '--fov=360x180', "--canvas={$width}x{$height}", '-o', 'final.pto', $project]);
        $this->run($folder, ['nona', '-m', 'TIFF_m', '-o', 'part', 'final.pto']);

        $parts = array_map('basename', glob($folder.'/part*.tif') ?: []);

        if ($parts === []) {
            throw new RuntimeException('Hugin produced no image parts.');
        }

        $this->run($folder, ['enblend', '--wrap=horizontal', "-f{$width}x{$height}", '--compression=90', '-o', 'panorama.jpg', ...$parts]);

        return $folder.'/panorama.jpg';
    }

    /**
     * @param  list<string>  $command
     */
    protected function run(string $folder, array $command): void
    {
        $bin = config('capture.bin');

        if (filled($bin)) {
            $command[0] = rtrim((string) $bin, '/\\').DIRECTORY_SEPARATOR.$command[0];
        }

        $result = Process::path($folder)->timeout(900)->run($command);

        if ($result->failed()) {
            throw new RuntimeException(basename($command[0]).' failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 400));
        }
    }
}
