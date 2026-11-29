<?php

namespace Klxm\VideoEditor;

use Redaxo\Core\Translation\I18n;

use function in_array;
use function strtolower;

/**
 * Fixed presets for ffmpeg – no freely entered commands. All also run with ffmpeg 4.4.
 */
enum Preset: string
{
    case Web1080 = 'web1080';
    case Web720 = 'web720';
    case Web480 = 'web480';
    case Archive = 'archive';
    case Webm = 'webm';
    case Faststart = 'faststart';
    case Mute = 'mute';
    case Loudnorm = 'loudnorm';

    public function label(): string
    {
        return I18n::msg('video_editor_preset_' . $this->value);
    }

    public function description(): string
    {
        return I18n::msg('video_editor_preset_' . $this->value . '_text');
    }

    /** File extension of the result; null = same as the source */
    public function extension(): ?string
    {
        return match ($this) {
            self::Webm => 'webm',
            self::Faststart, self::Mute, self::Loudnorm => null,
            default => 'mp4',
        };
    }

    /** Height in pixels for the web versions (MP4), otherwise null */
    public function height(): ?int
    {
        return match ($this) {
            self::Web1080 => 1080,
            self::Web720 => 720,
            self::Web480 => 480,
            default => null,
        };
    }

    /** Usable for this source? (faststart only for MP4 containers) */
    public function supports(string $sourceExtension): bool
    {
        return match ($this) {
            self::Faststart => in_array(strtolower($sourceExtension), ['mp4', 'm4v', 'mov'], true),
            self::Mute, self::Loudnorm => in_array(strtolower($sourceExtension), ['mp4', 'm4v', 'mov', 'webm', 'mkv'], true),
            default => true,
        };
    }

    /** Is the result re-encoded (takes time) or only remuxed (fast)? */
    public function reencodes(): bool
    {
        return !in_array($this, [self::Faststart, self::Mute], true);
    }

    /**
     * Scale filter for "<height>p": afterwards the video fits into a square with the long side of a 16:9 image
     * of this height (1080 → 1920). Landscape becomes at most 1920 × 1080, portrait at most 1080 × 1920 – previously
     * portrait was limited by height and shrank to 607 × 1080. Smaller videos stay unchanged
     * ("min(iw, …)"), force_divisible_by=2 keeps the dimensions even (libx264/4:2:0).
     */
    public static function scale(int $height): string
    {
        $long = self::longSide($height);

        return "scale='min(iw," . $long . ")':'min(ih," . $long . ")':force_original_aspect_ratio=decrease:force_divisible_by=2:flags=lanczos";
    }

    /** Long side of a 16:9 image with this height, even (1080 → 1920, 480 → 854) */
    public static function longSide(int $height): int
    {
        return (int) (2 * round($height * 16 / 9 / 2));
    }

    /**
     * Arguments between input and output.
     *
     * @return list<string>
     */
    public function args(): array
    {
        $h264 = static fn (int $height, int $crf, string $speed, string $audio) => [
            '-map', '0:v:0', '-map', '0:a:0?',
            '-vf', self::scale($height) . ',format=yuv420p',
            '-c:v', 'libx264', '-preset', $speed, '-crf', (string) $crf, '-profile:v', 'high',
            '-c:a', 'aac', '-b:a', $audio, '-ac', '2',
            '-movflags', '+faststart',
        ];

        return match ($this) {
            self::Web1080 => $h264(1080, 23, 'medium', '128k'),
            self::Web720 => $h264(720, 24, 'medium', '128k'),
            self::Web480 => $h264(480, 25, 'medium', '96k'),
            self::Archive => [
                '-map', '0:v:0', '-map', '0:a:0?',
                '-vf', 'format=yuv420p',
                '-c:v', 'libx264', '-preset', 'slow', '-crf', '18', '-profile:v', 'high',
                '-c:a', 'aac', '-b:a', '192k',
                '-movflags', '+faststart',
            ],
            self::Webm => [
                '-map', '0:v:0', '-map', '0:a:0?',
                '-vf', self::scale(1080) . ',format=yuv420p',
                '-c:v', 'libvpx-vp9', '-crf', '33', '-b:v', '0', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2',
                '-c:a', 'libopus', '-b:a', '96k',
            ],
            self::Faststart => ['-map', '0', '-c', 'copy', '-movflags', '+faststart'],
            self::Mute => ['-map', '0:v', '-c', 'copy', '-an', '-movflags', '+faststart'],
            self::Loudnorm => [
                '-map', '0:v:0', '-map', '0:a:0',
                '-c:v', 'copy',
                '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11',
                '-c:a', 'aac', '-b:a', '160k',
                '-movflags', '+faststart',
            ],
        };
    }
}
