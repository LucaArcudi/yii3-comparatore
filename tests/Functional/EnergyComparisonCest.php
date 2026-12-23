<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function PHPUnit\Framework\assertArrayHasKey;
use function PHPUnit\Framework\assertCount;
use function PHPUnit\Framework\assertSame;
use function PHPUnit\Framework\assertStringContainsString;
use function PHPUnit\Framework\assertStringStartsWith;

final class EnergyComparisonCest
{
    public function reportIsPublicAndMatchesTheApi(FunctionalTester $tester): void
    {
        $response = $tester->sendRequest(new ServerRequest(uri: '/dopo-il-bonus'));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Dopo il bonus', $html);
        assertStringContainsString('data-path="/api/dopo-il-bonus"', $html);
        assertSame(1, preg_match('~<script id="model" type="application/json">(.*?)</script>~s', $html, $matches));
        $model = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        foreach ([12, 24] as $months) {
            assertCount(61, $model['series'][$months]);
            $request = (new ServerRequest(uri: '/api/dopo-il-bonus'))
                ->withQueryParams(['kwh' => '2700', 'months' => (string) $months]);
            $result = $tester->sendRequest($request);
            assertSame(200, $result->getStatusCode());
            assertStringStartsWith('application/json', $result->getHeaderLine('Content-Type'));
            assertSame($model['series'][$months][2700], json_decode((string) $result->getBody(), true, flags: JSON_THROW_ON_ERROR));
        }
    }

    public function invalidRequestsReturnJson(FunctionalTester $tester): void
    {
        foreach ([[], ['kwh' => ['1'], 'months' => '12'], ['kwh' => '50001', 'months' => '24']] as $query) {
            $request = (new ServerRequest(uri: '/api/dopo-il-bonus'))->withQueryParams($query);
            $result = $tester->sendRequest($request);
            assertSame(422, $result->getStatusCode());
            assertStringStartsWith('application/json', $result->getHeaderLine('Content-Type'));
            assertArrayHasKey('error', json_decode((string) $result->getBody(), true, flags: JSON_THROW_ON_ERROR));
        }
    }
}
