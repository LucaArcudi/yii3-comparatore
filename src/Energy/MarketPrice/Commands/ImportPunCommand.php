<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice\Commands;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\MarketPrice\PunImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import-pun', description: 'Importa lo storico mensile del PUN dal Portale Offerte o da un CSV locale')]
final class ImportPunCommand extends Command
{
    public function __construct(private readonly PunImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'CSV completo dei prezzi storici in alternativa al portale');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string|null $path */
        $path = $input->getArgument('file');
        $log = $this->importer->run($path);
        $failed = $log->status === ImportLogEntity::FAILED;
        $stream = $failed && $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $stream->writeln(sprintf('[%s] %s', $log->status, (string) $log->message), OutputInterface::OUTPUT_RAW);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
