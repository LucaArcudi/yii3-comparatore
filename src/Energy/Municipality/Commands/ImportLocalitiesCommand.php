<?php

declare(strict_types=1);

namespace App\Energy\Municipality\Commands;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\Municipality\LocalityImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import-localities', description: 'Aggiorna le località abitate dai dati ISTAT')]
final class ImportLocalitiesCommand extends Command
{
    public function __construct(private readonly LocalityImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'LocalitaPuntuali_21.zip o Localita_2021_Point.csv in alternativa al sito ISTAT');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getArgument('file');
        $log = $this->importer->run(is_string($file) ? $file : null);
        $output->writeln(sprintf('[%s] %s', $log->status, (string) $log->message), OutputInterface::OUTPUT_RAW);

        return $log->status === ImportLogEntity::FAILED ? self::FAILURE : self::SUCCESS;
    }
}
