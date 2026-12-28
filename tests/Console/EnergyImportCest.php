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
        $tester->seeInShellOutput('energy:import-pun');
        $tester->dontSeeInShellOutput('energy:compare');
        $tester->runApp('energy:import --help');
        $tester->seeInShellOutput('--expected-count');
        $tester->runApp('energy:import-pun --help');
        $tester->seeInShellOutput('CSV completo');
    }
}
