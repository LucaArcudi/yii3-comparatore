<?php

declare(strict_types=1);

namespace App\Tests\Console;

use App\Tests\Support\ConsoleTester;

final class EnergyImportCest
{
    public function importIsRegistered(ConsoleTester $tester): void
    {
        $tester->runApp('list --raw');
        $tester->seeInShellOutput('energy:import');
        $tester->seeInShellOutput('energy:import-history');
        $tester->seeInShellOutput('energy:import-pun');
        $tester->seeInShellOutput('energy:import-tariffs');
        $tester->seeInShellOutput('energy:import-municipalities');
        $tester->seeInShellOutput('energy:import-localities');
        $tester->dontSeeInShellOutput('energy:compare');
        $tester->runApp('energy:import --help');
        $tester->seeInShellOutput('--expected-count');
        $tester->runApp('energy:import-history --help');
        $tester->seeInShellOutput('--from');
        $tester->seeInShellOutput('--limit');
        $tester->seeInShellOutput('--dry-run');
        $tester->runApp('energy:import-pun --help');
        $tester->seeInShellOutput('CSV completo');
        $tester->runApp('energy:import-tariffs --help');
        $tester->seeInShellOutput('--tutela');
        $tester->seeInShellOutput('--date');
        $tester->runApp('energy:import-municipalities --help');
        $tester->seeInShellOutput('Elenco-comuni-italiani.xlsx');
        $tester->runApp('energy:import-localities --help');
        $tester->seeInShellOutput('LocalitaPuntuali_21.zip');
    }
}
