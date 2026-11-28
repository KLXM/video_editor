<?php

namespace Klxm\VideoEditor;

use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\MediaManager\AsMediaType;
use Redaxo\Core\MediaManager\Exception\MediaNotFoundException;
use Redaxo\Core\MediaManager\MediaContext;
use Redaxo\Core\MediaManager\MediaType;
use Redaxo\Core\MediaManager\NegotiatesFormat;
use Redaxo\Core\MediaManager\NegotiatesImageFormats;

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
 * Media-Manager-Typ „video_editor_poster“: Vorschaubild für Videos ohne gewähltes Poster. Bei einem Video nimmt
 * ffmpeg ein typisches Standbild (bei etwa 10 % der Laufzeit, mindestens 1 s, höchstens 10 s; der Filter „thumbnail“
 * überspringt Abblenden), ein Bild wird nur verkleinert. Höchstens 1600 px, AVIF/WebP je nach Browser; der Media
 * Manager speichert das Ergebnis.
 *
 *     MediaManager::getUrl('video_editor_poster', 'film.mp4')   // oder VideoEditor::frameUrl('film.mp4')
 */
#[AsMediaType('video_editor_poster', maxSize: 1600)]
final readonly class PosterType implements MediaType, NegotiatesFormat
{
    use NegotiatesImageFormats;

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

    /** Typisches Standbild als JPEG nach $target */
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
            // sehr kurze Videos: erstes Bild
            $result = Ffmpeg::run([$ffmpeg, '-nostdin', '-v', 'error', '-y', '-i', $video, '-frames:v', '1', '-q:v', '3', $target], 20);
        }

        return 0 === $result['code'] && is_file($target) && filesize($target) > 0;
    }
}
