<?php

declare(strict_types=1);

namespace App\Energy\Catalog\Commands;

use App\Energy\Catalog\CatalogHistory;
use App\Energy\Catalog\CatalogImporter;
use App\Energy\ImportLog\ImportLogEntity;
use DomainException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'energy:import-history', description: 'Estende a ritroso lo storico delle offerte elettriche XML')]
final class ImportHistoryCommand extends Command
{
    public function __construct(
        private readonly CatalogHistory $history,
        private readonly CatalogImporter $importer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('from', null, InputOption::VALUE_REQUIRED, 'Prima edizione richiesta, inclusa', CatalogHistory::FIRST_XML)
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Numero massimo di edizioni da recuperare')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Verifica le date senza scaricare XML o modificare dati')
            ->addOption('expected-count', null, InputOption::VALUE_REQUIRED, 'Numero verificato di offerte, solo con --limit=1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $limit = $this->positiveNumber($input, 'limit');
            $expected = $this->positiveNumber($input, 'expected-count');
            if ($expected !== null && $limit !== 1) {
                throw new DomainException('--expected-count richiede --limit=1.');
            }
            $plan = $this->history->plan((string) $input->getOption('from'));
        } catch (DomainException $error) {
            $output->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        $next = $plan['oldest'];
        $pending = $plan['pending'];
        $batch = array_slice($pending, 0, $limit);
        if ($batch === []) {
            $output->writeln("Nessuna edizione da recuperare. Prima edizione presente $next.");
            return self::SUCCESS;
        }
        $output->writeln(sprintf(
            'Da recuperare %d edizioni. In questo lotto %d, dal %s al %s a ritroso.',
            count($pending),
            count($batch),
            $batch[0]->editionDate,
            $batch[array_key_last($batch)]->editionDate,
        ));
        if ($plan['missing'] !== []) {
            $output->writeln('Date senza XML elencato dal portale — ' . implode(', ', $plan['missing']));
        }
        if ($input->getOption('dry-run')) {
            return self::SUCCESS;
        }
        foreach ($batch as $edition) {
            $log = $this->importer->prepend($edition, $next, $expected);
            $output->writeln(sprintf(
                '[%s] %s — %d offerte. %s',
                $log->status,
                $edition->editionDate,
                $log->read,
                $log->status === ImportLogEntity::IMPORTED ? '' : ($log->message ?? ''),
            ), OutputInterface::OUTPUT_RAW);
            if ($log->status === ImportLogEntity::FAILED) {
                return self::FAILURE;
            }
            $next = $edition->editionDate;
        }

        return self::SUCCESS;
    }

    private function positiveNumber(InputInterface $input, string $option): ?int
    {
        $value = $input->getOption($option);
        if ($value === null) {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < 1) {
            throw new DomainException("--$option richiede un intero positivo.");
        }

        return $number;
    }
}
