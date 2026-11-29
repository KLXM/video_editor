<?php

/*
 * The integration tests need a booted REDAXO installation with database and ffmpeg – path to its
 * bootstrap in REDAXO_BOOTSTRAP, e.g. in the core's development repository:
 *
 *     REDAXO_BOOTSTRAP=/path/to/redaxo/.tools/bootstrap.php vendor/bin/phpunit -c /path/to/video_editor/phpunit.dist.xml
 *
 * Without REDAXO_BOOTSTRAP they are skipped.
 */

$bootstrap = getenv('REDAXO_BOOTSTRAP');
if (is_string($bootstrap) && '' !== $bootstrap) {
    require $bootstrap;
    define('VIDEO_EDITOR_INTEGRATION', true);
} else {
    require dirname(__DIR__) . '/vendor/autoload.php';
    define('VIDEO_EDITOR_INTEGRATION', false);
}

// test classes of the add-on (autoload-dev does not apply when another project provides the autoloader)
spl_autoload_register(static function (string $class): void {
    $prefix = 'Klxm\\VideoEditor\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
