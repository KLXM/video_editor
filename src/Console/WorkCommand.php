<?php

namespace Klxm\VideoEditor\Console;

use Klxm\VideoEditor\Worker;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Process queued video jobs (started by the editor in the background; also for custom cronjobs) */
#[AsCommand(name: 'video:work', description: 'Processes waiting jobs of the video editor')]
final class WorkCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io, #[Option(description: 'Maximum duration in seconds')] int $seconds = 3300): int
    {
        $done = Worker::run($seconds);
        $io->writeln($done . ' job(s) processed.');

        return 0;
    }
}
