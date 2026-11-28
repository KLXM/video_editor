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
 * Öffentliche Schnittstelle für Templates, Module und andere AddOns (z. B. fluid): was der Video-Editor zu einem
 * Video weiß – Poster und Web-Fassungen.
 *
 *     echo VideoEditor::html('film.mov');                 // fertiges <video> mit Poster, Fassungen, Untertiteln
 *     echo VideoEditor::html('loop.mp4', ['background' => true]);
 *
 *     $poster = VideoEditor::poster('film.mov');          // Media|null
 *     foreach (VideoEditor::sources('film.mov') as $s) {  // beste Quelle zuerst
 *         echo '<source src="' . $s['url'] . '" type="' . $s['type'] . '">';
 *     }
 *     VideoEditor::tracks('film.mov');                    // Untertitel und Kapitel
 *     VideoEditor::trackUrl('film.de.srt');               // beliebige .vtt/.srt als WebVTT
 *     VideoEditor::transcript('film.de.vtt');             // Text zum Video (Absätze)
 *     VideoEditor::frameUrl('film.mov');                  // Standbild als Poster (ffmpeg)
 *
 * Wer prüfen will, ob das AddOn da ist: class_exists(\Klxm\VideoEditor\VideoEditor::class).
 */
final class VideoEditor
{
    /** Fassungen für die Auslieferung im Web – andere (stumm, Lautstärke …) bleiben eigenständige Medien */
    /** Zuletzt gewähltes Poster des Videos */
    public static function poster(string $file): ?Media
    {
        $poster = Links::poster($file);

        return null !== $poster ? Media::get($poster) : null;
    }

    /**
     * Quellen für <video> in der Reihenfolge, in der der Browser sie prüfen soll: kleinere MP4-Web-Fassungen mit
     * Media-Query für schmale Bildschirme (480p bis 640 px, 720p bis 1280 px Breite), dann die WebM-Fassung, dann die
     * größte MP4-Fassung – ohne MP4-Fassung das Original. Jede Adresse trägt einen Versionswert (versioned()). Mit $small (etwa für Hintergrundvideos) bleiben 1080p und
     * WebM weg, sofern es eine kleinere Fassung gibt.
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
                // je Höhe die neueste Fassung (Links::of liefert neueste zuerst)
                $mp4[$height] ??= $link['file'];
            }
        }
        ksort($mp4);
        if ($small && count($mp4) > 1) {
            unset($mp4[1080]);
        }
        $largest = array_key_last($mp4);
        // die WebM-Fassung hat 1080p – für kleine Quellen nur, wenn es keine kleinere MP4-Fassung gibt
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
     * Adresse eines Videos mit Versionswert aus dem Dateidatum: Wird eine Datei ersetzt (neu geschnitten, neu kodiert),
     * bekommt sie eine neue Adresse – Browser, allen voran Safari, halten Videos sonst lange im Cache.
     */
    public static function versioned(Media $media): string
    {
        $file = Path::media($media->fileName);

        return $media->getUrl() . (is_file($file) ? '?v=' . substr(md5((string) filemtime($file)), 0, 8) : '');
    }

    /**
     * Adresse zum Bearbeiten mit dem Platzhalter __FILE__ für den Dateinamen – für Skripte, in denen sich die Auswahl
     * ändert (Medienfelder). Null, wenn der angemeldete Benutzer keine Videos bearbeiten darf; die Medienkategorie
     * prüft dann der Medienpool selbst.
     */
    public static function editUrlTemplate(): ?string
    {
        $user = Core::getUser();

        return null !== $user && VideoEditorAddon::allowed($user) ? Url::backendPage('mediapool/media', ['file_name' => '__FILE__']) : null;
    }

    /**
     * Untertitel und Kapitel des Videos, Untertitel zuerst.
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
     * Adresse einer Untertitel- oder Kapiteldatei (.vtt oder .srt) aus dem Medienpool als gesäubertes WebVTT – auch für
     * Dateien, die nicht mit einem Video verknüpft sind (z. B. in einem Block gewählt). Null, wenn es die Datei nicht gibt.
     */
    public static function trackUrl(string $file): ?string
    {
        $media = '' !== $file ? Media::get($file) : null;

        return null !== $media && in_array(strtolower($media->getExtension()), TrackApi::EXT, true) ? TrackApi::url($media) : null;
    }

    /**
     * „Text zum Video“ aus einer Untertiteldatei: Absätze nach Pausen ab 2 s.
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
     * Automatisches Vorschaubild (Standbild per ffmpeg, Media-Manager-Typ „video_editor_poster“) – für Videos ohne
     * gewähltes Poster. Null ohne ffmpeg.
     */
    public static function frameUrl(string $file): ?string
    {
        return '' !== $file && null !== Media::get($file) && Ffmpeg::available() ? MediaManager::getUrl(PosterType::NAME, $file) : null;
    }

    /**
     * Fertiges <video>-Element.
     *
     * Optionen:
     *  - background (bool)  stumm, automatisch, in Schleife, ohne Bedienelemente und Untertitel; kleinere Fassung
     *  - captions (bool|string)  Untertitel gleich einschalten: true = Sprache der Seite, oder ein Kürzel
     *  - poster (string|false)   anderes Poster (Dateiname) oder keines
     *  - preload (string)        metadata (Standard), none, auto
     *  - label (string)          zugänglicher Name (aria-label)
     *  - class (string)          CSS-Klasse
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
        if (!$background) {
            $captions = $options['captions'] ?? false;
            $wanted = true === $captions ? Language::getCurrent()->code : (is_string($captions) ? strtolower($captions) : null);
            $on = false;
            foreach (self::tracks($file) as $track) {
                $default = !$on && null !== $wanted && 'chapters' !== $track['kind'] && $track['lang'] === $wanted;
                $on = $on || $default;
                $html .= '<track kind="' . escape($track['kind']) . '" src="' . escape($track['url']) . '" srclang="' . escape($track['lang'])
                    . '" label="' . escape($track['label']) . '"' . ($default ? ' default' : '') . '>';
            }
        }

        return $html . '</video>';
    }

    /**
     * Adresse der API des Video-Editors (mit CSRF-Token) für Skripte anderer AddOns, z. B. einen Editor, der ein
     * Standbild als Poster setzt (POST action=poster, file, time). Null, wenn der angemeldete Benutzer keine Videos
     * bearbeiten darf; Medienkategorie und Rechte prüft die API bei jedem Aufruf selbst.
     */
    public static function apiUrl(): ?string
    {
        $user = Core::getUser();

        return null !== $user && VideoEditorAddon::allowed($user) ? Url::backendController(Api::getUrlParams()) : null;
    }

    /** Video im Medienpool bearbeiten (Backend) – null, wenn der angemeldete Benutzer es nicht darf */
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
