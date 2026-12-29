<?php

declare(strict_types=1);

namespace App\Energy\Municipality\Commands;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\Municipality\MunicipalityImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import-municipalities', description: 'Aggiorna i comuni dal sito ISTAT o dal file XLSX nazionale')]
final class ImportMunicipalitiesCommand extends Command
{
    public function __construct(private readonly MunicipalityImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'Elenco-comuni-italiani.xlsx in alternativa al sito ISTAT');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getArgument('file');
        $log = $this->importer->run(is_string($file) ? $file : null);
        $output->writeln(sprintf('[%s] %s', $log->status, (string) $log->message), OutputInterface::OUTPUT_RAW);

        return $log->status === ImportLogEntity::FAILED ? self::FAILURE : self::SUCCESS;
    }
}
