<?php

declare(strict_types=1);

namespace App\Tests\Console;

use App\Tests\Support\ConsoleTester;

final class EnergyCompareCest
{
    public function compareOffers(ConsoleTester $tester): void
    {
        $tester->runApp('energy:compare 2700 24');
        $tester->seeResultCodeIs(0);
        $tester->seeInShellOutput('"cheaper": "Luce Base"');
        $tester->seeInShellOutput('"differenceCents": 4500');
    }
}
