<?php

namespace Klxm\VideoEditor;

use Redaxo\Core\Cronjob\AsCronjob;

/** Catches up on stalled jobs in case the background start did not work */
final class Cronjobs
{
    #[AsCronjob('video_editor_work', '* * * * *')]
    public static function work(): string
    {
        if (!Jobs::hasQueued()) {
            return 'No jobs waiting.';
        }

        return Worker::run(50) . ' video job(s) processed.';
    }
}
