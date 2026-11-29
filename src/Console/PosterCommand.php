<?php

namespace Klxm\VideoEditor\Console;

use Klxm\VideoEditor\Poster;
use Klxm\VideoEditor\VideoEditorAddon;
use Redaxo\Core\Console\AbstractCommand;
use Redaxo\Core\Exception\UserMessageException;
use Redaxo\Core\MediaPool\Media;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Still frame as poster via the console */
#[AsCommand(name: 'video:poster', description: 'Sets a still frame of the video as poster (time in seconds)')]
final class PosterCommand extends AbstractCommand
{
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'File name in the media pool')] string $file,
        #[Argument(description: 'Position in seconds, e.g. 4.6')] string $time,
    ): int {
        $media = Media::get($file);
        if (null === $media || !VideoEditorAddon::isVideo($media)) {
            $io->error('No video in the media pool: ' . $file);

            return Command::FAILURE;
        }
        try {
            $poster = Poster::capture($media, (float) $time);
        } catch (UserMessageException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->writeln('Poster: ' . $poster->fileName);

        return Command::SUCCESS;
    }
}
