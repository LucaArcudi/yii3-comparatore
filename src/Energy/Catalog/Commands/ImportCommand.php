<?php

declare(strict_types=1);

namespace App\Energy\Catalog\Commands;

use App\Energy\Catalog\CatalogImporter;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\Municipality\LocalityImporter;
use App\Energy\Municipality\MunicipalityImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import', description: 'Importa i cataloghi elettrici del mercato libero dal Portale Offerte o da file locali')]
final class ImportCommand extends Command
{
    public function __construct(
        private readonly CatalogImporter $importer,
        private readonly MunicipalityImporter $municipalities,
        private readonly LocalityImporter $localities,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('files', InputArgument::IS_ARRAY, 'File PO_Offerte_E_MLIBERO_AAAAMMGG.xml in alternativa al portale')
            ->addOption('expected-count', null, InputOption::VALUE_REQUIRED, 'Numero di offerte verificato per un singolo file locale');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $files */
        $files = $input->getArgument('files');
        $count = $input->getOption('expected-count');
        $expected = $count === null ? null : (int) filter_var($count, FILTER_VALIDATE_INT);
        $logs = $this->importer->run($files, $expected);
        // Il cron controlla anche ISTAT. I file locali restano utilizzabili offline.
        if ($files === [] && $expected === null) {
            $update = $this->municipalities->refreshIfDue();
            if ($update !== null) {
                $logs[] = $update;
            }
            $places = $this->localities->refreshIfDue();
            if ($places !== null) {
                $logs[] = $places;
            }
        }
        $status = self::SUCCESS;
        foreach ($logs as $log) {
            $message = $log->message ?? sprintf(
                'Lette %d, nuove %d, modificate %d, invariate %d, uscite %d, rientrate %d.',
                $log->read,
                $log->new,
                $log->changed,
                $log->unchanged,
                $log->removed,
                $log->returned,
            );
            $failed = $log->status === ImportLogEntity::FAILED;
            $stream = $failed && $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $stream->writeln(
                sprintf('[%s] %s %s', $log->status, $log->fileName ?? 'Portale Offerte', $message),
                OutputInterface::OUTPUT_RAW,
            );
            if ($failed) {
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
