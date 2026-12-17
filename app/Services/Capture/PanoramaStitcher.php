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
    /** Share of the picture that may be left uncovered. */
    private const MAX_EMPTY = 0.03;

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

            // Bad matches show up as an impossible lens; keep the phone's angles then.
            if ($this->lensIsPlausible($folder.'/aligned.pto')) {
                $project = 'aligned.pto';
            }
        } catch (RuntimeException $exception) {
            report($exception);
        }

        $this->run($folder, ['pano_modify', '--projection=2', '--fov=360x180', "--canvas={$width}x{$height}", '-o', 'final.pto', $project]);
        $this->ensureNoGaps($folder);
        $this->run($folder, ['nona', '-m', 'TIFF_m', '-o', 'part', 'final.pto']);

        $parts = array_map('basename', glob($folder.'/part*.tif') ?: []);

        if ($parts === []) {
            throw new RuntimeException('Hugin produced no image parts.');
        }

        $this->run($folder, ['enblend', '--wrap=horizontal', "-f{$width}x{$height}", '--compression=90', '-o', 'panorama.jpg', ...$parts]);

        return $folder.'/panorama.jpg';
    }

    /**
     * Matching may fine-tune the field of view, but not change it wildly.
     */
    protected function lensIsPlausible(string $project): bool
    {
        if (! is_file($project) || ! preg_match('/^i .*? v([0-9.]+)/m', (string) file_get_contents($project), $match)) {
            return true;
        }

        $expected = (float) config('capture.field_of_view');

        return abs((float) $match[1] - $expected) <= $expected * 0.25;
    }

    /**
     * Draws a tiny preview of the final layout and refuses one with holes.
     *
     * @throws CaptureHasGaps
     */
    protected function ensureNoGaps(string $folder): void
    {
        $this->run($folder, ['pano_modify', '--canvas=360x180', '-o', 'small.pto', 'final.pto']);
        $this->run($folder, ['nona', '-m', 'PNG', '-o', 'preview', 'small.pto']);

        $image = is_file($folder.'/preview.png') ? imagecreatefrompng($folder.'/preview.png') : false;

        if ($image === false) {
            return;
        }

        $empty = $total = 0;

        for ($y = 0; $y < imagesy($image); $y += 3) {
            for ($x = 0; $x < imagesx($image); $x += 3) {
                $total++;
                // GD's alpha runs from 0 (solid) to 127 (clear).
                $empty += imagecolorsforindex($image, (int) imagecolorat($image, $x, $y))['alpha'] > 100 ? 1 : 0;
            }
        }

        if ($empty / max(1, $total) > self::MAX_EMPTY) {
            throw new CaptureHasGaps('The panorama has holes in it.');
        }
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
