<?php

namespace Klxm\VideoEditor;

use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\MediaPool\Media;

use function file_get_contents;
use function filemtime;
use function in_array;
use function is_file;
use function md5;
use function strtolower;

/**
 * Subtitles for the website (GET, public): delivers a WebVTT or SRT file from the media pool as text/vtt –
 * web servers often do not know the .vtt extension and send text/plain, which <track> rejects. Linked tracks go
 * out directly, other files are read, cleaned (only allowed WebVTT tags, SRT converted) and
 * cached.
 */
#[AsApiFunction('video_editor_track')]
final class TrackApi extends ApiFunction
{
    /** Extensions that are delivered */
    public const array EXT = ['vtt', 'srt'];

    protected bool $published = true;
    protected bool $requiresCsrfProtection = false;

    #[Override]
    public function execute(): Result
    {
        $media = Media::get(Request::get('file', 'string', ''));
        Response::cleanOutputBuffers();
        $source = null !== $media ? Path::media($media->fileName) : '';
        if (null === $media || !in_array(strtolower($media->getExtension()), self::EXT, true) || !is_file($source)) {
            self::notFound();
        }
        Response::setHeader('Cache-Control', 'public, max-age=86400');
        Response::setHeader('X-Content-Type-Options', 'nosniff');
        // linked tracks are already cleaned; other files (e.g. chosen in a block) are read first
        if ('vtt' === strtolower($media->getExtension()) && Links::isTrack($media->fileName)) {
            Response::sendFile($source, 'text/vtt; charset=utf-8');
            exit;
        }
        $cache = Path::addonCache('video_editor', 'tracks/' . md5($media->fileName . '|' . filemtime($source)) . '.vtt');
        if (!is_file($cache)) {
            $cues = Subtitles::parse((string) file_get_contents($source));
            if (null === $cues) {
                self::notFound();
            }
            File::put($cache, Subtitles::toVtt(Subtitles::clean($cues)));
        }
        Response::sendFile($cache, 'text/vtt; charset=utf-8');
        exit;
    }

    private static function notFound(): never
    {
        Response::setStatus(Response::HTTP_NOT_FOUND);
        Response::sendContent('', 'text/plain');
        exit;
    }

    public static function url(Media $track): string
    {
        return Url::frontendController([self::REQ_CALL_PARAM => 'video_editor_track', 'file' => $track->fileName, 'v' => $track->updateDate]);
    }
}
