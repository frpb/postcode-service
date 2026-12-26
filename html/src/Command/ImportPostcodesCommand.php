<?php

namespace App\Command;

use App\Postcode\ImportException;
use App\Postcode\PostcodeDatabase;
use App\Postcode\PostcodeFileReader;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:postcodes:import', 'Ersetzt alle Postleitzahlen durch den Inhalt einer DATAFACTORY-BASIC-Datei')]
final class ImportPostcodesCommand
{
    public function __construct(
        private readonly PostcodeFileReader $reader,
        private readonly PostcodeDatabase $database,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Pfad zur Rohdatei, z. B. E:\DFBASIC_2026_m10.txt')] string $file,
        #[Option('Auch importieren, wenn die Datei deutlich weniger Einträge enthält als bisher')] bool $force = false,
    ): int {
        try {
            $result = $this->database->replaceAll($this->reader->read($file), $force);
        } catch (ImportException $e) {
            $io->error([$e->getMessage(), 'Es wurde nichts geändert.']);

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d Einträge importiert (vorher %d).', $result['after'], $result['before']));

        return Command::SUCCESS;
    }
}
