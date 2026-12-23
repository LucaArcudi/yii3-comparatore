<?php

declare(strict_types=1);

namespace App\Energy\Comparison\Commands;

use App\Energy\Comparison\ComparisonInput;
use App\Energy\Comparison\OfferComparator;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:compare', description: 'Confronta due offerte luce simulate e restituisce il risultato in JSON')]
final class CompareCommand extends Command
{
    public function __construct(private readonly OfferComparator $comparator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('kwh', InputArgument::REQUIRED, 'Consumo annuo in kWh')
            ->addArgument('months', InputArgument::REQUIRED, 'Periodo di confronto, 12 o 24 mesi');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $parameters = ComparisonInput::fromParameters($input->getArgument('kwh'), $input->getArgument('months'));
        } catch (InvalidArgumentException $exception) {
            $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $error->writeln($exception->getMessage());
            return self::INVALID;
        }

        $output->writeln(
            json_encode($this->comparator->compare($parameters), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            OutputInterface::OUTPUT_RAW,
        );
        return self::SUCCESS;
    }
}
