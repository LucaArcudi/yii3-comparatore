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
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\Offer\OfferEntity;
use App\Energy\Offer\OfferInput;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferRepository;
use App\Environment;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Attribute\Group;
use HttpSoft\Message\ServerRequest;
use SimpleXMLElement;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Transaction\TransactionInterface;
use Yiisoft\Session\SessionInterface;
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

    public function importDetailsShowItalianTimeForUtcTimestamps(): void
    {
        $this->login('ADMIN');
        $db = $this->runner->getContainer()->get(ConnectionInterface::class);
        assertSame('+00:00', $db->createCommand('SELECT @@session.time_zone')->queryScalar());
        $id = $this->createImportLog('daily.xml', '2026-12-27 06:15:00', '2026-12-27 06:16:03');

        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/view/$id"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('27/12/2026 07:15:00', $html);
        assertStringContainsString('27/12/2026 07:16:03', $html);
    }

    public function importDateIncludesBothOccurrencesOfTheRepeatedHourAndExcludesTheNextMidnight(): void
    {
        $this->login('ADMIN');
        $this->createImportLog('before.xml', '2026-10-24 21:59:59');
        $this->createImportLog('start.xml', '2026-10-24 22:00:00');
        $this->createImportLog('summer.xml', '2026-10-25 00:15:00');
        $this->createImportLog('winter.xml', '2026-10-25 01:15:00');
        $this->createImportLog('end.xml', '2026-10-25 22:59:59');
        $this->createImportLog('after.xml', '2026-10-25 23:00:00');

        $query = ['started_at' => '2026-10-25'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/import-log?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('data-time-zone="Europe/Rome"', $html);
        assertStringContainsString('25/10/2026 00:00:00', $html);
        assertSame(2, substr_count($html, '25/10/2026 02:15:00'));
        assertStringContainsString('25/10/2026 23:59:59', $html);
        assertStringNotContainsString('before.xml', $html);
        assertStringNotContainsString('after.xml', $html);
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

    public function inspectionRequiresSpecificAccess(): void
    {
        $this->login();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/inspection'));
        assertSame(403, $response->getStatusCode());
    }

    public function inspectionListAccessDoesNotGrantDetailAccess(): void
    {
        $container = $this->runner->getContainer();
        $permission = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code = 'ENERGY_INSPECTION_ACCESS'",
        )->queryScalar();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test inspection list', code: 'TEST_INSPECTION_LIST'),
            [(int) $permission],
        );
        $this->login('TEST_INSPECTION_LIST');
        assertTrue($container->get(InspectionPolicy::class)->canAccess());
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/inspection/view/1'));
        assertSame(403, $response->getStatusCode());
    }

    public function inspectionNeedsAtLeastTwoImportedEditions(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/inspection'));
        assertSame(200, $response->getStatusCode());
        assertStringContainsString('almeno due edizioni importate', (string) $response->getBody());
    }

    public function inspectionRejectsUnknownEditionsInDetailLinks(): void
    {
        $this->login('ADMIN');
        $id = $this->createInspection();
        $query = ['from' => '2001-01-31', 'to' => '2001-02-02'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/inspection/view/$id?" . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(404, $response->getStatusCode());
    }

    public function reversedEditionsDoNotFallBackToTheLatestPair(): void
    {
        $this->login('ADMIN');
        $this->createInspection();
        $query = ['from' => '2001-02-02', 'to' => '2001-02-01'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/inspection?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Seleziona due edizioni importate', $html);
        assertStringNotContainsString('TEST-HISTORY', $html);
    }

    public function adminCanCompareTheLatestTwoEditionsFromTheGrid(): void
    {
        $this->login('ADMIN');
        $id = $this->createInspection();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/inspection'));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Da verificare · 1', $html);
        assertStringContainsString('app-admin-grid__table', $html);
        assertStringContainsString('TEST-HISTORY', $html);
        assertStringContainsString('Luce &amp; Sole', $html);
        assertStringContainsString("/energy/inspection/view/$id?from=2001-02-01&amp;to=2001-02-02", $html);
        assertStringNotContainsString('display=cards', $html);
    }

    public function adminCanReviewChangedFieldsAndReturnToTheFilteredGrid(): void
    {
        $this->login('ADMIN');
        $id = $this->createInspection();
        $query = [
            'from' => '2001-02-01',
            'to' => '2001-02-02',
            '_return' => '/energy/inspection?from=2001-02-01&to=2001-02-02&status=price&sort=code&page=2',
        ];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/inspection/view/$id?" . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('0,175120 €/kWh', $html);
        assertStringContainsString('0,192632 €/kWh', $html);
        assertStringContainsString('+0,017512 €/kWh', $html);
        assertStringContainsString('offerta/ComponenteImpresa/IntervalloPrezzi/PREZZO', strip_tags($html));
        assertStringContainsString('&lt;b&gt;Test&lt;/b&gt;', $html);
        assertStringNotContainsString('<b>Test</b>', $html);
        assertSame(2, substr_count($html, "/energy/offer/view/$id?version="));
        assertStringContainsString('Non calcolabile', $html);
        assertStringContainsString('scaglioni di consumo', $html);
        assertStringNotContainsString('Calcola impatto', $html);
        assertStringContainsString('href="/energy/inspection?from=2001-02-01&amp;to=2001-02-02&amp;status=price&amp;sort=code&amp;page=2"', $html);
    }

    public function openingTheSimulationShowsAnEditableExampleWithoutAnEstimate(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->simulationRequest());
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Profilo di consumo annuale di esempio', $html);
        assertStringContainsString('#simulation" method="post"', $html);
        assertStringContainsString('name="_csrf"', $html);
        assertStringContainsString('name="f1" value="4000"', $html);
        assertStringContainsString('name="f2" value="3000"', $html);
        assertStringContainsString('name="f3" value="3000"', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function adminCanSimulateBothEditionsWithoutLosingTheReturnUrlOrHidingRows(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->simulationRequest([
            'f1' => '4000', 'f2' => '3000', 'f3' => '3000',
        ]));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Simulazione economica', $html);
        assertStringContainsString('10.000 kWh', $html);
        assertStringContainsString('1.956,64 €', $html);
        assertStringContainsString('2.130,70 €', $html);
        assertStringContainsString('+174,06 €', $html);
        assertStringContainsString('+14,51 €', $html);
        assertStringContainsString('+8,90%', $html);
        assertStringContainsString('1.740,64 € → 1.914,70 € (+10,00%)', $html);
        assertStringContainsString('Quota &lt;annua&gt;', $html);
        assertStringContainsString('Ultima componente', $html);
        assertStringContainsString('Variazioni rilevate', $html);
        assertStringContainsString('href="/energy/inspection?status=price&amp;page=2"', $html);
        assertStringNotContainsString('f1=4000', $html);
    }

    public function partialSimulationWarnsAboutExcludedItems(): void
    {
        $this->login('ADMIN');
        $request = $this->simulationRequest(
            ['f1' => '0', 'f2' => '0', 'f3' => '0'],
            EnergyXml::component('Prezzo &lt;speciale&gt;', ['01' => '1'], extra: '<CONSUMO_DA>2000</CONSUMO_DA>'),
        );
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Parzialmente calcolabile', $html);
        assertStringContainsString('Stima parziale', $html);
        assertStringContainsString('Prezzo &lt;speciale&gt;', $html);
        assertStringContainsString('scaglioni di consumo', $html);
        assertStringContainsString('216,00 €', $html);
        assertStringNotContainsString('Prezzo <speciale>', $html);
    }

    public function incompleteProfilesShowFieldErrorsAndNoEstimate(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->simulationRequest(['f1' => '17,25', 'f2' => '-1']));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('17,25', $html);
        assertStringContainsString('Inserisci il consumo', $html);
        assertStringContainsString('Usa un valore positivo', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function simulationRequiresTheInspectionDetailPermission(): void
    {
        $this->login();
        $response = $this->runner->runAndGetResponse($this->simulationRequest(['f1' => '1', 'f2' => '2', 'f3' => '3']));
        assertSame(403, $response->getStatusCode());
    }

    public function simulationRejectsInvalidCsrfTokens(): void
    {
        $this->login('ADMIN');
        $request = $this->simulationRequest(['f1' => '1', 'f2' => '2', 'f3' => '3', '_csrf' => '']);
        assertSame(422, $this->runner->runAndGetResponse($request)->getStatusCode());
    }

    public function inspectionPermissionsAloneAllowPagingChangesButHideTheOfferLinks(): void
    {
        $container = $this->runner->getContainer();
        $permissions = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code IN ('ENERGY_INSPECTION_ACCESS', 'ENERGY_INSPECTION_VIEW_ALL')",
        )->queryColumn();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test inspection only', code: 'TEST_INSPECTION_ONLY'),
            array_map('intval', $permissions),
        );
        $this->login('TEST_INSPECTION_ONLY');
        $id = $this->createInspection('<Altro><A>1</A><B>2</B><C>3</C><D>4</D><E>5</E></Altro>');
        $query = [
            'from' => '2001-02-01',
            'to' => '2001-02-02',
            '_return' => '/energy/inspection?status=changed',
        ];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/inspection/view/$id?" . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringNotContainsString('/energy/offer/view/', $html);
        assertStringContainsString("/energy/inspection/view/$id?from=2001-02-01&amp;to=2001-02-02&amp;page=2", $html);
        assertStringContainsString('_return=%2Fenergy%2Finspection%3Fstatus%3Dchanged', $html);
    }

    private function simulationRequest(?array $values = null, string $extra = ''): ServerRequest
    {
        $container = $this->runner->getContainer();
        $offers = $container->get(OfferRepository::class);
        $catalogs = $container->get(CatalogRepository::class);
        $id = $offers->create(new OfferEntity('0001-D1'));
        $rates = [
            1 => ['01' => '0.175120', '02' => '0.188120', '03' => '0.158600'],
            2 => ['01' => '0.192632', '02' => '0.206932', '03' => '0.174460'],
        ];
        foreach ($rates as $day => $prices) {
            $catalog = $catalogs->create(new CatalogEntity("2001-02-0$day", "$day.xml", str_repeat((string) $day, 64)));
            $xml = EnergyXml::tariff('03', EnergyXml::component('Prezzo fisso', $prices)
                . EnergyXml::component('Quota &lt;annua&gt;', ['' => '216'], '01')
                . EnergyXml::component('Ultima componente', ['01' => '0', '02' => '0', '03' => '0']) . $extra);
            $node = new SimpleXMLElement($xml, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
            $version = (new OfferInput($node, $xml))->toVersion($id, $catalog);
            if (isset($previous)) {
                $offers->closeVersions([$previous], $catalog);
            }
            $offers->createVersion($version);
            $previous = $version->id;
        }

        $query = ['from' => '2001-02-01', 'to' => '2001-02-02', '_return' => '/energy/inspection?status=price&page=2'];
        $uri = "/energy/inspection/view/$id?" . http_build_query($query);
        if ($values === null) {
            return new ServerRequest(uri: $uri, queryParams: $query);
        }

        // Il runner può avere già aperto una sessione PHP esterna a questa richiesta.
        $session = $container->get(SessionInterface::class);
        $session->close();
        $token = $container->get(CsrfTokenInterface::class)->getValue();

        return new ServerRequest(
            uri: $uri,
            queryParams: $query,
            method: 'POST',
            cookieParams: [$session->getName() => $session->getId()],
            parsedBody: $values + ['_csrf' => $token],
        );
    }

    private function createImportLog(string $fileName, string $startedAt, ?string $finishedAt = null): int
    {
        $db = $this->runner->getContainer()->get(ConnectionInterface::class);
        $db->createCommand()->insert('{{%energy_import_log}}', [
            'file_name' => $fileName,
            'status' => ImportLogEntity::IMPORTED,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt ?? $startedAt,
            'created_at' => $startedAt,
            'updated_at' => $finishedAt ?? $startedAt,
        ])->execute();

        return (int) $db->getLastInsertId();
    }

    private function createInspection(string $additionalFields = ''): int
    {
        $container = $this->runner->getContainer();
        $offers = $container->get(OfferRepository::class);
        $catalogs = $container->get(CatalogRepository::class);
        $id = $offers->create(new OfferEntity('TEST-HISTORY'));
        $first = $catalogs->create(new CatalogEntity('2001-02-01', 'old.xml', str_repeat('a', 64)));
        $second = $catalogs->create(new CatalogEntity('2001-02-02', 'new.xml', str_repeat('b', 64)));
        $old = $this->offer('0.175120')->toVersion($id, $first);
        $offers->createVersion($old);
        $offers->closeVersions([$old->id], $second);
        $extra = '<MetodoPagamento><MODALITA_PAGAMENTO>99</MODALITA_PAGAMENTO><DESCRIZIONE>&lt;b&gt;Test&lt;/b&gt;</DESCRIZIONE></MetodoPagamento>';
        $offers->createVersion($this->offer('0.192632', $extra . $additionalFields)->toVersion($id, $second));

        return $id;
    }

    private function offer(string $price, string $extra = ''): OfferInput
    {
        $ns = CatalogXmlReader::XML_NAMESPACE;
        $xml = str_replace('<offerta>', '<offerta xmlns="' . $ns . '">', EnergyXml::offer('TEST-HISTORY', $price, $extra));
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
