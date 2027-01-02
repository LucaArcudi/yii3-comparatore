<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\User\UserEntity;
use App\Core\User\UserIdentity;
use App\Core\User\UserRepository;
use App\Environment;
use App\Shared\Helpers\Translate;
use App\Tests\Support\FunctionalTester;
use Codeception\Attribute\Group;
use HttpSoft\Message\ServerRequest;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\User\CurrentUser;
use Yiisoft\Yii\Runner\Http\HttpApplicationRunner;

use function PHPUnit\Framework\assertSame;
use function PHPUnit\Framework\assertStringContainsString;
use function PHPUnit\Framework\assertStringNotContainsString;

final class HomePageCest
{
    public function guestsCanReviewABillWithoutSendingItToTheServer(FunctionalTester $tester): void
    {
        $response = $tester->sendRequest(new ServerRequest(uri: '/'));
        assertSame(200, $response->getStatusCode());
        assertSame("form-action 'none'; connect-src 'self'", $response->getHeaderLine('Content-Security-Policy'));
        assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        $html = (string) $response->getBody();
        assertStringContainsString('accept=".pdf,application/pdf"', $html);
        assertStringContainsString('Verifica e completa i dati', $html);
        assertStringContainsString('action="/confronta-offerte"', $html);
        assertStringContainsString('name="_csrf"', $html);
        assertStringContainsString('id="bill-results"', $html);
        assertStringContainsString('scripts/app.js', $html);
        assertStringNotContainsString('multipart/form-data', $html);
        assertStringNotContainsString('app-sidebar', $html);
        assertStringNotContainsString('/energy/', $html);
    }

    public function publicReviewUsesTheSelectedLanguage(FunctionalTester $tester): void
    {
        $request = (new ServerRequest(uri: '/'))->withCookieParams(['locale' => 'en']);
        try {
            $html = (string) $tester->sendRequest($request)->getBody();
            assertStringContainsString('Choose PDF', $html);
            assertStringContainsString('Check and complete your details', $html);
            assertStringContainsString('Annual total (kWh)', $html);
            assertStringContainsString('The usage figures from your bill cover only part of the year.', $html);
            assertStringContainsString('Municipality identified from the locality', $html);
        } finally {
            // Le suite sono mescolate e i test senza container usano la lingua predefinita.
            Translate::setTranslator(null);
        }
    }

    #[Group('database')]
    public function authenticatedUsersStillSeeTheDashboard(): void
    {
        $runner = new HttpApplicationRunner(rootPath: dirname(__DIR__, 2), environment: Environment::appEnv());
        $container = $runner->getContainer();
        $db = $container->get(ConnectionInterface::class);
        try {
            $db->beginTransaction();
            $user = new UserEntity(email: 'home@example.test', name: 'Home Test');
            $id = $container->get(UserRepository::class)->createWithRoles($user, []);
            $container->get(CurrentUser::class)->overrideIdentity(new UserIdentity((string) $id, $user->email, $user->name));

            $response = $runner->runAndGetResponse(new ServerRequest(uri: '/'));
            assertSame(200, $response->getStatusCode());
            $html = (string) $response->getBody();
            assertStringContainsString('app-sidebar', $html);
            assertStringContainsString('Dashboard', $html);
            assertStringNotContainsString('Carica la tua bolletta', $html);
        } finally {
            try {
                $db->getTransaction()?->rollBack();
            } finally {
                $db->close();
            }
        }
    }
}
