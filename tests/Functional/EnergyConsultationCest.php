<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Role\RoleEntity;
use App\Core\Role\RoleRepository;
use App\Core\User\UserEntity;
use App\Core\User\UserIdentity;
use App\Core\User\UserRepository;
use App\Energy\Catalog\CatalogEntity;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Offer\OfferEntity;
use App\Energy\Offer\OfferInput;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferRepository;
use App\Environment;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Attribute\Group;
use HttpSoft\Message\ServerRequest;
use SimpleXMLElement;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Transaction\TransactionInterface;
use Yiisoft\User\CurrentUser;
use Yiisoft\Yii\Runner\Http\HttpApplicationRunner;

use function PHPUnit\Framework\assertSame;
use function PHPUnit\Framework\assertStringContainsString;
use function PHPUnit\Framework\assertStringNotContainsString;
use function PHPUnit\Framework\assertTrue;

#[Group('database')]
final class EnergyConsultationCest
{
    private HttpApplicationRunner $runner;
    private TransactionInterface $transaction;

    public function _before(): void
    {
        $this->runner = new HttpApplicationRunner(rootPath: dirname(__DIR__, 2), environment: Environment::appEnv());
        $this->transaction = $this->runner->getContainer()->get(ConnectionInterface::class)->beginTransaction();
    }

    public function _after(): void
    {
        $this->transaction->rollBack();
    }

    public function userWithoutPermissionsCannotAccessOffers(): void
    {
        $this->login();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/offer'));
        assertSame(403, $response->getStatusCode());
    }

    public function logDetailsAreProtectedEvenWhenTheIdDoesNotExist(): void
    {
        $this->login();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/import-log/view/99999'));
        assertSame(403, $response->getStatusCode());
    }

    public function listAccessAloneDoesNotAllowViewingOfferDetails(): void
    {
        $container = $this->runner->getContainer();
        $permission = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code = 'ENERGY_OFFER_ACCESS'",
        )->queryScalar();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test list access', code: 'TEST_LIST_ACCESS'),
            [(int) $permission],
        );
        $this->login('TEST_LIST_ACCESS');
        assertTrue($container->get(OfferPolicy::class)->canAccess());
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/offer/view/1'));
        assertSame(403, $response->getStatusCode());
    }

    public function adminCanPageThroughFilteredCatalogsWithoutLosingTheSortOrder(): void
    {
        $this->login('ADMIN');
        $catalogs = $this->runner->getContainer()->get(CatalogRepository::class);
        for ($i = 1; $i <= 6; $i++) {
            $catalogs->create(new CatalogEntity("2001-02-0$i", "test-grid-$i<b>.xml", str_repeat('a', 64)));
        }
        $query = ['file_name' => 'test-grid', 'sort' => 'file_name'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/catalog?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('test-grid-1&lt;b&gt;.xml', $html);
        assertStringContainsString('/energy/catalog?file_name=test-grid&amp;sort=file_name&amp;page=2', $html);
        assertStringContainsString('/energy/catalog/view/', $html);
        assertStringContainsString('app-admin-grid__table', $html);
        assertStringNotContainsString('display=cards', $html);
    }

    public function adminGetsNotFoundForAnInvalidVersion(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/offer/view/1?version=invalid',
            queryParams: ['version' => 'invalid'],
        ));
        assertSame(404, $response->getStatusCode());
    }

    public function adminCanOpenHistoricalPricesAndReturnToTheFilteredList(): void
    {
        $this->login('ADMIN');
        $container = $this->runner->getContainer();
        $offers = $container->get(OfferRepository::class);
        $catalogs = $container->get(CatalogRepository::class);
        $id = $offers->create(new OfferEntity('TEST-HISTORY'));
        $first = $catalogs->create(new CatalogEntity('2001-02-01', 'old.xml', str_repeat('a', 64)));
        $second = $catalogs->create(new CatalogEntity('2001-02-02', 'new.xml', str_repeat('b', 64)));
        $old = $this->offer('0.175120')->toVersion($id, $first);
        $offers->createVersion($old);
        $offers->closeVersions([$old->id], $second);
        $offers->createVersion($this->offer('0.192632')->toVersion($id, $second));

        $params = ['version' => (string) $old->id, '_return' => '/energy/offer?code=TEST-HISTORY'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/offer/view/$id?" . http_build_query($params),
            queryParams: $params,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertSame(2, substr_count($html, 'app-admin-grid__table'));
        assertStringContainsString('Luce &amp; Sole', $html);
        assertStringContainsString('0,175120 €/kWh', $html);
        assertStringNotContainsString('0,192632', $html);
        assertStringContainsString('href="/energy/offer?code=TEST-HISTORY"', $html);
    }

    private function offer(string $price): OfferInput
    {
        $ns = CatalogXmlReader::XML_NAMESPACE;
        $xml = str_replace('<offerta>', '<offerta xmlns="' . $ns . '">', EnergyXml::offer('TEST-HISTORY', $price));
        return new OfferInput(new SimpleXMLElement($xml, LIBXML_NONET, false, $ns), $xml);
    }

    private function login(?string $role = null): void
    {
        $container = $this->runner->getContainer();
        $roles = $role === null ? [] : [$container->get(RoleRepository::class)->findIdByCode($role)];
        $user = new UserEntity(email: 'energy-reader@example.test', name: 'Energy Reader');
        $id = $container->get(UserRepository::class)->createWithRoles($user, $roles);
        $container->get(CurrentUser::class)->overrideIdentity(new UserIdentity((string) $id, $user->email, $user->name));
    }
}
