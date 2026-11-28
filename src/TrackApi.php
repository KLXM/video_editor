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
 * Untertitel für die Website (GET, öffentlich): liefert eine WebVTT- oder SRT-Datei aus dem Medienpool als text/vtt aus –
 * Webserver kennen die Endung .vtt oft nicht und schicken text/plain, das <track> ablehnt. Verknüpfte Spuren gehen
 * direkt raus, andere Dateien werden eingelesen, gesäubert (nur erlaubte WebVTT-Tags, SRT umgewandelt) und
 * zwischengespeichert.
 */
#[AsApiFunction('video_editor_track')]
final class TrackApi extends ApiFunction
{
    /** Endungen, die ausgeliefert werden */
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
        // verknüpfte Spuren sind schon gesäubert; andere Dateien (z. B. in einem Block gewählt) erst einlesen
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
