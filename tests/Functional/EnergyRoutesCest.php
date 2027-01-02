<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function PHPUnit\Framework\assertSame;

final class EnergyRoutesCest
{
    public function guestsMustLogInForAllEnergyPages(FunctionalTester $tester): void
    {
        foreach (['market-price', 'comparator', 'comparator/municipalities'] as $section) {
            $response = $tester->sendRequest(new ServerRequest(uri: '/energy/' . $section));
            assertSame(302, $response->getStatusCode());
            assertSame('/login', $response->getHeaderLine('Location'));
        }
        foreach (['catalog', 'offer', 'inspection', 'import-log', 'import-log/locality'] as $section) {
            foreach (['', '/view/1'] as $path) {
                $response = $tester->sendRequest(new ServerRequest(uri: '/energy/' . $section . $path));
                assertSame(302, $response->getStatusCode());
                assertSame('/login', $response->getHeaderLine('Location'));
            }
        }
    }

    public function demoIsNoLongerPublic(FunctionalTester $tester): void
    {
        foreach (['/dopo-il-bonus', '/api/dopo-il-bonus'] as $uri) {
            assertSame(404, $tester->sendRequest(new ServerRequest(uri: $uri))->getStatusCode());
        }
    }
}
