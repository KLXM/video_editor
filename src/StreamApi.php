<?php

namespace Klxm\VideoEditor;

use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\MediaPool\Media;

use function session_status;
use function session_write_close;

use const PHP_SESSION_ACTIVE;

/**
 * Deliver the video for the editor (GET, backend only): with range requests so the browser can seek – even
 * if the web server delivers /media without range support. Read-only, hence without CSRF token.
 */
#[AsApiFunction('video_editor_stream')]
final class StreamApi extends ApiFunction
{
    protected bool $requiresCsrfProtection = false;

    #[Override]
    public function execute(): Result
    {
        $user = Core::requireUser();
        $media = Media::get(Request::get('file', 'string', ''));
        Response::cleanOutputBuffers();
        if (null === $media || !VideoEditorAddon::isVideo($media) || !VideoEditorAddon::mayView($user, $media) || !$media->fileExists()) {
            Response::setStatus(Response::HTTP_NOT_FOUND);
            Response::sendContent('', 'text/plain');
            exit;
        }
        // release the session immediately: otherwise every further request (each seek in the video is a range request)
        // waits for the previous one to finish – when dragging in the cut editor the picture then lags behind
        if (PHP_SESSION_ACTIVE === session_status()) {
            session_write_close();
        }
        Response::setHeader('Cache-Control', 'private, max-age=3600');
        Response::sendFile(Path::media($media->fileName), (string) $media->type);
        exit;
    }

    public static function url(Media $media): string
    {
        return Url::backendController([self::REQ_CALL_PARAM => 'video_editor_stream', 'file' => $media->fileName, 'v' => $media->updateDate]);
    }
}
