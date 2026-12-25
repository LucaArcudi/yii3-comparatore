<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function PHPUnit\Framework\assertSame;

final class EnergyRoutesCest
{
    public function demoIsNoLongerPublic(FunctionalTester $tester): void
    {
        foreach (['/dopo-il-bonus', '/api/dopo-il-bonus'] as $uri) {
            assertSame(404, $tester->sendRequest(new ServerRequest(uri: $uri))->getStatusCode());
        }
    }
}
