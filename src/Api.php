<?php

namespace Klxm\VideoEditor;

use Closure;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;
use Redaxo\Core\Core;
use Redaxo\Core\Exception\UserMessageException;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Formatter;
use Throwable;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function strtolower;

/**
 * Video editor in the media pool (POST, with CSRF token): ?rex-api-call=video_editor.
 *
 *  - action=info      analysis, presets, jobs, versions and poster of a video
 *  - action=optimize  create a job (preset, mode version|replace)
 *  - action=poster    still frame at position `time` (seconds) as poster
 *  - action=cut       cut: `segments` (JSON [[start, end], …] in seconds that are kept), `exact` 0|1, mode
 *  - action=frames    thumbnails for the timeline
 *  - action=track     cues of a track (track)
 *  - action=track_parse   read and clean VTT/SRT content (content) – for loading into the editor
 *  - action=track_save    save a track (track empty = new, lang, role, label, cues JSON in ms)
 *  - action=track_delete  detach a track (and delete it if not used elsewhere)
 *  - action=cancel    cancel a job (job)
 *  - action=retry     retry a job (job)
 *  - action=jobs      only the jobs (for polling progress)
 *  - action=queue     queue for the media list (without file)
 */
#[AsApiFunction('video_editor')]
final class Api extends ApiFunction
{
    #[Override]
    public function execute(): Result
    {
        $data = self::handle(Core::requireUser());

        Response::cleanOutputBuffers();
        Response::setHeader('Cache-Control', 'no-store');
        Response::sendJson($data);
        exit;
    }

    /**
     * Evaluate a request (POST parameters) for a user – without output, so it can be tested.
     *
     * @return array<string, mixed>
     */
    public static function handle(User $user): array
    {
        try {
            if ('queue' === Request::post('action', 'string', '')) {
                return ['ok' => true] + self::queue($user);
            }
            $media = self::media($user);
            $action = Request::post('action', 'string', 'info');
            // viewing only is allowed without edit permission
            if (!in_array($action, ['info', 'jobs', 'track'], true) && !VideoEditorAddon::allowed($user)) {
                throw new UserMessageException(I18n::msg('video_editor_no_permission'));
            }
            $data = match ($action) {
                'info' => self::info($media, $user),
                'optimize' => self::optimize($media, $user),
                'cut' => self::cut($media, $user),
                'track' => ['cues' => self::trackOf($media, Request::post('track', 'string', ''))],
                'track_parse' => ['cues' => Subtitles::parse(Request::post('content', 'string', ''))
                    ?? throw new UserMessageException(I18n::msg('video_editor_track_parse_error'))],
                'track_save' => self::trackSave($media),
                'track_delete' => (static function () use ($media): array {
                    Tracks::remove($media, Request::post('track', 'string', ''));

                    return ['tracks' => Tracks::of($media->fileName)];
                })(),
                'frames' => [
                    'frames' => Frames::of($media, (float) (Ffmpeg::probe(Path::media($media->fileName))['format']['duration'] ?? 0)),
                    'keyframes' => Cut::keyframes(Path::media($media->fileName)),
                ],
                'poster' => ['poster' => self::posterItem(Poster::capture($media, Request::post('time', 'float', 0.0)))] + self::info($media, $user),
                'cancel' => self::job($media, static fn (int $id) => Jobs::cancel($id)),
                'retry' => self::job($media, static function (int $id): void {
                    Jobs::retry($id);
                    Worker::start();
                }),
                'jobs' => ['jobs' => self::jobs($media), 'versions' => self::versions($media)],
                default => throw new UserMessageException('Unbekannte Aktion.'),
            };
            $data = ['ok' => true] + $data;
        } catch (UserMessageException $e) {
            $data = ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $data = ['ok' => false, 'error' => Core::isDevMode() ? $e->getMessage() : I18n::msg('video_editor_error')];
        }

        return $data;
    }

    /**
     * Permissions: video_editor[] and media pool permission for the video's category.
     *
     * @throws UserMessageException
     */
    private static function media(User $user): Media
    {
        $media = Media::get(Request::post('file', 'string', ''));
        if (!$media || !VideoEditorAddon::isVideo($media)) {
            throw new UserMessageException(I18n::msg('video_editor_not_found'));
        }
        if (!VideoEditorAddon::mayView($user, $media)) {
            throw new UserMessageException(I18n::msg('video_editor_no_permission'));
        }

        return $media;
    }

    /** @return array<string, mixed> */
    private static function info(Media $media, User $user): array
    {
        $analysis = Ffmpeg::available() ? Analysis::of(Path::media($media->fileName), $media->getExtension()) : null;
        $recommended = array_map(static fn (array $h) => $h['preset'], $analysis->hints ?? []);
        $poster = Links::poster($media->fileName);

        return [
            'available' => Ffmpeg::available(),
            'canEdit' => VideoEditorAddon::allowed($user),
            'canReplace' => VideoEditorAddon::mayReplace($user),
            'version' => Ffmpeg::version(),
            'file' => $media->fileName,
            'url' => VideoEditor::versioned($media),
            // for editor and preview: with range requests so the browser can seek
            'stream' => StreamApi::url($media),
            'extension' => $media->getExtension(),
            'size' => Formatter::bytes($media->size),
            'analysis' => $analysis?->toArray(),
            'presets' => array_map(static fn (Preset $p) => [
                'id' => $p->value,
                'label' => $p->label(),
                'text' => $p->description(),
                'extension' => $p->extension() ?? $media->getExtension(),
                'replace' => null === $p->extension() || $p->extension() === $media->getExtension(),
                'recommended' => in_array($p->value, $recommended, true),
                'fast' => !$p->reencodes(),
            ], array_values(array_filter(Preset::cases(), static fn (Preset $p) => $p->supports($media->getExtension())))),
            'jobs' => self::jobs($media),
            'versions' => self::versions($media),
            'source' => Links::sourceOf($media->fileName),
            'poster' => null !== $poster && ($p = Media::get($poster)) ? self::posterItem($p) : null,
            'tracks' => array_map(static function (array $track): array {
                $file = Media::get($track['file']);

                return $track + ['url' => null !== $file ? TrackApi::url($file) : null];
            }, Tracks::of($media->fileName)),
            'lang' => Language::getCurrent()->code,
        ];
    }

    /**
     * @throws UserMessageException
     * @return array<string, mixed>
     */
    private static function optimize(Media $media, User $user): array
    {
        if (!Ffmpeg::available()) {
            throw new UserMessageException(I18n::msg('video_editor_no_ffmpeg'));
        }
        // several presets at once: one job per preset, they run one after another
        $ids = array_values(array_unique(array_filter(explode(',', Request::post('presets', 'string', Request::post('preset', 'string', ''))))));
        $presets = array_map(static fn (string $id) => Preset::tryFrom($id), $ids);
        if ([] === $presets || in_array(null, $presets, true)) {
            throw new UserMessageException(I18n::msg('video_editor_preset_unknown'));
        }
        foreach ($presets as $preset) {
            if (!$preset->supports($media->getExtension())) {
                throw new UserMessageException(I18n::msg('video_editor_preset_unknown'));
            }
        }
        $mode = 'replace' === Request::post('mode', 'string', 'version') ? 'replace' : 'version';
        if ('replace' === $mode && !VideoEditorAddon::mayReplace($user)) {
            throw new UserMessageException(I18n::msg('video_editor_mode_replace_denied'));
        }
        if ('replace' === $mode && 1 !== count($presets)) {
            throw new UserMessageException(I18n::msg('video_editor_mode_replace_one'));
        }
        foreach ($presets as $preset) {
            Jobs::add($media->fileName, 'optimize', ['preset' => $preset->value, 'mode' => $mode], $user);
        }
        Worker::start();

        return ['jobs' => self::jobs($media)];
    }

    /**
     * @throws UserMessageException
     * @return array<string, mixed>
     */
    private static function cut(Media $media, User $user): array
    {
        if (!Ffmpeg::available()) {
            throw new UserMessageException(I18n::msg('video_editor_no_ffmpeg'));
        }
        $duration = (float) (Ffmpeg::probe(Path::media($media->fileName))['format']['duration'] ?? 0);
        $segments = Cut::segments(Request::post('segments', 'string', ''), $duration);
        $exact = Request::post('exact', 'bool', false);
        $mode = 'replace' === Request::post('mode', 'string', 'version') ? 'replace' : 'version';
        if ('replace' === $mode && !VideoEditorAddon::mayReplace($user)) {
            throw new UserMessageException(I18n::msg('video_editor_mode_replace_denied'));
        }
        if ('replace' === $mode && Cut::extension($media->getExtension(), $exact) !== strtolower($media->getExtension())) {
            throw new UserMessageException(I18n::msg('video_editor_cut_replace_extension'));
        }
        // length as it will really be: fast makes each segment start at the keyframe before
        $label = Cut::label($exact ? $segments : Cut::snap($segments, Cut::keyframes(Path::media($media->fileName))));
        Jobs::add($media->fileName, 'cut', ['segments' => $segments, 'exact' => $exact, 'mode' => $mode, 'label' => $label], $user);
        Worker::start();

        return ['jobs' => self::jobs($media)];
    }

    /**
     * @throws UserMessageException
     * @return list<array{start: int, end: int, text: string, settings: string}>
     */
    private static function trackOf(Media $media, string $track): array
    {
        foreach (Tracks::of($media->fileName) as $item) {
            if ($item['file'] === $track) {
                return Tracks::read($track);
            }
        }
        throw new UserMessageException(I18n::msg('video_editor_not_found'));
    }

    /**
     * @throws UserMessageException
     * @return array<string, mixed>
     */
    private static function trackSave(Media $media): array
    {
        $cues = json_decode(Request::post('cues', 'string', '[]'), true);
        $cues = Subtitles::clean(is_array($cues) ? $cues : []);
        if ([] === $cues) {
            throw new UserMessageException(I18n::msg('video_editor_track_empty'));
        }
        $file = Tracks::save($media, Request::post('track', 'string', '') ?: null, Request::post('lang', 'string', ''),
            Request::post('role', 'string', 'subtitles'), Request::post('label', 'string', ''), $cues);

        return ['track' => $file, 'tracks' => Tracks::of($media->fileName)];
    }

    /**
     * @param Closure(int): void $action
     * @throws UserMessageException
     * @return array<string, mixed>
     */
    private static function job(Media $media, Closure $action): array
    {
        $job = Jobs::get(Request::post('job', 'int', 0));
        if (null === $job || $job['filename'] !== $media->fileName) {
            throw new UserMessageException(I18n::msg('video_editor_not_found'));
        }
        $action($job['id']);

        return ['jobs' => self::jobs($media)];
    }

    /** @return list<array<string, mixed>> */
    private static function jobs(Media $media): array
    {
        return array_map(static fn (array $job) => [
            'id' => $job['id'],
            'status' => $job['status'],
            'progress' => $job['progress'],
            'label' => Preset::tryFrom((string) ($job['params']['preset'] ?? ''))?->label() ?? (string) ($job['params']['label'] ?? $job['kind']),
            'mode' => (string) ($job['params']['mode'] ?? 'version'),
            'result' => $job['result'],
            'resultUrl' => $job['result'] ? self::detailUrl((string) $job['result']) : null,
            'message' => $job['message'],
            'date' => $job['createdate'],
            'user' => $job['createuser'],
        ], Jobs::forFile($media->fileName));
    }

    /**
     * Open jobs: summary and state per file – files only from categories the user may see.
     *
     * @return array{summary: string, files: array<string, string>}
     */
    public static function queue(User $user): array
    {
        $running = null;
        $waiting = 0;
        $files = [];
        foreach (Jobs::pending() as $job) {
            $state = Jobs::RUNNING === $job['status']
                ? I18n::msg('video_editor_queue_running', (string) $job['progress'])
                : I18n::msg('video_editor_queue_waiting');
            if (Jobs::RUNNING === $job['status']) {
                $running = $job['progress'];
            } else {
                ++$waiting;
            }
            $media = Media::get($job['filename']);
            if (null !== $media && VideoEditorAddon::mayView($user, $media)) {
                // running beats queued
                $files[$job['filename']] ??= $state;
            }
        }
        $parts = [];
        if (null !== $running) {
            $parts[] = I18n::msg('video_editor_queue_summary_running', (string) $running);
        }
        if ($waiting > 0) {
            $parts[] = I18n::msg(1 === $waiting ? 'video_editor_queue_summary_waiting_one' : 'video_editor_queue_summary_waiting', (string) $waiting);
        }

        return ['summary' => [] !== $parts ? I18n::msg('video_editor_queue', implode(', ', $parts)) : '', 'files' => $files];
    }

    /** @return list<array<string, mixed>> */
    private static function versions(Media $media): array
    {
        return array_map(static function (array $link): array {
            $target = Media::get($link['file']);

            return [
                'file' => $link['file'],
                'preset' => $link['preset']?->value,
                'label' => $link['preset']?->label() ?? $link['label'],
                'size' => $target ? Formatter::bytes($target->size) : '',
                'url' => self::detailUrl($link['file']),
            ];
        }, Links::of($media->fileName, Links::VERSION));
    }

    /** @return array<string, string> */
    private static function posterItem(Media $poster): array
    {
        return [
            'file' => $poster->fileName,
            'src' => $poster->getUrl() . '?v=' . $poster->updateDate,
            'thumb' => MediaManager::getUrl('rex_media_small', $poster->fileName, $poster->updateDate),
            'url' => self::detailUrl($poster->fileName),
        ];
    }

    private static function detailUrl(string $file): string
    {
        $media = Media::get($file);

        return Url::backendPage('mediapool/media', null !== $media ? ['file_id' => $media->id, 'rex_file_category' => $media->categoryId ?? 0] : []);
    }
}
