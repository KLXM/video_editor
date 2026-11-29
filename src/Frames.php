<?php

namespace Klxm\VideoEditor;

use Redaxo\Core\Filesystem\Dir;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\MediaPool\Media;

use function filemtime;
use function glob;
use function is_file;
use function md5;
use function sprintf;
use function time;

use const GLOB_ONLYDIR;

/**
 * Thumbnails for the cut editor's timeline: evenly distributed still frames, generated once and
 * cached (public under assets/addons/video_editor/frames, per file and modification date).
 */
final class Frames
{
    public const int COUNT = 16;

    /** @return list<string> URLs of the images, empty without ffmpeg */
    public static function of(Media $video, float $duration): array
    {
        $ffmpeg = Ffmpeg::binary();
        if (null === $ffmpeg || $duration <= 0) {
            return [];
        }
        $key = md5($video->fileName . '|' . $video->updateDate . '|' . $video->size);
        $dir = Path::addonAssets('video_editor', 'frames/' . $key);
        $files = [];
        for ($i = 0; $i < self::COUNT; ++$i) {
            $files[] = sprintf('%02d.jpg', $i);
        }

        if (!is_file($dir . '/' . $files[self::COUNT - 1])) {
            self::prune();
            Dir::create($dir);
            // one call: per image one input with fast seek (-ss before -i) and one output
            $args = [$ffmpeg, '-hide_banner', '-nostdin', '-y'];
            for ($i = 0; $i < self::COUNT; ++$i) {
                $at = ($i + 0.5) * $duration / self::COUNT;
                $args = [...$args, '-ss', sprintf('%.3F', $at), '-i', Path::media($video->fileName)];
            }
            for ($i = 0; $i < self::COUNT; ++$i) {
                $args = [...$args, '-map', $i . ':v:0', '-frames:v', '1', '-vf', 'scale=-2:72', '-q:v', '5', $dir . '/' . $files[$i]];
            }
            $result = Ffmpeg::run($args, 60);
            if (0 !== $result['code']) {
                return [];
            }
        }

        $urls = [];
        foreach ($files as $file) {
            $urls[] = Url::addonAssets('video_editor', 'frames/' . $key . '/' . $file);
        }

        return $urls;
    }

    /** Remove images that have not been regenerated for a week (replaced or deleted videos) */
    private static function prune(): void
    {
        foreach (glob(Path::addonAssets('video_editor', 'frames/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if ((int) filemtime($dir) < time() - 7 * 86_400) {
                Dir::delete($dir);
            }
        }
    }
}
