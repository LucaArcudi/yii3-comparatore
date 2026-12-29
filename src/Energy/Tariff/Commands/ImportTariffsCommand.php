<?php

declare(strict_types=1);

namespace App\Energy\Tariff\Commands;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\Tariff\TariffImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import-tariffs', description: 'Aggiorna i parametri elettrici e recupera da ARERA PD e PPE mancanti')]
final class ImportTariffsCommand extends Command
{
    public function __construct(private readonly TariffImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'CSV locale del Portale Offerte con il nome originale')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Singola data da acquisire o rettificare (AAAA-MM-GG)')
            ->addOption('tutela', null, InputOption::VALUE_REQUIRED, 'CSV locale per PD e PPE. Disattiva il download automatico da ARERA');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = self::SUCCESS;
        $found = false;
        /** @var string|null $path */
        $path = $input->getArgument('file');
        /** @var string|null $date */
        $date = $input->getOption('date');
        /** @var string|null $supplement */
        $supplement = $input->getOption('tutela');
        foreach ($this->importer->run($path, $date, $supplement) as $log) {
            $found = true;
            $output->writeln(sprintf('[%s] %s %s', $log->status, (string) $log->fileName, (string) $log->message), OutputInterface::OUTPUT_RAW);
            if ($log->status === ImportLogEntity::FAILED) {
                $result = self::FAILURE;
            }
        }
        if (!$found) {
            $output->writeln('Nessuna edizione disponibile. Importa prima il catalogo con energy:import.');
        }
        return $result;
    }
}
