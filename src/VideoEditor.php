<?php

namespace Klxm\VideoEditor;

use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\MediaPool\Media;

use function array_key_last;
use function count;
use function filemtime;
use function file_get_contents;
use function in_array;
use function is_file;
use function is_string;
use function ksort;
use function md5;
use function Redaxo\Core\View\escape;
use function strtolower;
use function substr;

/**
 * Public interface for templates, modules and other add-ons (e.g. fluid): what the video editor knows about a
 * video – poster and web versions.
 *
 *     echo VideoEditor::html('film.mov');                 // complete <video> with poster, versions, subtitles
 *     echo VideoEditor::html('loop.mp4', ['background' => true]);
 *
 *     $poster = VideoEditor::poster('film.mov');          // Media|null
 *     foreach (VideoEditor::sources('film.mov') as $s) {  // best source first
 *         echo '<source src="' . $s['url'] . '" type="' . $s['type'] . '">';
 *     }
 *     VideoEditor::tracks('film.mov');                    // subtitles and chapters
 *     VideoEditor::trackUrl('film.de.srt');               // any .vtt/.srt as WebVTT
 *     VideoEditor::transcript('film.de.vtt');             // text for the video (paragraphs)
 *     VideoEditor::frameUrl('film.mov');                  // still frame as poster (ffmpeg)
 *
 * To check whether the add-on is present: class_exists(\Klxm\VideoEditor\VideoEditor::class).
 */
final class VideoEditor
{
    /** Marker of a <video> whose <track> elements assets/tracks.js takes over (iOS 18 fails videos with tracks) */
    public const string TRACKS_ATTR = 'data-video-editor-tracks';

    /** Versions for delivery on the web – others (muted, volume …) remain separate media */
    /** Most recently chosen poster of the video */
    public static function poster(string $file): ?Media
    {
        $poster = Links::poster($file);

        return null !== $poster ? Media::get($poster) : null;
    }

    /**
     * Sources for <video> in the order the browser should check them: smaller MP4 web versions with
     * media query for narrow screens (480p up to 640 px, 720p up to 1280 px width), then the WebM version, then the
     * largest MP4 version – without an MP4 version the original. Every URL carries a version value (versioned()). With $small (e.g. for background videos) 1080p and
     * WebM are left out, provided there is a smaller version.
     *
     * @return list<array{file: string, url: string, type: string, media: string}>
     */
    public static function sources(string $file, bool $small = false): array
    {
        $original = Media::get($file);
        if (null === $original) {
            return [];
        }
        $webm = null;
        $mp4 = [];
        foreach (Links::of($file, Links::VERSION) as $link) {
            if (Preset::Webm === $link['preset']) {
                $webm ??= $link['file'];
            } elseif (null !== ($height = $link['preset']?->height())) {
                // per height the newest version (Links::of returns newest first)
                $mp4[$height] ??= $link['file'];
            }
        }
        ksort($mp4);
        if ($small && count($mp4) > 1) {
            unset($mp4[1080]);
        }
        $largest = array_key_last($mp4);
        // the WebM version is 1080p – for small sources only if there is no smaller MP4 version
        if ($small && null !== $largest && $largest < 1080) {
            $webm = null;
        }

        $files = [];
        foreach ($mp4 as $height => $name) {
            if ($height !== $largest) {
                $files[] = [$name, '(max-width: ' . ($height <= 480 ? 640 : 1280) . 'px)'];
            }
        }
        if (null !== $webm) {
            $files[] = [$webm, ''];
        }
        $files[] = [null !== $largest ? $mp4[$largest] : $file, ''];

        $sources = [];
        foreach ($files as [$name, $media]) {
            $item = Media::get($name);
            if (null !== $item) {
                $sources[] = ['file' => $item->fileName, 'url' => self::versioned($item), 'type' => (string) $item->type, 'media' => $media];
            }
        }

        return $sources;
    }

    /**
     * URL of a video with a version value from the file date: if a file is replaced (re-cut, re-encoded),
     * it gets a new URL – browsers, Safari above all, otherwise keep videos cached for a long time.
     */
    public static function versioned(Media $media): string
    {
        $file = Path::media($media->fileName);

        return $media->getUrl() . (is_file($file) ? '?v=' . substr(md5((string) filemtime($file)), 0, 8) : '');
    }

    /**
     * Edit URL with the placeholder __FILE__ for the file name – for scripts in which the selection
     * changes (media fields). Null if the logged-in user may not edit videos; the media category
     * is then checked by the media pool itself.
     */
    public static function editUrlTemplate(): ?string
    {
        $user = Core::getUser();

        return null !== $user && VideoEditorAddon::allowed($user) ? Url::backendPage('mediapool/media', ['file_name' => '__FILE__']) : null;
    }

    /**
     * Subtitles and chapters of the video, subtitles first.
     *
     * @return list<array{file: string, url: string, lang: string, kind: string, label: string}>
     */
    public static function tracks(string $file): array
    {
        $list = [];
        foreach (Tracks::of($file) as $track) {
            $media = Media::get($track['file']);
            if (null !== $media) {
                $list[] = ['file' => $media->fileName, 'url' => TrackApi::url($media), 'lang' => $track['lang'], 'kind' => $track['role'], 'label' => $track['name']];
            }
        }

        return $list;
    }

    /**
     * URL of a subtitle or chapter file (.vtt or .srt) from the media pool as cleaned WebVTT – also for
     * files not linked to a video (e.g. chosen in a block). Null if the file does not exist.
     */
    public static function trackUrl(string $file): ?string
    {
        $media = '' !== $file ? Media::get($file) : null;

        return null !== $media && in_array(strtolower($media->getExtension()), TrackApi::EXT, true) ? TrackApi::url($media) : null;
    }

    /**
     * "Text zum Video" from a subtitle file: paragraphs after pauses of 2 s or more.
     *
     * @return list<string>
     */
    public static function transcript(string $trackFile): array
    {
        $media = '' !== $trackFile ? Media::get($trackFile) : null;
        if (null === $media || !in_array(strtolower($media->getExtension()), TrackApi::EXT, true) || !is_file($path = Path::media($media->fileName))) {
            return [];
        }

        return Subtitles::transcript(Subtitles::parse((string) file_get_contents($path)) ?? []);
    }

    /**
     * Automatic thumbnail (still frame via ffmpeg, Media Manager type "video_editor_poster") – for videos without
     * a chosen poster. Null without ffmpeg.
     */
    public static function frameUrl(string $file): ?string
    {
        return '' !== $file && null !== Media::get($file) && Ffmpeg::available() ? MediaManager::getUrl(PosterType::NAME, $file) : null;
    }

    /**
     * Complete <video> element.
     *
     * Options:
     *  - background (bool)  muted, autoplay, loop, without controls and subtitles; smaller version
     *  - captions (bool|string)  switch subtitles on right away: true = page language, or a language code
     *  - poster (string|false)   different poster (file name) or none
     *  - preload (string)        metadata (default), none, auto
     *  - label (string)          accessible name (aria-label)
     *  - class (string)          CSS class
     *
     * @param array{background?: bool, captions?: bool|string, poster?: string|false, preload?: string, label?: string, class?: string} $options
     */
    public static function html(string $file, array $options = []): string
    {
        $video = Media::get($file);
        if (null === $video) {
            return '';
        }
        $background = (bool) ($options['background'] ?? false);
        $posterOption = $options['poster'] ?? null;
        $poster = false === $posterOption ? null : (is_string($posterOption) && '' !== $posterOption ? Media::get($posterOption) : self::poster($file));
        $preload = in_array($options['preload'] ?? '', ['none', 'metadata', 'auto'], true) ? $options['preload'] : 'metadata';

        $attributes = $background
            ? ' muted autoplay loop playsinline disablepictureinpicture aria-hidden="true"'
            : ' controls playsinline preload="' . $preload . '"';
        if (null !== $poster) {
            $attributes .= ' poster="' . escape(self::versioned($poster)) . '"';
        }
        if (!$background && isset($options['label']) && '' !== $options['label']) {
            $attributes .= ' aria-label="' . escape($options['label']) . '"';
        }
        if (isset($options['class']) && '' !== $options['class']) {
            $attributes .= ' class="' . escape($options['class']) . '"';
        }

        $html = '<video' . $attributes . '>';
        foreach (self::sources($file, $background) as $source) {
            $html .= '<source src="' . escape($source['url']) . '" type="' . escape($source['type']) . '"'
                . ('' !== $source['media'] ? ' media="' . escape($source['media']) . '"' : '') . '>';
        }
        if (!$background && [] !== ($tracks = self::tracks($file))) {
            $html = '<video ' . self::TRACKS_ATTR . substr($html, 6);   // marker for assets/tracks.js
            $captions = $options['captions'] ?? false;
            $wanted = true === $captions ? Language::getCurrent()->code : (is_string($captions) ? strtolower($captions) : null);
            $on = false;
            foreach ($tracks as $track) {
                $default = !$on && null !== $wanted && 'chapters' !== $track['kind'] && $track['lang'] === $wanted;
                $on = $on || $default;
                $html .= '<track kind="' . escape($track['kind']) . '" src="' . escape($track['url']) . '" srclang="' . escape($track['lang'])
                    . '" label="' . escape($track['label']) . '"' . ($default ? ' default' : '') . '>';
            }
        }

        return $html . '</video>';
    }

    /**
     * URL of the video editor's API (with CSRF token) for scripts of other add-ons, e.g. an editor that sets a
     * still frame as poster (POST action=poster, file, time). Null if the logged-in user may not edit
     * videos; the API checks media category and permissions itself on every call.
     */
    public static function apiUrl(): ?string
    {
        $user = Core::getUser();

        return null !== $user && VideoEditorAddon::allowed($user) ? Url::backendController(Api::getUrlParams()) : null;
    }

    /** Edit a video in the media pool (backend) – null if the logged-in user may not */
    public static function editUrl(string $file): ?string
    {
        $user = Core::getUser();
        $media = Media::get($file);
        if (null === $user || null === $media || !VideoEditorAddon::allowed($user) || !VideoEditorAddon::isVideo($media)) {
            return null;
        }
        if (!VideoEditorAddon::mayView($user, $media)) {
            return null;
        }

        return Url::backendPage('mediapool/media', ['file_id' => $media->id, 'rex_file_category' => $media->categoryId ?? 0]);
    }
}
