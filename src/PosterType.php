<?php

namespace Klxm\VideoEditor;

use Intervention\Image\Format;
use Override;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\MediaManager\AsMediaType;
use Redaxo\Core\MediaManager\Exception\MediaNotFoundException;
use Redaxo\Core\MediaManager\MediaContext;
use Redaxo\Core\MediaManager\MediaType;
use Redaxo\Core\MediaManager\NegotiatesFormat;

use function bin2hex;
use function dirname;
use function file_get_contents;
use function filesize;
use function in_array;
use function is_file;
use function max;
use function min;
use function mkdir;
use function random_bytes;
use function sprintf;
use function unlink;

/**
 * Media Manager type "video_editor_poster": thumbnail for videos without a chosen poster. For a video, ffmpeg
 * takes a typical still frame (at about 10 % of the duration, at least 1 s, at most 10 s; the "thumbnail" filter
 * skips fades), an image is only downscaled. At most 1600 px, AVIF/WebP depending on the browser; the Media
 * Manager stores the result.
 *
 *     MediaManager::getUrl('video_editor_poster', 'film.mp4')   // or VideoEditor::frameUrl('film.mp4')
 */
#[AsMediaType('video_editor_poster', maxSize: 1600)]
final readonly class PosterType implements MediaType, NegotiatesFormat
{
    public const string NAME = 'video_editor_poster';
    public const array VIDEO = ['mp4', 'm4v', 'webm', 'mov', 'ogv', 'mkv'];

    public function __construct(
        private int $maxSize,
    ) {}

    public function process(MediaContext $context): void
    {
        if (in_array($context->sourceFormat, self::VIDEO, true)) {
            $tmp = Path::addonCache('video_editor', 'poster-' . bin2hex(random_bytes(6)) . '.jpg');
            @mkdir(dirname($tmp), 0o775, true);
            try {
                if (!self::frame($context->sourcePath, $tmp, $this->maxSize)) {
                    throw new MediaNotFoundException('No video frame (ffmpeg missing or failed).');
                }
                $context->decode((string) file_get_contents($tmp));
            } finally {
                @unlink($tmp);
            }
        }
        $context->image->scaleDown($this->maxSize, $this->maxSize);
    }

    /** Typical still frame as JPEG to $target */
    private static function frame(string $video, string $target, int $maxWidth): bool
    {
        $ffmpeg = Ffmpeg::binary();
        if (null === $ffmpeg || !is_file($video)) {
            return false;
        }
        $duration = (float) (Ffmpeg::probe($video)['format']['duration'] ?? 0);
        $at = $duration > 0 ? min(10.0, max(1.0, $duration * 0.1), max(0.0, $duration - 0.5)) : 1.0;
        $result = Ffmpeg::run([$ffmpeg, '-nostdin', '-v', 'error', '-y', '-ss', sprintf('%.2F', $at), '-i', $video,
            '-vf', 'thumbnail=24,scale=\'min(' . $maxWidth . ',iw)\':-2', '-frames:v', '1', '-q:v', '3', $target], 20);
        if (0 !== $result['code'] || !is_file($target) || 0 === filesize($target)) {
            // very short videos: first frame
            $result = Ffmpeg::run([$ffmpeg, '-nostdin', '-v', 'error', '-y', '-i', $video, '-frames:v', '1', '-q:v', '3', $target], 20);
        }

        return 0 === $result['code'] && is_file($target) && filesize($target) > 0;
    }

    /** WebP only: encoding AVIF takes seconds on the first request */
    #[Override]
    public function negotiableFormats(): array
    {
        return [Format::WEBP];
    }
}
