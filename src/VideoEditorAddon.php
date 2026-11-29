<?php

namespace Klxm\VideoEditor;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Table;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaDeleted;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaDetailSidebar;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaListThumbnail;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaListToolbar;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\MediaPool\MediaPoolPermission;
use Redaxo\Core\Security\Permission;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;

use function filemtime;
use function in_array;
use function is_file;
use function json_encode;
use function Redaxo\Core\View\escape;
use function str_contains;
use function str_starts_with;
use function strripos;
use function substr_replace;
use function strtolower;

use const JSON_HEX_AMP;
use const JSON_HEX_APOS;
use const JSON_HEX_QUOT;
use const JSON_HEX_TAG;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Video editor: analyse, optimise, cut videos in the media pool, choose posters – with ffmpeg, jobs in the
 * background ({@see Worker}).
 */
final class VideoEditorAddon extends Addon
{
    /** Extensions that count as video */
    public const array VIDEO = ['mp4', 'm4v', 'mov', 'webm', 'mkv', 'ogv', 'avi'];

    /** Edit videos: optimise (as a new version), choose a poster, cancel jobs */
    public const string PERM = 'video_editor[]';
    /** Additionally: replace the original with the result (overwrites the file) */
    public const string PERM_REPLACE = 'video_editor[replace]';

    #[Override]
    public function install(): void
    {
        Table::get(Jobs::TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('filename', 'varchar(255)'))
            ->ensureColumn(new Column('kind', 'varchar(20)'))
            ->ensureColumn(new Column('params', 'text'))
            ->ensureColumn(new Column('status', 'varchar(10)'))
            ->ensureColumn(new Column('progress', 'tinyint(3) unsigned', false, '0'))
            ->ensureColumn(new Column('cancel', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('result', 'varchar(255)', true))
            ->ensureColumn(new Column('message', 'text', true))
            ->ensureColumn(new Column('log', 'mediumtext', true))
            ->ensureColumn(new Column('createuser', 'varchar(255)'))
            ->ensureColumn(new Column('createdate', 'datetime'))
            ->ensureColumn(new Column('startdate', 'datetime', true))
            ->ensureColumn(new Column('finishdate', 'datetime', true))
            ->ensureIndex(new Index('status', ['status']))
            ->ensureIndex(new Index('filename', ['filename']))
            ->ensure();

        Table::get(Links::TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('source', 'varchar(255)'))
            ->ensureColumn(new Column('target', 'varchar(255)'))
            ->ensureColumn(new Column('kind', 'varchar(20)'))
            ->ensureColumn(new Column('label', 'varchar(255)', true))
            ->ensureColumn(new Column('preset', 'varchar(20)', true))
            ->ensureColumn(new Column('lang', 'varchar(20)', true))
            ->ensureColumn(new Column('role', 'varchar(20)', true))
            ->ensureColumn(new Column('createdate', 'datetime'))
            ->ensureIndex(new Index('source', ['source']))
            ->ensureIndex(new Index('target', ['target']))
            ->ensure();
    }

    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: [Jobs::TABLE, Links::TABLE]);
    }

    #[Override]
    public function boot(): void
    {
        Permission::register(self::PERM, I18n::msg('video_editor_perm'));
        Permission::register(self::PERM_REPLACE, I18n::msg('video_editor_perm_replace'), Permission::OPTIONS);

        // clean up links and jobs of deleted media
        Extension::register(MediaDeleted::class, static function (MediaDeleted $ep): void {
            Links::forget($ep->media->fileName);
            Jobs::deleteFor($ep->media->fileName);
        });

        // website: subtitles of <video data-video-editor-tracks> by script instead of <track> (iOS 18, assets/tracks.js)
        if (!Core::isBackend()) {
            $script = $this->asset('tracks.js');
            Extension::register('OUTPUT_FILTER', static function (ExtensionPoint $ep) use ($script): string {
                $html = (string) $ep->subject;
                if (!str_contains($html, VideoEditor::TRACKS_ATTR) || str_contains($html, 'video_editor/tracks.js')) {
                    return $html;
                }
                $tag = '<script src="' . escape($script) . '" nonce="' . escape(Response::getNonce()) . '" defer></script>';
                $pos = strripos($html, '</body>');

                return false === $pos ? $html . $tag : substr_replace($html, $tag, $pos, 0);
            });
        }

        if (!Core::isBackend() || null === Core::getUser()) {
            return;
        }
        // on all pages: the media pool also opens as an overlay over other pages
        Asset::addCssFile($this->asset('video-editor.css'));
        Asset::addJsFile($this->asset('video-editor.js'), [Asset::JS_DEFERED => true]);

        if (str_starts_with(Request::get('page', 'string', ''), 'mediapool')) {
            // media list: open jobs as a notice at the top and on the video's thumbnail
            Extension::register(MediaListToolbar::class, static function (MediaListToolbar $ep): string {
                $user = Core::getUser();
                if (null === $user || 'media' !== ($ep->subpage ?? 'media')) {
                    return (string) $ep->subject;
                }
                $queue = Api::queue($user);

                return $ep->subject . '<p class="ve-queue" data-ve-queue="' . escape(Url::backendController(Api::getUrlParams())) . '" data-ve-done="'
                    . escape(I18n::msg('video_editor_queue_done')) . '"' . ('' === $queue['summary'] ? ' hidden' : '') . '><i class="rex-icon fa-solid fa-film" aria-hidden="true"></i> <span>'
                    . escape($queue['summary']) . '</span></p>';
            });
            Extension::register(MediaListThumbnail::class, static function (MediaListThumbnail $ep): string {
                if (!self::isVideo($ep->media)) {
                    return (string) $ep->subject;
                }
                $state = self::queueState()[$ep->media->fileName] ?? '';

                return $ep->subject . '<span class="ve-list-state" data-ve-state="' . escape($ep->media->fileName) . '"'
                    . ('' === $state ? ' hidden' : '') . '>' . escape($state) . '</span>';
            });
            Extension::register(MediaDetailSidebar::class, static function (MediaDetailSidebar $ep): string {
                $user = Core::getUser();

                // anyone who can open the medium may view it (preview, analysis) – editing only with permission
                return null !== $user && self::isVideo($ep->media)
                    ? self::panel($ep->media) . $ep->subject
                    : (string) $ep->subject;
            });
        }
    }

    /** @return array<string, string> state of open jobs per file (once per page request) */
    private static function queueState(): array
    {
        static $files = null;
        $user = Core::getUser();

        return $files ??= null !== $user ? Api::queue($user)['files'] : [];
    }

    /** May the user edit videos? */
    public static function allowed(User $user): bool
    {
        return $user->admin || $user->hasPerm(self::PERM);
    }

    /** May they see the video? Media permission for its category */
    public static function mayView(User $user, Media $media): bool
    {
        $perm = $user->getComplexPerm('media');

        return $user->admin || ($perm instanceof MediaPoolPermission && $perm->hasCategoryPerm($media->categoryId ?: null));
    }

    /** May they overwrite the original? */
    public static function mayReplace(User $user): bool
    {
        return $user->admin || (self::allowed($user) && $user->hasPerm(self::PERM_REPLACE));
    }

    public static function isVideo(Media $media): bool
    {
        return in_array(strtolower($media->getExtension()), self::VIDEO, true);
    }

    /** Placeholder in the sidebar of the media detail view – the script builds the editor */
    private static function panel(Media $media): string
    {
        $config = [
            'api' => Url::backendController(Api::getUrlParams()),
            'file' => $media->fileName,
            'i18n' => self::texts(),
        ];

        return '<section class="ve-panel" data-video-editor="'
            . escape(json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT))
            . '"><p class="ve-loading">' . escape(I18n::msg('video_editor_loading')) . '</p></section>';
    }

    /** @return array<string, string> */
    private static function texts(): array
    {
        $keys = ['title', 'loading', 'error', 'no_ffmpeg', 'score', 'optimize', 'optimize_title', 'poster', 'poster_title',
            'poster_take', 'poster_current', 'preview', 'mode_replace_denied', 'mode_replace_one', 'optimize_existing', 'optimize_count', 'cut', 'cut_title', 'cut_help', 'cut_timeline', 'cut_segment', 'cut_split', 'cut_in', 'cut_out', 'cut_remove', 'cut_undo', 'cut_reset', 'cut_play', 'cut_stop', 'cut_length', 'cut_method', 'cut_fast', 'cut_fast_text', 'cut_exact', 'cut_exact_text', 'cut_keys', 'cut_snap_note', 'cut_snap_none', 'tracks', 'track_add', 'track_edit', 'track_title', 'track_lang', 'track_role', 'track_role_subtitles', 'track_role_captions', 'track_role_chapters', 'track_label', 'track_cues', 'track_new_cue', 'track_from', 'track_to', 'track_text', 'track_set_start', 'track_set_end', 'track_jump', 'track_delete_cue', 'track_shift', 'track_shift_apply', 'track_import', 'track_save', 'track_remove', 'track_remove_confirm', 'track_none', 'track_list', 'track_keys', 'track_time_invalid', 'jobs', 'versions', 'source', 'cancel', 'retry', 'start', 'close', 'mode',
            'mode_version', 'mode_replace', 'mode_replace_note', 'recommended', 'fast', 'status_queued', 'status_running',
            'status_done', 'status_failed', 'status_canceled', 'open', 'apply', 'hints_none', 'duration', 'resolution',
            'bitrate', 'codec', 'faststart_yes', 'faststart_no', 'no_audio'];
        $list = [];
        foreach ($keys as $key) {
            $list[$key] = I18n::msg('video_editor_' . $key);
        }

        return $list;
    }

    private function asset(string $file): string
    {
        $path = $this->getPath('assets/' . $file);

        return $this->getAssetsUrl($file) . '?v=' . (is_file($path) ? filemtime($path) : '0');
    }
}
