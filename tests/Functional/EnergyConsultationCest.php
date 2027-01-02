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
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\ImportLog\MunicipalityChange;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\MarketPrice\PunImporter;
use App\Energy\Municipality\LocalityEntity;
use App\Energy\Municipality\LocalityRepository;
use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Municipality\MunicipalityReader;
use App\Energy\Municipality\MunicipalityRepository;
use App\Energy\Offer\OfferEntity;
use App\Energy\Offer\OfferInput;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Tariff\TariffEntity;
use App\Energy\Tariff\TariffImporter;
use App\Energy\Tariff\TariffRepository;
use App\Environment;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Attribute\Examples;
use Codeception\Attribute\Group;
use Codeception\Example;
use HttpSoft\Message\ServerRequest;
use SimpleXMLElement;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Db\Connection\ConnectionInterface;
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
    private ConnectionInterface $db;

    public function _before(): void
    {
        $this->runner = new HttpApplicationRunner(rootPath: dirname(__DIR__, 2), environment: Environment::appEnv());
        $this->db = $this->runner->getContainer()->get(ConnectionInterface::class);
        $this->db->beginTransaction();
    }

    public function _after(): void
    {
        if (!isset($this->db)) {
            return;
        }

        try {
            $this->db->getTransaction()?->rollBack();
        } finally {
            $this->db->close();
        }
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

    public function offerAccessAloneDoesNotGrantCatalogAccess(): void
    {
        $this->loginForOffersOnly();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/catalog'));
        assertSame(403, $response->getStatusCode());
        assertStringNotContainsString('href="/energy/catalog"', (string) $response->getBody());
    }

    public function punHistoryAndItsMenuItemRequireAccess(): void
    {
        $this->login();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/market-price'));
        assertSame(403, $response->getStatusCode());
        assertStringNotContainsString('href="/energy/market-price"', (string) $response->getBody());
    }

    public function punHistoryUsesTheGridAndPreservesFiltersAndOrder(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $query = ['from' => '2023-11', 'to' => '2024-11', 'sort' => 'month_start'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/market-price?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('href="/energy/market-price"', $html);
        assertStringContainsString('PUN mensile · Portale Offerte', $html);
        assertStringContainsString('app-admin-grid__table', $html);
        assertStringContainsString('0,09', $html);
        assertStringNotContainsString('0,21', $html);
        assertStringContainsString('/energy/market-price?from=2023-11&amp;to=2024-11&amp;sort=month_start&amp;page=2', $html);
        assertStringNotContainsString('/energy/import-log/pun/view/', $html);
        assertStringNotContainsString('>Azioni<', $html);
        assertStringNotContainsString('display=cards', $html);
    }

    public function punImportLogFilterExcludesCatalogs(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $this->createImportLog('daily-catalog.xml', '2024-01-02 07:15:00');
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/import-log?import_type=pun',
            queryParams: ['import_type' => 'pun'],
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('pun.csv', $html);
        assertStringNotContainsString('daily-catalog.xml', $html);
    }

    public function dedicatedLogListKeepsItsTypeWhenFilteringAndPaging(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        for ($i = 1; $i <= 6; $i++) {
            $this->createImportLog("daily-$i.xml", '2024-01-02 07:15:00');
        }
        $query = ['import_type' => 'pun', 'status' => 'imported', 'sort' => 'file_name'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/import-log/catalog?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Importazioni Energy · Offerte', $html);
        assertStringContainsString('daily-1.xml', $html);
        assertStringNotContainsString('pun.csv', $html);
        assertStringNotContainsString('name="import_type"', $html);
        assertStringContainsString('/energy/import-log/catalog?status=imported&amp;sort=file_name&amp;page=2', $html);
        assertStringContainsString('/energy/import-log/catalog/view/', $html);
    }

    #[Examples(type: ImportLogEntity::CATALOG)]
    #[Examples(type: ImportLogEntity::PUN)]
    #[Examples(type: ImportLogEntity::TARIFF)]
    #[Examples(type: ImportLogEntity::ISTAT)]
    #[Examples(type: ImportLogEntity::LOCALITY)]
    public function dedicatedImportListsKeepReportLinksWithoutExtraButtons(Example $example): void
    {
        $this->login('ADMIN');
        $type = (string) $example['type'];
        $log = $this->runner->getContainer()->get(ImportLogRepository::class)->start($type);
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/$type"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString("/energy/import-log/$type/view/$log->id?_return=", $html);
        assertStringNotContainsString('href="/energy/import-log"', $html);
        assertStringNotContainsString('Tutte le importazioni', $html);
        // Il collegamento ai cataloghi resta nel menu Dati.
        assertSame(1, substr_count($html, 'href="/energy/catalog"'));
    }

    public function logFromAnotherReportIsNotFound(): void
    {
        $this->login('ADMIN');
        $log = $this->importPun();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/istat/view/$log"));
        assertSame(404, $response->getStatusCode());
    }

    #[Examples(type: ImportLogEntity::CATALOG)]
    #[Examples(type: ImportLogEntity::LOCALITY)]
    public function reportRequiresLogAccessBeforeLookingUpTheId(Example $example): void
    {
        $this->loginForOffersOnly();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/import-log/' . $example['type'] . '/view/99999'));
        assertSame(403, $response->getStatusCode());
    }

    public function logListPermissionAloneDoesNotExposeReportLinks(): void
    {
        $container = $this->runner->getContainer();
        $permission = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code = 'ENERGY_IMPORT_LOG_ACCESS'",
        )->queryScalar();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test import log list', code: 'TEST_IMPORT_LIST'),
            [(int) $permission],
        );
        $this->login('TEST_IMPORT_LIST');
        $this->importPun();
        $this->createImportLog('daily-catalog.xml', '2024-01-02 07:15:00');
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/import-log/pun'));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('pun.csv', $html);
        assertStringNotContainsString('daily-catalog.xml', $html);
        assertStringNotContainsString('/energy/import-log/pun/view/', $html);
        assertStringNotContainsString('href="/energy/market-price"', $html);
    }

    private function loginForImportLogsOnly(): void
    {
        $container = $this->runner->getContainer();
        $permissions = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code IN ('ENERGY_IMPORT_LOG_ACCESS', 'ENERGY_IMPORT_LOG_VIEW_ALL')",
        )->queryColumn();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test import logs', code: 'TEST_IMPORT_LOGS'),
            array_map('intval', $permissions),
        );
        $this->login('TEST_IMPORT_LOGS');
    }

    public function logPermissionsAloneDoNotDisclosePunPrices(): void
    {
        $this->loginForImportLogsOnly();
        $log = $this->importPun();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/pun/view/$log"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Mensilità lette', $html);
        assertStringContainsString('serve l’accesso ai dati corrispondenti', $html);
        assertStringNotContainsString('0,21', $html);
        assertStringNotContainsString('href="/energy/market-price"', $html);
        assertStringNotContainsString('href="/energy/tariff"', $html);
        assertStringNotContainsString('href="/energy/municipality"', $html);
    }

    public function catalogReportLinksBothVersionsAndKeepsTheEdition(): void
    {
        $this->login('ADMIN');
        [$id, $versions] = $this->createVersions([
            EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.12'])),
            EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.20'])),
        ]);
        $container = $this->runner->getContainer();
        $logs = $container->get(ImportLogRepository::class);
        $log = $logs->start();
        $log->catalogId = $container->get(CatalogRepository::class)->findByDate('2001-02-02')?->id;
        $log->read = $log->changed = 1;
        $log->status = ImportLogEntity::IMPORTED;
        $logs->finish($log);
        $query = ['operation' => 'changed', '_return' => '/energy/import-log/catalog?page=2'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/import-log/catalog/view/$log->id?" . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Variazioni delle offerte', $html);
        assertStringContainsString("/energy/offer/view/$id?version=$versions[0]&amp;_return=", $html);
        assertStringContainsString("/energy/offer/view/$id?version=$versions[1]&amp;edition=2001-02-02", $html);
        assertStringContainsString('href="/energy/import-log/catalog?page=2"', $html);
    }

    public function punReportShowsOnlyTheSelectedMonth(): void
    {
        $this->login('ADMIN');
        $log = $this->importPun();
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: "/energy/import-log/pun/view/$log?search=2024-11",
            queryParams: ['search' => '2024-11'],
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Mensilità PUN nuove o rettificate', $html);
        assertStringContainsString('11/2024', $html);
        assertStringContainsString('0,21', $html);
        assertStringNotContainsString('0,09', $html);
    }

    public function oldReportDistinguishesRecoveredValuesFromOriginalCounts(): void
    {
        $this->login('ADMIN');
        $container = $this->runner->getContainer();
        $logs = $container->get(ImportLogRepository::class);
        $log = $logs->start(ImportLogEntity::PUN);
        $log->read = $log->changed = 2;
        $log->status = ImportLogEntity::IMPORTED;
        $logs->finish($log);
        $container->get(ConnectionInterface::class)->createCommand()->insert('{{%energy_import_price_change}}', [
            'import_log_id' => $log->id,
            'reference_date' => '2024-01-01',
            'parameter_code' => 'PUN',
            'operation' => 'recorded',
            'amount' => '0.15123',
        ])->execute();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/pun/view/$log->id"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('righe recuperate (1 su 2)', $html);
        assertStringContainsString('0,15123', $html);
        assertStringNotContainsString('Prima (€/kWh)', $html);
        assertStringNotContainsString('name="operation"', $html);
    }

    public function checkingTheSameCatalogDoesNotRepeatItsChanges(): void
    {
        $this->login('ADMIN');
        $this->createInspection();
        $container = $this->runner->getContainer();
        $logs = $container->get(ImportLogRepository::class);
        $log = $logs->start();
        $log->catalogId = $container->get(CatalogRepository::class)->findByDate('2001-02-02')?->id;
        $log->status = ImportLogEntity::SKIPPED;
        $logs->finish($log);
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/catalog/view/$log->id"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Nessuna variazione registrata', $html);
        assertStringNotContainsString('TEST-HISTORY', $html);
    }

    public function tariffGridFiltersByDayCodeAndSource(): void
    {
        $this->login('ADMIN');
        $this->importTariffs('20261225', '41.180000');
        $query = ['edition_date' => '2026-12-25', 'parameter_code' => 'ppe', 'source' => 'sen'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/tariff?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Parametri per edizione', $html);
        assertStringContainsString('-0,01027', $html);
        assertStringNotContainsString('41,18', $html);
        assertStringNotContainsString('/energy/import-log/tariff/view/', $html);
        assertStringNotContainsString('>Azioni<', $html);
    }

    public function tariffReportKeepsTheFilteredListOnTheNextPage(): void
    {
        $this->login('ADMIN');
        $log = $this->importTariffs('20261225', '41.180000');
        $return = '/energy/import-log/tariff?status=imported&page=2';
        $query = ['operation' => 'new', 'sort' => '-amount', '_return' => $return];
        $path = "/energy/import-log/tariff/view/$log";
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: $path . '?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString($path . '?operation=new&amp;sort=-amount&amp;page=2&amp;_return=' . rawurlencode($return), $html);
        assertStringContainsString('href="/energy/import-log/tariff?status=imported&amp;page=2"', $html);
        assertStringContainsString('name="_return"', $html);
    }

    public function tariffReportShowsOnlyChangedParametersWithPreviousValues(): void
    {
        $this->login('ADMIN');
        $this->importTariffs('20261225', '41.180000');
        $log = $this->importTariffs('20261225', '45.987654');
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/tariff/view/$log"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('PCV_C', $html);
        assertStringContainsString('41,18', $html);
        assertStringContainsString('45,987654', $html);
        assertStringContainsString('Fonte precedente', $html);
        assertStringNotContainsString('CDISPD', $html);
    }

    public function municipalityListShowsIstatCodesWithoutImportLinks(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $query = ['municipality' => '048017', 'province' => 'FI', 'active' => '1'];
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/energy/municipality?' . http_build_query($query),
            queryParams: $query,
        ));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Anagrafica dei comuni', $html);
        assertStringContainsString('Firenze', $html);
        assertStringContainsString('Toscana', $html);
        assertStringContainsString('048017', $html);
        assertStringNotContainsString('/energy/import-log/istat/view/', $html);
        assertStringNotContainsString('>Azioni<', $html);
    }

    public function istatReportEscapesNamesAndKeepsLeadingZeros(): void
    {
        $this->login('ADMIN');
        $logs = $this->runner->getContainer()->get(ImportLogRepository::class);
        $log = $logs->start(ImportLogEntity::ISTAT);
        $log->read = $log->new = 1;
        $log->status = ImportLogEntity::IMPORTED;
        $town = new MunicipalityEntity('048017', 'Firenze <script>', '048', 'Firenze', 'FI', '09', 'Toscana');
        $logs->saveMunicipalities((int) $log->id, [$town->code => new MunicipalityChange('new', null, $town)]);
        $logs->finish($log);
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/istat/view/$log->id"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Variazioni dei comuni ISTAT', $html);
        assertStringContainsString('048017', $html);
        assertStringContainsString('Firenze &lt;script&gt;', $html);
        assertStringNotContainsString('Firenze <script>', $html);
    }

    public function localityReportPreservesTheMunicipalityCodeAndEscapesNames(): void
    {
        $this->login('ADMIN');
        $log = $this->createLocalityLog();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/locality/view/$log"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Variazioni delle località ISTAT', $html);
        assertStringContainsString('08007310006', $html);
        assertStringContainsString('San Pantaleone &lt;script&gt;', $html);
        assertStringNotContainsString('San Pantaleone <script>', $html);
    }

    public function localityChangesRequireMunicipalityAccess(): void
    {
        $this->loginForImportLogsOnly();
        $log = $this->createLocalityLog();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/locality/view/$log"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Località lette', $html);
        assertStringContainsString('serve l’accesso ai dati corrispondenti', $html);
        assertStringNotContainsString('08007310006', $html);
    }

    private function createLocalityLog(): int
    {
        $logs = $this->runner->getContainer()->get(ImportLogRepository::class);
        $log = $logs->start(ImportLogEntity::LOCALITY);
        $log->read = $log->new = 1;
        $log->status = ImportLogEntity::IMPORTED;
        $logs->saveLocalities((int) $log->id, ['08007310006' => ['new', null, 'San Pantaleone <script>']]);
        $logs->finish($log);
        return (int) $log->id;
    }

    public function tariffGridRequiresItsOwnPermission(): void
    {
        $this->loginForOffersOnly();
        assertSame(403, $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/tariff'))->getStatusCode());
    }

    public function municipalityGridRequiresItsOwnPermission(): void
    {
        $this->loginForComparatorOnly();
        assertSame(403, $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/municipality'))->getStatusCode());
    }

    public function punImportDetailCountsMonthsWithoutCatalogMovements(): void
    {
        $this->login('ADMIN');
        $log = $this->importPun();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/view/$log"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Mensilità lette', $html);
        assertStringContainsString('PUN da 2023-11 a 2024-11', $html);
        assertStringNotContainsString('Offerte lette', $html);
        assertStringNotContainsString('Vedi catalogo', $html);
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

    public function catalogDetailLinksToOffersWithoutOpeningTheImportLog(): void
    {
        $this->login('ADMIN');
        $container = $this->runner->getContainer();
        $id = $container->get(CatalogRepository::class)->create(new CatalogEntity('2001-02-01', 'daily.xml', str_repeat('a', 64)));
        $logs = $container->get(ImportLogRepository::class);
        $log = $logs->start();
        $log->catalogId = $id;
        $log->status = ImportLogEntity::IMPORTED;
        $log->read = 1;
        $logs->finish($log);

        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/catalog/view/$id"));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('href="/energy/offer?edition=2001-02-01"', $html);
        assertStringNotContainsString('Vedi log', $html);
        assertStringNotContainsString('/energy/import-log/catalog/view/', $html);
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
        $id = $offers->create(new OfferEntity('TEST-HISTORY', '00123456789'));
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

    public function offerFormPinsTheVersionAndDoesNotEstimateOnOpening(): void
    {
        $this->login('ADMIN');
        [$id, $versions] = $this->createVersions([EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.2']))]);
        $query = ['_return' => '/energy/offer?code=0001-D1&page=2'];
        $request = new ServerRequest(uri: "/energy/offer/view/$id?" . http_build_query($query), queryParams: $query);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Simulazione economica', $html);
        assertStringContainsString('Stima spesa', $html);
        assertStringContainsString('href="#simulation"', $html);
        assertStringContainsString('name="_csrf"', $html);
        assertStringContainsString('name="f1" value="4000"', $html);
        assertStringContainsString("version=$versions[0]#simulation\" method=\"post\"", $html);
        assertStringNotContainsString('name="indexPrice"', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
        assertSame(2, substr_count($html, 'app-admin-grid__table'));
    }

    public function offerEstimateUsesTheSelectedVersionAndKeepsNavigation(): void
    {
        $this->login('ADMIN');
        $fee = EnergyXml::component('Canone &lt;annuo&gt;', ['' => '96'], '01');
        [$id, $versions] = $this->createVersions([
            EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.15']) . $fee),
            EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.25'])),
        ]);
        $query = ['version' => (string) $versions[0], 'prices_page' => '1', 'history_page' => '1', '_return' => '/energy/offer?sort=name&page=2'];
        $request = $this->post("/energy/offer/view/$id", $query, ['f1' => '1200,5', 'f2' => '899.5', 'f3' => '900', 'indexPrice' => '0.5']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Spesa annua stimata', $html);
        assertStringContainsString('546,00 €', $html);
        assertStringContainsString('Spesa media mensile', $html);
        assertStringContainsString('45,50 €', $html);
        assertStringContainsString('450,00 €', $html);
        assertStringContainsString('96,00 €', $html);
        assertStringContainsString('Canone &lt;annuo&gt;', $html);
        assertStringNotContainsString('Canone <annuo>', $html);
        assertStringContainsString("version=$versions[0]&amp;prices_page=1&amp;history_page=1#simulation", $html);
        assertStringContainsString('href="/energy/offer?sort=name&amp;page=2"', $html);
        assertStringNotContainsString('f1=1200', $html);
        assertStringNotContainsString('Differenza annua', $html);
        assertSame(3, substr_count($html, 'app-admin-grid__table'));
    }

    public function singleOfferAppliesTheHistoricalPunOnceAndIgnoresPostedPrices(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $this->importTariffs('20010201', '41.180000');
        $request = $this->indexedOfferRequest(['indexMode' => 'year', 'indexPrice' => '1', 'indexFrom' => '2024-11']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Portale Offerte · 12/2023 – 11/2024 · PUN storico 0,100 €/kWh', $html);
        assertStringContainsString('aggiunge il 10% solo al PUN', $html);
        assertStringContainsString('452,40 €', $html);
        assertStringContainsString('37,70 €', $html);
        assertStringContainsString('330,000 €', $html);
        assertStringContainsString('26,400 €', $html);
        assertStringContainsString('Periodo personalizzato', $html);
        assertStringContainsString('Valore manuale', $html);
        assertStringNotContainsString('Solo variazioni', $html);
        assertStringNotContainsString('indexPrice=', $html);
    }

    public function descriptivePunReferenceEnablesHistoryOnTheOffer(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $spread = EnergyXml::component('Contributo al consumo', ['01' => '0.022']);
        $spread = str_replace('</NOME>', '</NOME><DESCRIZIONE>Contributo al consumo</DESCRIZIONE>', $spread);
        $xml = EnergyXml::indexed('01', $spread, extra: EnergyXml::PUN_DESCRIPTION);
        [$id, $versions] = $this->createVersions([$xml]);

        $values = ['f1' => '1200', 'f2' => '900', 'f3' => '900', 'indexMode' => 'year'];
        $request = $this->post("/energy/offer/view/$id", ['version' => (string) $versions[0]], $values);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Ultimi 12 mesi · 12/2023 – 11/2024', $html);
        assertStringContainsString('PUN storico 0,100 €/kWh', $html);
        assertStringContainsString('Valore manuale', $html);
        assertStringContainsString('366,00 €', $html);
    }

    public function bimonthlyPunAndOriginalDescriptionsAreVisibleWithOptionalGreenEnergy(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $parts = EnergyXml::component('Quota', ['01' => '0.01'], description: 'Costo &lt;origine&gt;')
            . EnergyXml::component('Green', ['01' => '0.013'], area: '06', type: '02')
            . EnergyXml::discount('Solo online', '5', '02');
        [$id] = $this->createVersions([EnergyXml::indexed('01', $parts, '08', '<ALTRO>Testo &lt;indice&gt;</ALTRO>')]);
        $request = $this->post("/energy/offer/view/$id", [], [
            'f1' => '1200', 'f2' => '900', 'f3' => '900', 'indexMode' => 'year', 'conditions' => ['green', 'online'],
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('PUN Index GME bimestrale (08)', $html);
        assertStringContainsString('Testo &lt;indice&gt;', $html);
        assertStringContainsString('Costo &lt;origine&gt;', $html);
        assertStringNotContainsString('Testo <indice>', $html);
        assertStringContainsString('Valore manuale', $html);
        assertStringContainsString('Energia verde opzionale', $html);
        assertStringContainsString('Gestione online', $html);
        assertStringContainsString('364,00 €', $html);
    }

    public function sellerTextIsAvailableEvenWhenNoCalculationIsPossible(): void
    {
        $this->login('ADMIN');
        $part = EnergyXml::component('Verde', ['01' => '0.01'], area: '06', type: '02', description: 'A scelta');
        [$id] = $this->createVersions([EnergyXml::indexed('01', $part, extra: '<ALTRO>PUN del contratto</ALTRO>')]);
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/offer/view/$id"));
        $html = (string) $response->getBody();
        assertStringContainsString('PUN del contratto', $html);
        assertStringContainsString('A scelta', $html);
        assertStringContainsString('Non calcolabile', $html);
        assertStringNotContainsString('Stima spesa', $html);
    }

    public function commercialChargeAloneShowsACaveatAndIdentifiesTheRequiredOption(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Importo', ['01' => '0.12'], area: '02', type: '02')
            . EnergyXml::component('Servizio', ['' => '18'], '02', type: '02')
            . EnergyXml::discount('Bonus', '10', '03');
        [$id] = $this->createVersions([EnergyXml::tariff('01', $parts)]);
        $html = (string) $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/offer/view/$id"))->getBody();
        assertStringContainsString('commercializzazione (02)', $html);
        assertStringContainsString('Voce a consumo · Importo', $html);
        assertStringContainsString('Quota potenza · Servizio', $html);
        assertStringContainsString('richiede anche fatturazione elettronica', $html);
        assertStringContainsString('Seleziona almeno una voce a consumo.', $html);
    }

    /** @return array{int, list<int>} */
    private function unchangedVersionWithTwoTariffDates(): array
    {
        $this->loginForOffersOnly();
        $this->importTariffs('20010201', '41.180000');
        $this->importTariffs('20010202', '55.000000');
        $terms = EnergyXml::component('Energia', ['01' => '0.2'])
            . '<ComponentiRegolate><CODICE>01</CODICE></ComponentiRegolate>'
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>01</TIPO_DISPACCIAMENTO></Dispacciamento>'
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>99</TIPO_DISPACCIAMENTO><VALORE_DISP>0.015</VALORE_DISP>'
            . '<NOME>&lt;Capacity&gt;</NOME><DESCRIZIONE>Dettaglio &lt;venditore&gt;</DESCRIZIONE></Dispacciamento>';
        [$id, $versions] = $this->createVersions([EnergyXml::tariff('01', $terms)]);
        $this->runner->getContainer()->get(CatalogRepository::class)->create(new CatalogEntity('2001-02-02', '2.xml', str_repeat('2', 64)));
        return [$id, $versions];
    }

    public function tariffsApplyToTheChosenEditionEvenWhenTheVersionHasNotChanged(): void
    {
        [$id, $versions] = $this->unchangedVersionWithTwoTariffDates();
        $values = ['f1' => '1000', 'f2' => '0', 'f3' => '0', 'tariffs' => ['custom' => 'extra']];
        $query = ['version' => (string) $versions[0], 'edition' => '2001-02-01'];
        $html = (string) $this->runner->runAndGetResponse($this->post("/energy/offer/view/$id", $query, $values))->getBody();
        assertStringContainsString('Parametri di riferimento del 01/02/2001', $html);
        assertStringContainsString('Commercializzazione (PCV)', $html);
        assertStringContainsString('Dispacciamento TIDE', $html);
        assertStringContainsString('&lt;Capacity&gt;', $html);
        assertStringContainsString('Dettaglio &lt;venditore&gt;', $html);
        assertStringNotContainsString('<Capacity>', $html);
        assertStringContainsString('267,06 €', $html);
        assertStringContainsString('name="tariffs[custom]"', $html);
    }

    public function customTotalReplacesTheVariableChargesInTheLatestEdition(): void
    {
        [$id] = $this->unchangedVersionWithTwoTariffDates();
        $values = ['f1' => '1000', 'f2' => '0', 'f3' => '0', 'tariffs' => ['custom' => 'total']];
        $html = (string) $this->runner->runAndGetResponse($this->post("/energy/offer/view/$id", [], $values))->getBody();
        assertStringContainsString('Parametri di riferimento del 02/02/2001', $html);
        assertStringContainsString('270,00 €', $html);
    }

    public function missingEditionCannotBeUsedToChangeTariffs(): void
    {
        [$id] = $this->unchangedVersionWithTwoTariffDates();
        $query = ['edition' => '2001-02-03'];
        $values = ['f1' => '0', 'f2' => '0', 'f3' => '0'];
        assertSame(404, $this->runner->runAndGetResponse($this->post("/energy/offer/view/$id", $query, $values))->getStatusCode());
    }

    public function comparisonUsesOneTariffDateForBothSidesAndDisplaysAdditions(): void
    {
        $this->loginForInspectionOnly();
        $this->importTariffs('20010201', '41.180000');
        $this->importTariffs('20010202', '55.000000');
        $terms = EnergyXml::component('Energia', ['01' => '0.2'])
            . '<ComponentiRegolate><CODICE>01</CODICE></ComponentiRegolate>';
        $new = '<Dispacciamento><TIPO_DISPACCIAMENTO>99</TIPO_DISPACCIAMENTO><VALORE_DISP>0.01</VALORE_DISP></Dispacciamento>';
        $request = $this->requestForVersions([EnergyXml::tariff('01', $terms), EnergyXml::tariff('01', $terms . $new)], [
            'f1' => '1000', 'f2' => '0', 'f3' => '0',
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Entrambe le versioni usano i parametri del 02/02/2001', $html);
        assertStringContainsString('255,00 €', $html);
        assertStringContainsString('265,00 €', $html);
        assertStringContainsString('+10,00 €', $html);
        assertStringNotContainsString('href="/energy/market-price"', $html);
    }

    private function domesticDetail(array $profile): string
    {
        $this->login('ADMIN');
        $this->importTariffs('20010201', '41.180000');
        $xml = EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.1']));
        [$id] = $this->createVersions([str_replace('<TIPO_CLIENTE>02', '<TIPO_CLIENTE>01', $xml)]);
        $values = ['f1' => '200', 'f2' => '300', 'f3' => '500', 'power' => '3'];
        $path = "/energy/offer/view/$id";
        return (string) $this->runner->runAndGetResponse($this->post($path, [], $profile + $values))->getBody();
    }

    public function domesticDetailShowsPartialSalesWithoutResidence(): void
    {
        $partial = $this->domesticDetail([]);
        assertStringContainsString('name="residence"', $partial);
        assertStringContainsString('Parzialmente calcolabile', $partial);
        assertStringContainsString('100,00 €', $partial);
        assertStringNotContainsString('395,86 €', $partial);
    }

    public function domesticDetailShowsAllTheAnnualBillItems(): void
    {
        $html = $this->domesticDetail(['residence' => '02']);
        foreach (['395,86 €', '32,99 €', '100,00 €', '108,93 €', '128,24 €', '22,70 €', '35,99 €', 'Oneri di sistema'] as $label) {
            assertStringContainsString($label, $html);
        }
        assertStringNotContainsString('Stima parziale', $html);
    }

    public function domesticImpactUsesTheLaterEditionAndIncludesVatInTheDifference(): void
    {
        $this->login('ADMIN');
        $this->importTariffs('20010202', '41.180000');
        $versions = [];
        foreach (['0.1', '0.2'] as $price) {
            $xml = EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => $price]));
            $versions[] = str_replace('<TIPO_CLIENTE>02', '<TIPO_CLIENTE>01', $xml);
        }
        $request = $this->requestForVersions($versions, [
            'f1' => '1000', 'f2' => '0', 'f3' => '0', 'power' => '3', 'residence' => '02',
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('395,86 €', $html);
        assertStringContainsString('505,86 €', $html);
        assertStringContainsString('+110,00 €', $html);
        assertStringContainsString('35,99 € → 45,99 €', $html);
    }

    public function tariffLogsHaveTheirOwnFilter(): void
    {
        $this->login('ADMIN');
        $this->importTariffs('20010201', '41.180000');
        $this->createImportLog('daily-catalog.xml', '2024-01-02 07:15:00');
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/import-log?import_type=tariff', queryParams: ['import_type' => 'tariff']));
        assertStringContainsString('Tariffe elettriche', (string) $response->getBody());
        assertStringNotContainsString('daily-catalog.xml', (string) $response->getBody());
    }

    public function singleOfferShowsTheSourceOnlyForTheQuarterlyRatesUsed(): void
    {
        $this->loginForOffersOnly();
        $log = $this->importTariffs('20010201', '41.180000');
        $tariffs = $this->runner->getContainer()->get(TariffRepository::class);
        foreach (['pd' => '0.015', 'ppe' => '-0.001'] as $code => $amount) {
            $tariffs->save(new TariffEntity('2001-02-01', $code, BigDecimal::of($amount), TariffEntity::ARERA, $log), true);
        }
        $terms = EnergyXml::component('Energia', ['01' => '0.2'])
            . '<ComponentiRegolate><CODICE>02</CODICE></ComponentiRegolate>';
        [$id] = $this->createVersions([EnergyXml::tariff('01', $terms)]);
        $request = $this->post("/energy/offer/view/$id", [], ['f1' => '1000', 'f2' => '0', 'f3' => '0']);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('PPE (ARERA)', $html);
        assertStringNotContainsString('PD (ARERA)', $html);
        assertStringContainsString('199,00 €', $html);
    }

    public function tariffLogDetailCountsRates(): void
    {
        $this->login('ADMIN');
        $log = $this->importTariffs('20010201', '41.180000');
        $html = (string) $this->runner->runAndGetResponse(new ServerRequest(uri: "/energy/import-log/view/$log"))->getBody();
        assertStringContainsString('Tariffe lette', $html);
        assertStringNotContainsString('Vedi catalogo', $html);
    }

    public function offerPermissionsAloneAllowAManualEstimate(): void
    {
        $this->importPun();
        $this->loginForOffersOnly();
        $this->importTariffs('20010201', '41.180000');
        $response = $this->runner->runAndGetResponse($this->indexedOfferRequest(['indexPrice' => '0,100']));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Indice ipotizzato 0,100 €/kWh', $html);
        assertStringContainsString('452,40 €', $html);
        assertStringNotContainsString('name="indexMode"', $html);
        assertStringNotContainsString('href="/energy/market-price"', $html);
        assertStringNotContainsString('href="/energy/inspection"', $html);
    }

    public function offerPermissionsAloneCannotReadHistoricalPricesByPost(): void
    {
        $this->importPun();
        $this->loginForOffersOnly();
        $response = $this->runner->runAndGetResponse($this->indexedOfferRequest(['indexMode' => 'latest']));
        $html = (string) $response->getBody();
        assertStringContainsString('Il periodo PUN deve includere', $html);
        assertStringNotContainsString('0,210 €/kWh', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
    }

    public function singleOfferCannotPresentTheSpreadAsTheFullEnergyPrice(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->indexedOfferRequest(['indexPrice' => '']));
        $html = (string) $response->getBody();
        assertStringContainsString('Inserisci il valore dell’indice', $html);
        assertStringContainsString('Lo storico mensile del PUN non è ancora disponibile.', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
        assertStringNotContainsString('122,40 €', $html);
    }

    public function invalidConsumptionOnTheOfferPageKeepsTheValuesAndHidesTotals(): void
    {
        $this->login('ADMIN');
        $request = $this->indexedOfferRequest(['f1' => '22,4', 'f2' => '-1', 'indexPrice' => '0.1']);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('22,4', $html);
        assertStringContainsString('Usa un valore positivo', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function offerShowsPowerDiscountsAndAWarningOutsideTheDeclaredLimits(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Energia', ['01' => '0.2'])
            . EnergyXml::component('Potenza venditore', ['' => '18'], '02')
            . '<CaratteristicheOfferta><POTENZA_MAX>3</POTENZA_MAX><CONSUMO_MIN>500</CONSUMO_MIN></CaratteristicheOfferta>'
            . EnergyXml::discount('Bonus &lt;mail&gt;', '6', '01')
            . EnergyXml::discount('Benvenuto', '10', unit: '05');
        [$id] = $this->createVersions([EnergyXml::tariff('01', $parts)]);
        $request = $this->post("/energy/offer/view/$id", [], [
            'f1' => '100', 'f2' => '0', 'f3' => '0', 'power' => '4,5', 'conditions' => ['email'],
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Potenza impegnata (kW)', $html);
        assertStringContainsString('name="power" value="4,5" required', $html);
        assertStringContainsString('Potenza sopra il massimo di 3 kW', $html);
        assertStringContainsString('Consumo annuo sotto il minimo di 500 kWh', $html);
        assertStringContainsString('18,00 €/kW/anno', $html);
        assertStringContainsString('81,00 €', $html);
        assertStringContainsString('name="conditions[]"', $html);
        assertStringContainsString('Fatturazione elettronica', $html);
        assertStringContainsString('Sconto · Bonus &lt;mail&gt;', $html);
        assertStringNotContainsString('Bonus <mail>', $html);
        assertStringContainsString('-16,00 €', $html);
        assertStringContainsString('85,00 €', $html);
        assertStringNotContainsString('power=4', $html);
    }

    public function comparisonUsesTheSamePowerAndDiscountConditionsForBothVersions(): void
    {
        $this->login('ADMIN');
        $common = EnergyXml::component('Spread', ['01' => '0.01'])
            . EnergyXml::component('Capacità', ['01' => '0.003']);
        $request = $this->requestForVersions([
            EnergyXml::indexed('01', $common . EnergyXml::component('Quota kW', ['' => '10'], '02')),
            EnergyXml::indexed('01', $common . EnergyXml::component('Quota kW', ['' => '14'], '02')
                . EnergyXml::discount('Bonus email', '6', '01')),
        ], ['f1' => '100', 'f2' => '0', 'f3' => '0', 'power' => '4.5', 'conditions' => ['email']]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('4,5 kW', $html);
        assertStringContainsString('Variazione della quota potenza', $html);
        assertStringContainsString('+18,00 €', $html);
        assertStringContainsString('Effetto degli sconti', $html);
        assertStringContainsString('-6,00 €', $html);
        assertStringContainsString('+12,00 €', $html);
        assertStringNotContainsString('Variazione sulle voci incluse', $html);
    }

    public function comparisonShowsBothIndexDescriptionsAndAppliesOnlyConfirmedDiscounts(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $parts = EnergyXml::component('Contributo', ['01' => '0.01'])
            . EnergyXml::discount('Bonus', '24', '99', requirement: 'Condizione &lt;speciale&gt;')
            . EnergyXml::discount('Altro bonus', '10', '99', requirement: 'Solo soci');
        $first = EnergyXml::indexed('01', $parts, extra: '<ALTRO>Prima nota</ALTRO>');
        $second = str_replace(['Prima nota', 'Condizione &lt;speciale&gt;'], ['Seconda nota', 'Nuova condizione'], $first);
        $option = array_key_first(OfferSimulation::fromVersion($first)->options()->confirmations);
        $request = $this->requestForVersions([$first, $second], [
            'f1' => '1000', 'f2' => '0', 'f3' => '0', 'indexMode' => 'year', 'conditions' => [$option],
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Prima nota', $html);
        assertStringContainsString('Seconda nota', $html);
        assertStringContainsString('Condizione &lt;speciale&gt;', $html);
        assertStringNotContainsString('Condizione <speciale>', $html);
        assertStringContainsString('Nuova condizione', $html);
        assertStringContainsString('Solo soci', $html);
        assertStringContainsString('86,00 €', $html);
        assertStringContainsString('110,00 €', $html);
        assertStringContainsString('+24,00 €', $html);
    }

    public function offerRejectsConditionsAbsentFromTheSelectedVersion(): void
    {
        $this->login('ADMIN');
        $request = $this->indexedOfferRequest(['indexPrice' => '0.1', 'conditions' => ['green', 'discount-fake']]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Seleziona solo le condizioni proposte', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
    }

    public function unresolvedFixedFeeShowsTwoScenariosInsteadOfOneTotal(): void
    {
        $this->login('ADMIN');
        $fee = EnergyXml::component('Quota &lt;annua&gt;', ['' => '96'], '01', type: '02', description: 'Verifica &lt;contratto&gt;');
        $xml = EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.1']) . $fee);
        [$id] = $this->createVersions([$xml]);
        $key = array_key_first(OfferSimulation::fromVersion($xml)->options()->chargesToCheck);
        $profile = ['f1' => '1000', 'f2' => '1200', 'f3' => '800'];
        $request = $this->post("/energy/offer/view/$id", [], $profile);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Quota &lt;annua&gt; · 96,00 €/anno', $html);
        assertStringContainsString('Verifica &lt;contratto&gt;', $html);
        assertStringContainsString('name="decisions[' . $key . ']"', $html);
        assertStringNotContainsString('name="conditions[]"', $html);
        assertStringContainsString('Senza le voci da verificare', $html);
        assertStringContainsString('Con le voci da verificare', $html);
        assertStringContainsString('300,00 €', $html);
        assertStringContainsString('396,00 €', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function explicitExclusionShowsOnlyTheTotalWithoutTheFee(): void
    {
        $this->login('ADMIN');
        $fee = EnergyXml::component('Canone', ['' => '96'], '01', type: '02');
        $xml = EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.1']) . $fee);
        [$id] = $this->createVersions([$xml]);
        $key = array_key_first(OfferSimulation::fromVersion($xml)->options()->chargesToCheck);
        $profile = ['f1' => '1000', 'f2' => '1200', 'f3' => '800', 'decisions' => [$key => '0']];
        $request = $this->post("/energy/offer/view/$id", [], $profile);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('value="0" selected', $html);
        assertStringContainsString('Spesa annua stimata', $html);
        assertStringContainsString('Costi annui per componente', $html);
        assertStringContainsString('300,00 €', $html);
        assertStringNotContainsString('396,00 €', $html);
        assertStringNotContainsString('Senza le voci da verificare', $html);
    }

    public function fixedFeeScenariosCompareEditionsBeforeConfirmingTheCharge(): void
    {
        $this->login('ADMIN');
        $price = EnergyXml::component('Energia', ['01' => '0.1']);
        $before = EnergyXml::tariff('01', $price . EnergyXml::component('Canone', ['' => '96'], '01', type: '02'));
        $after = str_replace('>96<', '>132<', $before);
        $profile = ['f1' => '1000', 'f2' => '1200', 'f3' => '800'];
        $request = $this->requestForVersions([$before, $after], $profile);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Canone · 96,00 €/anno → 132,00 €/anno', $html);
        assertStringContainsString('300,00 € → 300,00 € · Differenza annua 0,00 €', $html);
        assertStringContainsString('396,00 € → 432,00 € · Differenza annua +36,00 €', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function bothEditionsIncludeTheConfirmedFixedFee(): void
    {
        $this->login('ADMIN');
        $price = EnergyXml::component('Energia', ['01' => '0.1']);
        $before = EnergyXml::tariff('01', $price . EnergyXml::component('Canone', ['' => '96'], '01', type: '02'));
        $after = str_replace('>96<', '>132<', $before);
        $key = array_key_first(OfferSimulation::fromVersion($before)->options()->chargesToCheck);
        $profile = ['f1' => '1000', 'f2' => '1200', 'f3' => '800', 'decisions' => [$key => '1']];
        $request = $this->requestForVersions([$before, $after], $profile);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Costi annui per componente', $html);
        assertStringContainsString('+36,00 €', $html);
        assertStringNotContainsString('Senza le voci da verificare', $html);
    }

    public function comparisonDoesNotEstimateAPowerChargeWithoutTheUsersPower(): void
    {
        $this->login('ADMIN');
        $request = $this->simulationRequest(
            ['f1' => '100', 'f2' => '0', 'f3' => '0'],
            EnergyXml::component('Quota kW', ['' => '10'], '02'),
        );
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Inserisci la potenza impegnata indicata in bolletta.', $html);
        assertStringNotContainsString('Differenza annua', $html);
    }

    public function offerUsesTheSelectedActivationMonthAndAllowsNoOptionalDiscounts(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Energia', ['01' => '0.2'])
            . EnergyXml::discount('Sconto a termine', '0.02', unit: '03', extra: '<PeriodoValidita><VALIDO_FINO>12/2027</VALIDO_FINO></PeriodoValidita>')
            . EnergyXml::discount('Sconto posta', '7', '01');
        $xml = EnergyXml::tariff('01', $parts);
        [$id] = $this->createVersions([$xml]);
        $key = array_key_first(OfferSimulation::fromVersion($xml)->options()->discountsToCheck);
        $request = $this->post("/energy/offer/view/$id", [], [
            'f1' => '1000', 'f2' => '0', 'f3' => '0', 'startMonth' => '2027-07', 'conditions' => '',
            'decisions' => [$key => '1'],
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Mese di attivazione', $html);
        assertStringContainsString('Attivazione 07/2027', $html);
        assertStringContainsString('Prezzo medio applicato', $html);
        assertStringContainsString('190,00 €', $html);
        assertStringNotContainsString('Sconto · Sconto posta', $html);
    }

    public function offerEstimateExplainsExcludedComponents(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Luce', ['01' => '0.2'])
            . EnergyXml::component('Prezzo &lt;speciale&gt;', ['01' => '0.8'], extra: '<CONSUMO_DA>100</CONSUMO_DA>');
        [$id] = $this->createVersions([EnergyXml::tariff('01', $parts)]);
        $request = $this->post("/energy/offer/view/$id", [], ['f1' => '100', 'f2' => '0', 'f3' => '0']);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Stima parziale', $html);
        assertStringContainsString('Prezzo &lt;speciale&gt; · Gli scaglioni di consumo sono incompleti o sovrapposti.', $html);
        assertStringContainsString('20,00 €', $html);
        assertStringNotContainsString('Prezzo <speciale>', $html);
    }

    public function unsupportedSingleOfferShowsTheReasonWithoutAForm(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Quota', ['' => '96'], '01')
            . EnergyXml::component('Prezzo', ['01' => '0.8'], extra: '<CONSUMO_DA>100</CONSUMO_DA>');
        [$id] = $this->createVersions([EnergyXml::tariff('01', $parts)]);
        $request = $this->post("/energy/offer/view/$id", [], ['f1' => '100', 'f2' => '0', 'f3' => '0']);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Non calcolabile', $html);
        assertStringContainsString('Manca un prezzo a consumo utilizzabile', $html);
        assertStringNotContainsString('name="f1"', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
    }

    public function offerPostRequiresTheOfferDetailPermission(): void
    {
        $this->loginForInspectionOnly();
        $request = $this->indexedOfferRequest(['indexPrice' => '0.1']);
        assertSame(403, $this->runner->runAndGetResponse($request)->getStatusCode());
    }

    public function offerPostRejectsInvalidCsrfTokens(): void
    {
        $this->login('ADMIN');
        $request = $this->indexedOfferRequest(['indexPrice' => '0.1', '_csrf' => '']);
        assertSame(422, $this->runner->runAndGetResponse($request)->getStatusCode());
    }

    public function comparatorRequiresItsOwnPermission(): void
    {
        $this->loginForOffersOnly();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/comparator'));
        assertSame(403, $response->getStatusCode());
        assertStringNotContainsString('href="/energy/comparator"', (string) $response->getBody());
    }

    public function townSearchRequiresComparatorAccess(): void
    {
        $this->loginForOffersOnly();
        $request = new ServerRequest(uri: '/energy/comparator/municipalities?q=Fi', queryParams: ['q' => 'Fi']);
        assertSame(403, $this->runner->runAndGetResponse($request)->getStatusCode());
    }

    public function comparatorPostRequiresAccess(): void
    {
        $this->loginForOffersOnly();
        assertSame(403, $this->runner->runAndGetResponse($this->post('/energy/comparator', [], []))->getStatusCode());
    }

    public function adminCanStartWithoutSavingAProfile(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $this->importPun();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/energy/comparator'));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('href="/energy/comparator"', $html);
        assertStringContainsString('name="municipality"', $html);
        assertStringContainsString('Ultimi 12 mesi', $html);
        assertStringNotContainsString('Classifica ·', $html);
    }

    public function adminCanLookUpTowns(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $request = new ServerRequest(uri: '/energy/comparator/municipalities?q=Fi', queryParams: ['q' => 'Fi']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(['Firenze (FI) · 048017'], json_decode((string) $response->getBody(), true));
    }

    public function comparatorRanksCompleteCostsAndShowsSellerRestrictionsAsText(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['contract' => 'mono', 'rate' => '0,18', 'monthly' => '10', 'cheaper' => '1']);
        assertStringContainsString('app-admin-grid', $html);
        assertStringContainsString('Classifica · 2', $html);
        assertStringContainsString('Da approfondire · 1', $html);
        assertStringContainsString('Non calcolabili · 1', $html);
        assertStringContainsString('Zona di fornitura · 1', $html);
        assertStringContainsString('660,00 €', $html);
        assertStringContainsString('396,00 €', $html);
        assertStringContainsString('+264,00 €', $html);
        assertStringContainsString('+22,00 €', $html);
        assertStringContainsString('Requisiti da verificare', $html);
        assertStringContainsString('&lt;script&gt;vincolo&lt;/script&gt;', $html);
        assertStringNotContainsString('<script>vincolo</script>', $html);
        assertStringContainsString('/energy/offer/view/', $html);
        assertStringNotContainsString('EXPENSIVE', $html);
        assertStringNotContainsString('EXPIRED', $html);
        assertStringNotContainsString('OTHER-ZONE', $html);
        assertStringNotContainsString('FUTURE', $html);
        assertStringNotContainsString('f1=1000', $html);
    }

    public function publicComparisonUsesTheSameDomesticPricesAndProtectsTheBackOffice(): void
    {
        $this->comparatorData(domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $result = $this->publicComparison([
            'code' => 'OLD', 'currentPriceType' => '01', 'f1' => '1000', 'f2' => '1200', 'f3' => '800',
        ]);
        $html = $result['html'];
        assertStringContainsString('Firenze (FI)', $html);
        assertStringContainsString('Spesa attuale stimata in un anno · 1.101,14 €', $html);
        assertStringContainsString('876,74 €', $html);
        assertStringContainsString('+224,40 €', $html);
        assertStringContainsString('&lt;script&gt;vincolo&lt;/script&gt;', $html);
        assertStringContainsString('CHEAP', $html);
        assertStringContainsString('EXPENSIVE', $html);
        assertTrue(strpos($html, 'CHEAP') < strpos($html, 'EXPENSIVE'));
        foreach (['<script>', 'OTHER-ZONE', 'FUTURE', 'EXPIRED', 'OPTIONAL', 'UNSUPPORTED', 'Fasce stimate', '/energy/', 'source_xml'] as $hidden) {
            assertStringNotContainsString($hidden, $html);
        }
    }

    #[Examples(values: ['code' => 'UNKNOWN'], message: 'prezzi verificati in bolletta', saving: true)]
    #[Examples(values: ['code' => 'OLD'], message: 'Con le condizioni in archivio la stima sarebbe 1.101,14 €', saving: true)]
    #[Examples(values: ['billRate' => '2'], message: 'anomali', saving: false)]
    #[Examples(values: ['billMode' => 'pun', 'currentPriceType' => '02'], message: 'Mancano i dati di mercato', saving: false)]
    public function publicComparisonUsesConfirmedRecurringPricesEvenWithoutACatalogMatch(Example $example): void
    {
        $this->comparatorData(domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $bill = [
            'currentPriceType' => '01', 'billMode' => 'mono', 'billRate' => '0,185',
            'billDispatch' => '0.015', 'billMonthly' => '12', 'other' => '9999',
        ];
        $html = $this->publicComparison($example['values'] + $bill)['html'];
        assertStringContainsString($example['message'], $html);
        assertStringContainsString('CHEAP', $html);
        if ($example['saving']) {
            assertStringContainsString('Spesa attuale stimata in un anno', $html);
            assertStringContainsString('Risparmio annuo', $html);
        } else {
            assertStringContainsString('Risparmio non stimabile', $html);
            assertStringNotContainsString('Risparmio annuo', $html);
        }
    }

    public function publicComparisonShowsAlternativesWithoutInventingSavings(): void
    {
        $this->comparatorData(extra: 12, domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $profile = [
            'municipality' => '048017', 'code' => 'UNKNOWN', 'contract' => 'mono', 'rate' => '2', 'monthly' => '0',
        ];
        $html = $this->publicComparison($profile)['html'];
        assertStringContainsString('Fasce stimate', $html);
        assertStringContainsString('Risparmio non stimabile', $html);
        assertStringContainsString('CHEAP', $html);
        assertStringContainsString('/confronta-offerte?page=2', $html);
        assertStringNotContainsString('Risparmio annuo', $html);
        assertStringNotContainsString('UNKNOWN', $html);
        assertStringNotContainsString('annual=', $html);
    }

    public function publicComparisonPaginatesTheRanking(): void
    {
        $this->comparatorData(extra: 12, domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $second = $this->publicComparison([], query: ['page' => '2'])['html'];
        assertStringContainsString('EXPENSIVE', $second);
        assertStringNotContainsString('CHEAP', $second);
    }

    public function publicComparisonExcludesTheCurrentCodeEvenIfThePriceTypeDiffers(): void
    {
        $this->comparatorData(domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $current = $this->publicComparison(['code' => 'CHEAP', 'currentPriceType' => '02'])['html'];
        assertStringContainsString('Risparmio non stimabile', $current);
        assertStringNotContainsString('CHEAP', $current);
    }

    #[Examples(values: ['billMode' => 'mono', 'currentPriceType' => '01', 'billRate' => '0.1', 'billMonthly' => '0'], field: 'billDispatch', message: 'Indica l’importo')]
    #[Examples(values: ['municipality' => 'Frazione (FI)'], field: 'municipality', message: 'Comune non riconosciuto')]
    #[Examples(values: ['municipality' => 'Firenze (PI)'], field: 'municipality', message: 'Comune non riconosciuto')]
    #[Examples(values: ['municipality' => '999999'], field: 'municipality', message: 'Comune non riconosciuto')]
    #[Examples(values: ['f1' => '0', 'f2' => '1', 'f3' => '2'], field: 'annual', message: 'La somma')]
    #[Examples(values: ['municipality' => 'Firenze', 'annual' => ''], field: 'annual', message: '12 mesi')]
    public function publicComparisonChecksTheProfileAndTerritoryBeforeRanking(Example $example): void
    {
        $this->comparatorData(domestic: true);
        $data = $this->publicComparison($example['values'], 422);
        assertStringContainsString($example['message'], $data['errors'][$example['field']][0]);
    }

    public function publicComparisonWarnsIfDomesticRatesAreMissing(): void
    {
        $this->comparatorData(domestic: true);
        $rates = $this->publicComparison([], 503);
        assertStringContainsString('Mancano alcune tariffe', $rates['warning']);
    }

    public function publicComparisonDoesNotChooseBetweenTownsWithTheSameName(): void
    {
        $this->comparatorData(domestic: true);
        $container = $this->runner->getContainer();
        $log = $container->get(ImportLogRepository::class)->start(ImportLogEntity::ISTAT);
        $container->get(MunicipalityRepository::class)->insert([
            new MunicipalityEntity('016065', 'Castro', '016', 'Bergamo', 'BG', '03', 'Lombardia'),
            new MunicipalityEntity('075096', 'Castro', '075', 'Lecce', 'LE', '16', 'Puglia'),
        ], (int) $log->id);
        $data = $this->publicComparison(['municipality' => 'Castro'], 422);
        assertStringContainsString('ambiguo', $data['errors']['municipality'][0]);
    }

    public function publicComparisonWarnsIfNoOfferCanBeRanked(): void
    {
        $this->comparatorData(domestic: false);
        $this->importTariffs('20010202', '41.180000');
        $html = $this->publicComparison([])['html'];
        assertStringContainsString('Nessuna offerta con una spesa stimabile', $html);
        assertStringNotContainsString('app-admin-grid', $html);
    }

    public function publicComparisonWarnsBeforeTheFirstImport(): void
    {
        $data = $this->publicComparison([], 503);
        assertStringContainsString('Il catalogo o i dati dei comuni', $data['warning']);
    }

    public function publicLocalitiesDistinguishProvincesAmbiguitiesAndMunicipalityNames(): void
    {
        $this->localityData();
        $response = $this->runner->runAndGetResponse(new ServerRequest(uri: '/localita-fornitura'));
        assertSame(200, $response->getStatusCode());
        $names = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        assertSame(['San Lorenzo (RC)'], $names['SAN PANTALEONE (RC)']);
        assertSame(['Grumello del Monte (BG)'], $names['SAN PANTALEONE (BG)']);
        sort($names['BORGO (RC)']);
        assertSame(['Condofuri (RC)', 'San Lorenzo (RC)'], $names['BORGO (RC)']);
        assertSame(false, isset($names['SAN LORENZO (RC)']));
        $towns = $this->runner->getContainer()->get(MunicipalityReader::class);
        assertSame('080073', $towns->resolve('San Lorenzo (RC)')?->code);
        assertSame('080073', $towns->resolve('Riva (RC)')?->code);
        assertSame('080029', $towns->resolve('RIVÀ (RC)')?->code);
    }

    public function publicComparisonResolvesLocalitiesEvenWhenTheBrowserLookupFailed(): void
    {
        $this->comparatorData(domestic: true);
        $this->localityData();
        $this->importTariffs('20010202', '41.180000');
        $data = $this->publicComparison(['municipality' => 'SAN PANTALEONE (RC)']);
        assertStringContainsString('San Lorenzo (RC)', $data['html']);
    }

    public function publicComparisonRequiresConfirmationForAmbiguousLocalities(): void
    {
        $this->comparatorData(domestic: true);
        $this->localityData();
        $data = $this->publicComparison(['municipality' => 'Borgo (RC)'], 422);
        assertStringContainsString('ambiguo', $data['errors']['municipality'][0]);
    }

    private function localityData(): void
    {
        $container = $this->runner->getContainer();
        $log = $container->get(ImportLogRepository::class)->start(ImportLogEntity::ISTAT);
        $container->get(MunicipalityRepository::class)->insert([
            new MunicipalityEntity('080073', 'San Lorenzo', '080', 'Reggio Calabria', 'RC', '18', 'Calabria'),
            new MunicipalityEntity('080029', 'Condofuri', '080', 'Reggio Calabria', 'RC', '18', 'Calabria'),
            new MunicipalityEntity('016120', 'Grumello del Monte', '016', 'Bergamo', 'BG', '03', 'Lombardia'),
        ], (int) $log->id);
        $container->get(LocalityRepository::class)->insert([
            new LocalityEntity('08007310006', '080073', 'San Pantaleone'),
            new LocalityEntity('01612010002', '016120', 'San Pantaleone'),
            new LocalityEntity('08007310010', '080073', 'Borgo'),
            new LocalityEntity('08002910001', '080029', 'Borgo'),
            new LocalityEntity('08002910002', '080029', 'San Lorenzo'),
            new LocalityEntity('08007310011', '080073', 'Riva'),
            new LocalityEntity('08002910003', '080029', 'Rivà'),
        ], (int) $log->id);
    }

    public function publicComparisonRequiresCsrf(): void
    {
        $response = $this->runner->runAndGetResponse(new ServerRequest(
            uri: '/confronta-offerte',
            method: 'POST',
            headers: ['Accept' => 'application/json'],
        ));
        assertSame(422, $response->getStatusCode());
    }

    public function domesticComparatorWaitsForRatesBeforeRanking(): void
    {
        $this->login('ADMIN');
        $this->comparatorData(domestic: true);
        $profile = ['customer' => '01', 'residence' => '02', 'power' => '3'];
        $manual = ['contract' => 'mono', 'rate' => '0,18', 'monthly' => '10'];
        $missing = $this->comparison($profile + $manual);
        assertStringContainsString('Classifica e risparmi sospesi', $missing);
        assertStringContainsString('Classifica · 0', $missing);
        assertStringNotContainsString('Contratto attuale · 660,00 €', $missing);
    }

    private function domesticComparison(string $residence, bool $catalog = false): string
    {
        $this->login('ADMIN');
        $previous = $this->comparatorData(domestic: true);
        $this->importTariffs('20010202', '41.180000');
        $contract = $catalog
            ? ['contract' => 'catalog', 'code' => 'OLD', 'version' => (string) $previous]
            : ['contract' => 'mono', 'rate' => '0,18', 'monthly' => '10'];
        return $this->comparison(['customer' => '01', 'residence' => $residence, 'power' => '3'] + $contract);
    }

    public function domesticComparatorUsesGrossAmountsForManualContracts(): void
    {
        $html = $this->domesticComparison('02');
        assertStringContainsString('Contratto attuale · 1.167,14 €', $html);
        assertStringContainsString('876,74 €', $html);
        assertStringContainsString('+290,40 €', $html);
        assertStringContainsString('Oneri di sistema', $html);
    }

    public function domesticComparatorUsesTheResidentExciseRelief(): void
    {
        $resident = $this->domesticComparison('01');
        assertStringContainsString('Contratto attuale · 1.026,58 €', $resident);
        assertStringContainsString('+290,40 €', $resident);
    }

    public function domesticComparatorRecalculatesVatWithoutEntryDiscountsOnRetiredContracts(): void
    {
        $catalog = $this->domesticComparison('02', catalog: true);
        assertStringContainsString('Contratto attuale · 1.101,14 €', $catalog);
        assertStringContainsString('+224,40 €', $catalog);
    }

    public function comparatorListsVersionsOfARetiredCodeBeforeSimulating(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $data = ['contract' => 'catalog', 'code' => 'OLD'];
        $lookup = $this->comparison($data + ['lookup' => '1']);
        assertStringContainsString('Versione osservata dal', $lookup);
        assertStringNotContainsString('Classifica ·', $lookup);
    }

    public function comparatorAcceptsRetiredVersionsAndExcludesEntryBonuses(): void
    {
        $this->login('ADMIN');
        $previous = $this->comparatorData();
        $data = ['contract' => 'catalog', 'code' => 'OLD'];
        $html = $this->comparison($data + ['version' => (string) $previous]);
        assertStringContainsString('Contratto attuale · 600,00 €', $html);
        assertStringContainsString('+204,00 €', $html);
        assertTrue(strpos($html, 'CHEAP') < strpos($html, 'EXPENSIVE'));
    }

    public function comparatorRejectsAnUnrelatedVersion(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $data = ['contract' => 'catalog', 'code' => 'OLD'];
        $wrong = $this->comparison($data + ['version' => '999999999']);
        assertStringContainsString('Seleziona la versione del tuo contratto', $wrong);
        assertStringNotContainsString('Risparmio annuo', $wrong);
    }

    public function comparatorUsesOnePunAndTheLatestTariffsEvenForARetiredContract(): void
    {
        $this->login('ADMIN');
        $previous = $this->comparatorData(indexed: true);
        $this->importPun();
        $container = $this->runner->getContainer();
        $logs = $container->get(ImportLogRepository::class);
        foreach (['2001-02-01' => '0.05', '2001-02-02' => '0.01'] as $date => $amount) {
            $log = $logs->start(ImportLogEntity::TARIFF);
            $container->get(TariffRepository::class)->save(
                new TariffEntity($date, 'pd', BigDecimal::of($amount), TariffEntity::PORTAL, (int) $log->id),
                true,
            );
            $lossRate = $date === '2001-02-01' ? '0.2' : '0.1';
            $container->get(TariffRepository::class)->save(
                new TariffEntity($date, 'lambda', BigDecimal::of($lossRate), TariffEntity::PORTAL, (int) $log->id),
                true,
            );
            $log->status = ImportLogEntity::IMPORTED;
            $logs->finish($log);
        }
        $html = $this->comparison([
            'contract' => 'catalog', 'code' => 'OLD', 'version' => (string) $previous,
            'indexMode' => 'year', 'indexPrice' => '9.99', 'priceType' => '02',
        ]);
        assertStringContainsString('Contratto attuale · 420,00 €', $html);
        assertStringContainsString('390,00 €', $html);
        assertStringContainsString('+30,00 €', $html);
        assertStringContainsString('INDICIZZATA', $html);
        assertStringContainsString('&lt;em&gt;Indice&lt;/em&gt;', $html);
        assertStringNotContainsString('EXPENSIVE', $html);
    }

    public function manualPunContractIncludesLossesOnTheIndexOnly(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $this->importTariffs('20010202', '41.180000');
        $html = $this->comparison(['contract' => 'pun', 'rate' => '0.02', 'monthly' => '5']);
        assertStringContainsString('Contratto attuale · 450,00 €', $html);
        assertStringContainsString('aggiunge il 10% solo al PUN', $html);
    }

    public function missingLossRateBlocksManualPunSavingsAndKeepsFixedOffers(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['contract' => 'pun', 'rate' => '0.02', 'monthly' => '5']);
        assertStringContainsString('Manca il fattore di perdita di rete', $html);
        assertStringContainsString('Risparmio non disponibile', $html);
        assertStringNotContainsString('Contratto attuale · 420,00 €', $html);
        assertStringContainsString('CHEAP', $html);
    }

    public function missingTariffsBlockSavingsWithoutDiscardingTheRemainingOffers(): void
    {
        $this->login('ADMIN');
        $previous = $this->comparatorData(indexed: true);
        $html = $this->comparison(['contract' => 'catalog', 'code' => 'OLD', 'version' => (string) $previous, 'cheaper' => '1']);
        assertStringContainsString('Risparmio non disponibile', $html);
        assertStringContainsString('Parametro non disponibile per questa edizione.', $html);
        assertStringContainsString('CHEAP', $html);
        assertStringNotContainsString('Risparmio annuo', $html);
    }

    public function comparatorPaginatesAfterSorting(): void
    {
        $this->login('ADMIN');
        $this->comparatorData(16);
        $first = $this->comparison(['search' => 'EXTRA-']);
        assertStringContainsString('EXTRA-16', $first);
        assertStringContainsString('/energy/comparator?page=2', $first);
        assertStringNotContainsString('EXTRA-01', $first);
    }

    public function comparatorPreservesTheProfileByPost(): void
    {
        $this->login('ADMIN');
        $this->comparatorData(16);
        $second = $this->comparison(['search' => 'EXTRA-'], ['page' => '2']);
        assertStringContainsString('EXTRA-01', $second);
        assertStringNotContainsString('EXTRA-16', $second);
        assertStringContainsString('Firenze (FI) · 048017', $second);
    }

    public function comparatorReviewsIncompleteOffers(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['show' => 'review']);
        assertStringContainsString('OPTIONAL', $html);
        assertStringContainsString('Seleziona almeno una voce a consumo.', $html);
        assertStringContainsString('name="choices[', $html);
        assertStringNotContainsString('CHEAP', $html);
    }

    /** @return array{array, int, string} */
    private function contractsWithOptionalFees(): array
    {
        $this->login('ADMIN');
        $fee = EnergyXml::component('Canone &lt;XML&gt;', ['' => '96'], '01', type: '02');
        $previous = $this->comparatorData(fee: $fee);
        $versions = $this->runner->getContainer()->get(OfferReader::class)->versionsByCode('EXPENSIVE');
        $candidate = array_key_first($versions);
        $key = array_key_first(OfferSimulation::fromVersion(EnergyXml::tariff('01', $fee))->options()->chargesToCheck);
        $contract = ['contract' => 'catalog', 'code' => 'OLD', 'version' => (string) $previous];
        return [$contract, $candidate, $key];
    }

    public function comparatorShowsBothScenariosWithoutEntryBonusesOnTheCurrentContract(): void
    {
        [$contract, $candidate, $key] = $this->contractsWithOptionalFees();
        $review = $this->comparison($contract + ['show' => 'review']);
        assertStringContainsString('Classifica · 1', $review);
        assertStringContainsString('Da approfondire · 2', $review);
        assertStringContainsString('Risparmio non disponibile', $review);
        assertStringContainsString('Senza le voci da verificare · 600,00 €', $review);
        assertStringContainsString('Con le voci da verificare · 696,00 €', $review);
        assertStringContainsString('Senza le voci da verificare · 750,00 €', $review);
        assertStringContainsString('Con le voci da verificare · 846,00 €', $review);
        assertStringContainsString('Canone &lt;XML&gt; · 96,00 €/anno', $review);
        assertStringContainsString('name="choices[' . $candidate . '][' . $key . ']"', $review);
        assertStringNotContainsString('Risparmio annuo', $review);
    }

    public function comparatorWaitsForTheReferenceBeforeShowingSavings(): void
    {
        [$contract, $candidate, $key] = $this->contractsWithOptionalFees();
        $choices = [$candidate => [$key => '0']];
        $ranked = $this->comparison($contract + ['choices' => $choices]);
        assertStringContainsString('Classifica · 2', $ranked);
        assertStringContainsString('Risparmio non disponibile', $ranked);
        assertStringNotContainsString('Risparmio annuo', $ranked);
    }

    public function comparatorUsesIndependentChoicesForTheSameFeeOnTwoContracts(): void
    {
        [$contract, $candidate, $key] = $this->contractsWithOptionalFees();
        $choices = [$candidate => [$key => '0'], $contract['version'] => [$key => '1']];
        $confirmed = $this->comparison($contract + ['choices' => $choices]);
        assertStringContainsString('Contratto attuale · 696,00 €', $confirmed);
        assertStringContainsString('-54,00 €', $confirmed);
        assertStringContainsString('value="0" selected', $confirmed);
    }

    public function comparatorPreservesExcludedFeesOnOtherPages(): void
    {
        [$contract, $candidate, $key] = $this->contractsWithOptionalFees();
        $choices = [$candidate => [$key => '0'], $contract['version'] => [$key => '1']];
        $otherPage = $this->comparison($contract + ['show' => 'review', 'choices' => $choices]);
        assertStringContainsString('name="choices[' . $candidate . '][' . $key . ']" value="0"', $otherPage);
    }

    public function comparatorRanksConfirmedFeesOnce(): void
    {
        [$contract, $candidate, $key] = $this->contractsWithOptionalFees();
        $choices = [$candidate => [$key => '1'], $contract['version'] => [$key => '1']];
        $included = $this->comparison($contract + ['choices' => $choices]);
        assertStringContainsString('-150,00 €', $included);
        assertStringNotContainsString('Senza le voci da verificare', $included);
    }

    public function optionalRatesAndPowerAreSeparateChoicesWithAnnualPreviews(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('Base', ['01' => '0.1'])
            . EnergyXml::component('Quota &lt;F1&gt;', ['01' => '0.0022'], type: '02')
            . EnergyXml::component('Potenza', ['' => '15'], '02', type: '02');
        $xml = EnergyXml::tariff('01', $parts);
        [$id] = $this->createVersions([$xml]);
        $request = $this->post("/energy/offer/view/$id", [], ['f1' => '10000', 'f2' => '0', 'f3' => '0', 'power' => '6']);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Voce a consumo · Quota &lt;F1&gt; · 0,0022 €/kWh', $html);
        assertStringContainsString('Quota potenza · Potenza · 15,00 €/kW/anno', $html);
        assertStringContainsString('1.000,00 €', $html);
        assertStringContainsString('1.112,00 €', $html);
        assertStringNotContainsString('Spesa annua stimata', $html);
    }

    public function impactWarnsAboutAnAnomalousPriceOnlyOnTheAffectedEdition(): void
    {
        $this->login('ADMIN');
        $before = EnergyXml::tariff('01', EnergyXml::component('Base', ['01' => '0.1'])
            . EnergyXml::component('Verde &lt;XML&gt;', ['01' => '0.01'], area: '06', type: '02'));
        $after = str_replace('>0.01<', '>10<', $before);
        $profile = ['f1' => '10000', 'f2' => '0', 'f3' => '0', 'conditions' => ['green']];
        $request = $this->requestForVersions([$before, $after], $profile);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Importi da verificare', $html);
        assertStringContainsString('Verde &lt;XML&gt; · Monoraria · 10,000 €/kWh', $html);
        assertStringContainsString('Prezzo insolito', $html);
        assertStringNotContainsString('Verde <XML>', $html);
    }

    public function comparatorSeparatesDiscountEntitlementAndPriceVerification(): void
    {
        $this->login('ADMIN');
        $discount = EnergyXml::discount('Socio', '0.0022', '99', '03', requirement: 'Requisito &lt;XML&gt;');
        $this->comparatorData(fee: $discount);
        $candidate = array_key_first($this->runner->getContainer()->get(OfferReader::class)->versionsByCode('EXPENSIVE'));
        $xml = EnergyXml::tariff('01', EnergyXml::component('Base', ['01' => '0.25']) . $discount);
        $options = OfferSimulation::fromVersion($xml)->options();
        $key = array_key_first($options->confirmations);
        $credit = array_key_first($options->discountsToCheck);
        $html = $this->comparison(['show' => 'review', 'choices' => [$candidate => [$key => '1']]]);
        assertStringContainsString('Da approfondire · 2', $html);
        assertStringContainsString('Verifica se lo sconto si aggiunge al prezzo o è già compreso.', $html);
        assertStringContainsString('Requisito &lt;XML&gt;', $html);
        assertStringContainsString('name="choices[' . $candidate . '][' . $credit . ']"', $html);
        assertStringContainsString('Già incluso o non cumulabile', $html);
        assertStringContainsString('750,00 €', $html);
        assertStringContainsString('743,40 €', $html);
    }

    public function suspiciousReferenceWithholdsSavingsButKeepsValidAlternatives(): void
    {
        $this->login('ADMIN');
        $previous = $this->comparatorData(fee: EnergyXml::component('Verde', ['01' => '10'], area: '06', type: '02'));
        $html = $this->comparison([
            'contract' => 'catalog', 'code' => 'OLD', 'version' => (string) $previous,
            'choices' => [$previous => ['green' => '1']],
        ]);
        assertStringContainsString('Classifica · 2', $html);
        assertStringContainsString('Prezzo insolito', $html);
        assertStringContainsString('Risparmio non disponibile', $html);
        assertStringNotContainsString('Risparmio annuo', $html);
    }

    public function unusualManualPricesCannotFabricateSavings(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['contract' => 'mono', 'rate' => '2,5', 'monthly' => '10']);
        assertStringContainsString('Classifica · 2', $html);
        assertStringContainsString('Verifica gli importi e le unità di misura inseriti', $html);
        assertStringNotContainsString('Risparmio annuo', $html);
    }

    public function comparatorRejectsInconsistentTowns(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['municipality' => 'Pisa (PI) · 048017']);
        assertStringContainsString('Scegli un comune', $html);
        assertStringNotContainsString('Classifica ·', $html);
    }

    public function comparatorWarnsWhenANewEditionArrives(): void
    {
        $this->login('ADMIN');
        $this->comparatorData();
        $html = $this->comparison(['edition' => '2000-01-01']);
        assertStringContainsString('È disponibile un nuovo catalogo', $html);
    }

    public function comparatorRejectsInvalidCsrf(): void
    {
        $this->login('ADMIN');
        $bad = $this->post('/energy/comparator', [], ['_csrf' => '']);
        assertSame(422, $this->runner->runAndGetResponse($bad)->getStatusCode());
    }

    private function loginForComparatorOnly(): void
    {
        $container = $this->runner->getContainer();
        $permission = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code = 'ENERGY_COMPARATOR_ACCESS'",
        )->queryScalar();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test comparator only', code: 'TEST_COMPARATOR_ONLY'),
            [(int) $permission],
        );
        $this->login('TEST_COMPARATOR_ONLY');
        $this->comparatorData();
        $this->importPun();
    }

    public function comparatorPermissionAloneDoesNotExposeDetails(): void
    {
        $this->loginForComparatorOnly();
        $html = $this->comparison([]);
        assertStringContainsString('CHEAP', $html);
        assertStringNotContainsString('/energy/offer/view/', $html);
        assertStringNotContainsString('Ultimi 12 mesi', $html);
        assertStringNotContainsString('Codice offerta in bolletta', $html);
    }

    public function comparatorPermissionAloneCannotUseHistoricalPun(): void
    {
        $this->loginForComparatorOnly();
        assertStringNotContainsString('Classifica ·', $this->comparison(['indexMode' => 'year']));
    }

    public function comparatorPermissionAloneCannotReadOldVersionsByPost(): void
    {
        $this->loginForComparatorOnly();
        assertStringNotContainsString('Classifica ·', $this->comparison(['contract' => 'catalog', 'code' => 'OLD', 'version' => '1']));
    }

    private function publicComparison(array $values, int $status = 200, array $query = []): array
    {
        $request = $this->post('/confronta-offerte', $query, $values + [
            'municipality' => 'FIRENZE (FI)', 'residence' => '02', 'power' => '3', 'annual' => '3000',
        ]);
        $response = $this->runner->runAndGetResponse($request->withHeader('Accept', 'application/json'));
        assertSame($status, $response->getStatusCode());
        assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function comparison(array $values, array $query = []): string
    {
        $request = $this->post('/energy/comparator', $query, $values + [
            'customer' => '02', 'municipality' => '048017', 'power' => '6', 'startMonth' => '2027-01',
            'f1' => '1000', 'f2' => '1200', 'f3' => '800', 'indexMode' => 'manual', 'indexPrice' => '0,1',
        ]);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        return (string) $response->getBody();
    }

    private function comparatorData(int $extra = 0, bool $indexed = false, string $fee = '', bool $domestic = false): int
    {
        $container = $this->runner->getContainer();
        $logs = $container->get(ImportLogRepository::class);
        $log = $logs->start(ImportLogEntity::ISTAT);
        $container->get(MunicipalityRepository::class)->insert([
            new MunicipalityEntity('048017', 'Firenze', '048', 'Firenze', 'FI', '09', 'Toscana'),
        ], (int) $log->id);
        $log->status = ImportLogEntity::IMPORTED;
        $logs->finish($log);
        $offers = $container->get(OfferRepository::class);
        $catalogs = $container->get(CatalogRepository::class);
        $older = $catalogs->create(new CatalogEntity('2001-02-01', 'old.xml', str_repeat('a', 64)));
        $latest = $catalogs->create(new CatalogEntity('2001-02-02', 'new.xml', str_repeat('b', 64)));
        $component = static fn(string $rate): string => EnergyXml::component('Energia', ['01' => $rate]);
        $prices = [
            'OLD' => $component('0.2') . EnergyXml::discount('Bonus', '30') . EnergyXml::component('Ingresso', ['' => '10'], '05') . $fee,
            'EXPENSIVE' => $component('0.25') . $fee,
            'CHEAP' => $component('0.10') . EnergyXml::component('Quota', ['' => '96'], '01')
                . '<CondizioniContrattuali><LIMITANTE>01</LIMITANTE><DESCRIZIONE>&lt;script&gt;vincolo&lt;/script&gt;</DESCRIZIONE></CondizioniContrattuali>',
            'OPTIONAL' => EnergyXml::component('A scelta', ['01' => '0.04'], type: '02'),
            'UNSUPPORTED' => EnergyXml::component('Percentuale', ['01' => '1'], '06'),
            'OTHER-ZONE' => $component('0.01') . '<ZoneOfferta><REGIONE>01</REGIONE></ZoneOfferta>',
            'EXPIRED' => $component('0.02'), 'FUTURE' => $component('0.03'),
        ];
        for ($i = 1; $i <= $extra; $i++) {
            $prices[sprintf('EXTRA-%02d', $i)] = $component(sprintf('0.%03d', 200 - $i));
        }
        $variable = [];
        if ($indexed) {
            $index = '<RiferimentiPrezzoEnergia><IDX_PREZZO_ENERGIA>12</IDX_PREZZO_ENERGIA>'
                . '<ALTRO>&lt;em&gt;Indice&lt;/em&gt;</ALTRO></RiferimentiPrezzoEnergia>'
                . '<Dispacciamento><TIPO_DISPACCIAMENTO>02</TIPO_DISPACCIAMENTO></Dispacciamento>';
            $variable = ['OLD' => $index . $component('0.02'), 'INDICIZZATA' => $index . $component('0.01')];
        }
        $previous = 0;
        foreach ($variable + $prices as $code => $terms) {
            $xml = str_replace(
                ['</DettaglioOfferta>', '13/10/2026', '10/01/2027'],
                ['<OFFERTA_SINGOLA>SI</OFFERTA_SINGOLA><TIPOLOGIA_ATT_CONTR>99</TIPOLOGIA_ATT_CONTR></DettaglioOfferta>',
                    $code === 'FUTURE' ? '01/01/2098' : '01/01/2000', $code === 'EXPIRED' ? '01/02/2000' : '31/12/2099'],
                EnergyXml::tariff('01', $terms, $code, isset($variable[$code]) ? '02' : '01'),
            );
            if ($domestic) {
                $xml = str_replace('<TIPO_CLIENTE>02', '<TIPO_CLIENTE>01', $xml);
            }
            $node = new SimpleXMLElement($xml, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
            $version = (new OfferInput($node, $xml))->toVersion($offers->create(new OfferEntity($code, '00123456789')), $code === 'OLD' ? $older : $latest);
            $offers->createVersion($version);
            if ($code === 'OLD') {
                $previous = (int) $version->id;
                $offers->closeVersions([$previous], $latest);
            }
        }
        return $previous;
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
        assertStringContainsString('<title>Variazioni offerte</title>', $html);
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
        assertStringContainsString('Variazioni offerte · 01/02/2001 → 02/02/2001', $html);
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
        assertStringNotContainsString('name="indexPrice"', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function adminCanSimulateBothEditionsWithoutLosingTheReturnUrlOrHidingRows(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->simulationRequest([
            'f1' => '4000', 'f2' => '3000', 'f3' => '3000', 'indexPrice' => '0.1',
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

    public function indexedOfferShowsOnlyTheImpactOfSpreadAndAnnualCharges(): void
    {
        $this->login('ADMIN');
        $request = $this->indexedSimulationRequest('');
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('name="indexPrice"', $html);
        assertStringContainsString('PUN / indice (€/kWh)', $html);
        assertStringContainsString('Impatto a parità di indice', $html);
        assertStringContainsString('3.000 kWh', $html);
        assertStringContainsString('+21,00 €', $html);
        assertStringContainsString('+1,75 €', $html);
        assertStringContainsString('+9,00 €', $html);
        assertStringContainsString('+12,00 €', $html);
        assertStringContainsString('Voci del venditore · Importi annui', $html);
        assertStringContainsString('Variazioni rilevate', $html);
        assertStringNotContainsString('122,40 €', $html);
        assertStringNotContainsString('143,40 €', $html);
        assertStringNotContainsString('Variazione sulle voci incluse', $html);
        assertStringNotContainsString('Sole voci a consumo', $html);
        assertStringNotContainsString('%', strip_tags($html));
    }

    public function manualIndexShowsAnnualCostsAndKeepsTheSameSpreadAndFeeImpact(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->indexedSimulationRequest('0,100'));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('name="indexPrice" value="0,100"', $html);
        assertStringContainsString('Indice ipotizzato 0,100 €/kWh', $html);
        assertStringContainsString('422,40 €', $html);
        assertStringContainsString('443,40 €', $html);
        assertStringContainsString('+21,00 €', $html);
        assertStringContainsString('+1,75 €', $html);
        assertStringContainsString('+4,97%', $html);
        assertStringContainsString('326,40 € → 335,40 € (+2,76%)', $html);
        assertStringContainsString('Costi annui per componente', $html);
        assertStringContainsString('300,000 €', $html);
        assertStringContainsString('+9,000 €', $html);
        assertStringContainsString('+12,000 €', $html);
        assertStringNotContainsString('indexPrice=', $html);
        assertStringNotContainsString('Differenza calcolabile', $html);
    }

    public function zeroIndexShowsTotalsEvenWhenThePriceIsZero(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->indexedSimulationRequest('0'));
        $html = (string) $response->getBody();
        assertStringContainsString('Indice ipotizzato 0,000 €/kWh', $html);
        assertStringContainsString('122,40 €', $html);
        assertStringContainsString('143,40 €', $html);
        assertStringContainsString('+17,16%', $html);
    }

    public function invalidIndexKeepsTheInputAndShowsNoResult(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->indexedSimulationRequest('100'));
        $html = (string) $response->getBody();
        assertStringContainsString('name="indexPrice" value="100"', $html);
        assertStringContainsString('Inserisci un valore in €/kWh', $html);
        assertStringNotContainsString('Differenza annua', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function manualPriceCannotOverrideAnUnsupportedCoefficient(): void
    {
        $this->login('ADMIN');
        $response = $this->runner->runAndGetResponse($this->indexedSimulationRequest('0.100', '<COEFFICIENTE>1.1</COEFFICIENTE>'));
        $html = (string) $response->getBody();
        assertStringContainsString('coefficiente diverso da 1', $html);
        assertStringContainsString('Impatto a parità di indice', $html);
        assertStringContainsString('+21,00 €', $html);
        assertStringNotContainsString('name="indexPrice"', $html);
        assertStringNotContainsString('Costi annui per componente', $html);
    }

    public function historicalSimulationDefaultsToTheLastTwelveAvailableMonths(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $response = $this->runner->runAndGetResponse($this->indexedSimulationRequest(null));
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Ultimi 12 mesi · 12/2023 – 11/2024', $html);
        assertStringContainsString('Ultimo mese · 11/2024', $html);
        assertStringContainsString('Periodo personalizzato', $html);
        assertStringContainsString('Valore manuale', $html);
        assertStringContainsString('Solo variazioni', $html);
        assertStringContainsString('0,100 €/kWh', $html);
        assertStringNotContainsString('Differenza calcolabile', $html);
        assertStringNotContainsString('Differenza annua', $html);
    }

    public function descriptivePunReferenceEnablesHistoryInTheComparison(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $request = $this->indexedSimulationRequest('', EnergyXml::PUN_DESCRIPTION, ['indexMode' => 'latest']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('PUN storico 0,210 €/kWh', $html);
        assertStringContainsString('752,40 €', $html);
        assertStringContainsString('773,40 €', $html);
        assertStringContainsString('+21,00 €', $html);
    }

    public function annualPunUsesTheSameHistoryForBothVersionsAndIgnoresManualOverrides(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $this->importTariffs('20010202', '41.180000');
        $request = $this->indexedSimulationRequest('0.9', options: [
            'indexMode' => 'year', 'indexFrom' => '2023-11', 'indexTo' => '2023-11',
        ]);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Portale Offerte · 12/2023 – 11/2024 · PUN storico 0,100 €/kWh', $html);
        assertStringContainsString('aggiunge il 10% solo al PUN', $html);
        assertStringContainsString('452,40 €', $html);
        assertStringContainsString('473,40 €', $html);
        assertStringContainsString('+21,00 €', $html);
        assertStringContainsString('+4,64%', $html);
        assertStringNotContainsString('indexMode=', $html);
    }

    public function customPunPeriodIncludesBothEnds(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $request = $this->indexedSimulationRequest('', options: [
            'indexMode' => 'period', 'indexFrom' => '2024-10', 'indexTo' => '2024-11',
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('10/2024 – 11/2024 · PUN storico 0,150 €/kWh', $html);
        assertStringContainsString('572,40 €', $html);
        assertStringContainsString('593,40 €', $html);
    }

    public function incompletePunPeriodShowsAnErrorAndNoTotals(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $request = $this->indexedSimulationRequest('', options: [
            'indexMode' => 'period', 'indexFrom' => '2024-10', 'indexTo' => '2024-12',
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringContainsString('Il periodo PUN deve includere', $html);
        assertStringNotContainsString('Differenza annua', $html);
    }

    public function otherIndicesCannotUseHistoricalPunByDirectPost(): void
    {
        $this->login('ADMIN');
        $this->importPun();
        $xml = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.1']), index: '05');
        $request = $this->requestForVersions([$xml, $xml], [
            'f1' => '1', 'f2' => '2', 'f3' => '3', 'indexMode' => 'latest',
        ]);
        $html = (string) $this->runner->runAndGetResponse($request)->getBody();
        assertStringNotContainsString('Ultimo mese ·', $html);
        assertStringContainsString('Il periodo PUN deve includere', $html);
        assertStringNotContainsString('Differenza annua', $html);
    }

    public function inspectionAloneCannotReadHistoricalPricesThroughTheSimulation(): void
    {
        $this->importPun();
        $this->loginForInspectionOnly();
        $request = $this->indexedSimulationRequest('', options: ['indexMode' => 'latest']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringNotContainsString('href="/energy/market-price"', $html);
        assertStringNotContainsString('name="indexMode"', $html);
        assertStringNotContainsString('0,210 €/kWh', $html);
        assertStringNotContainsString('Differenza annua', $html);
    }

    public function changingIndexBlocksDirectSimulationRequests(): void
    {
        $this->login('ADMIN');
        $parts = EnergyXml::component('SPREAD', ['01' => '0.01']) . EnergyXml::component('Quota', ['' => '96'], '01');
        $request = $this->requestForVersions([
            EnergyXml::indexed('01', $parts, '12'),
            EnergyXml::indexed('01', $parts, '01'),
        ], ['f1' => '1000', 'f2' => '1200', 'f3' => '800', 'indexPrice' => '0.10']);
        $response = $this->runner->runAndGetResponse($request);
        assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        assertStringContainsString('Non calcolabile', $html);
        assertStringContainsString('È cambiato l’indice di riferimento', $html);
        assertStringNotContainsString('Calcola impatto', $html);
        assertStringNotContainsString('Differenza annua', $html);
        assertStringContainsString('Variazioni rilevate', $html);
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
        $this->loginForInspectionOnly();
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
        $rates = [
            ['01' => '0.175120', '02' => '0.188120', '03' => '0.158600'],
            ['01' => '0.192632', '02' => '0.206932', '03' => '0.174460'],
        ];
        $versions = [];
        foreach ($rates as $prices) {
            $versions[] = EnergyXml::tariff('03', EnergyXml::component('Prezzo fisso', $prices)
                . EnergyXml::component('Quota &lt;annua&gt;', ['' => '216'], '01')
                . EnergyXml::component('Ultima componente', ['01' => '0', '02' => '0', '03' => '0']) . $extra);
        }
        return $this->requestForVersions($versions, $values);
    }

    private function loginForInspectionOnly(): void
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
    }

    private function importTariffs(string $date, string $pcv): int
    {
        $dir = sys_get_temp_dir() . '/rates-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $path = $dir . '/PO_Parametri_Mercato_Libero_E_' . $date . '.csv';
        try {
            $csv = (string) file_get_contents(__DIR__ . '/../Support/Data/PO_Parametri_Mercato_Libero_E_20261225.csv');
            file_put_contents($path, str_replace('41.180000', $pcv, $csv) . "corrdisp,0.010877,TIDE\n");
            [$log] = iterator_to_array($this->runner->getContainer()->get(TariffImporter::class)->run($path));
            assertSame(ImportLogEntity::IMPORTED, $log->status);
            return (int) $log->id;
        } finally {
            unlink($path);
            rmdir($dir);
        }
    }

    private function importPun(): int
    {
        $log = $this->runner->getContainer()->get(PunImporter::class)->run(__DIR__ . '/../Support/Data/pun.csv');
        assertSame(ImportLogEntity::IMPORTED, $log->status);

        return (int) $log->id;
    }

    private function indexedSimulationRequest(?string $price, string $extra = '', array $options = []): ServerRequest
    {
        return $this->requestForVersions([
            EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.008800'])
                . EnergyXml::component('Quota fissa', ['' => '96'], '01'), extra: $extra),
            EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.011800'])
                . EnergyXml::component('Quota fissa', ['' => '108'], '01'), extra: $extra),
        ], $price === null ? null : $options + ['f1' => '1000', 'f2' => '1200', 'f3' => '800', 'indexPrice' => $price]);
    }

    /** @param list<string> $versions */
    private function requestForVersions(array $versions, ?array $values): ServerRequest
    {
        [$id] = $this->createVersions($versions);
        $query = ['from' => '2001-02-01', 'to' => '2001-02-02', '_return' => '/energy/inspection?status=price&page=2'];
        $path = "/energy/inspection/view/$id";
        return $values === null
            ? new ServerRequest(uri: $path . '?' . http_build_query($query), queryParams: $query)
            : $this->post($path, $query, $values);
    }

    private function loginForOffersOnly(): void
    {
        $container = $this->runner->getContainer();
        $permissions = $container->get(ConnectionInterface::class)->createCommand(
            "SELECT id FROM core_permission WHERE code IN ('ENERGY_OFFER_ACCESS', 'ENERGY_OFFER_VIEW_ALL')",
        )->queryColumn();
        $container->get(RoleRepository::class)->createWithPermissions(
            new RoleEntity(name: 'Test offers only', code: 'TEST_OFFERS_ONLY'),
            array_map('intval', $permissions),
        );
        $this->login('TEST_OFFERS_ONLY');
    }

    private function indexedOfferRequest(array $values): ServerRequest
    {
        $parts = EnergyXml::component('Spread', ['01' => '0.0088']) . EnergyXml::component('Quota', ['' => '96'], '01');
        [$id] = $this->createVersions([EnergyXml::indexed('01', $parts)]);
        return $this->post("/energy/offer/view/$id", [], $values + ['f1' => '1000', 'f2' => '1200', 'f3' => '800']);
    }

    /**
     * @param list<string> $versions
     * @return array{int, list<int>}
     */
    private function createVersions(array $versions): array
    {
        $container = $this->runner->getContainer();
        $offers = $container->get(OfferRepository::class);
        $catalogs = $container->get(CatalogRepository::class);
        $id = $offers->create(new OfferEntity('0001-D1', '00123456789'));
        $versionIds = [];
        foreach ($versions as $index => $xml) {
            $day = $index + 1;
            $catalog = $catalogs->create(new CatalogEntity("2001-02-0$day", "$day.xml", str_repeat((string) $day, 64)));
            $node = new SimpleXMLElement($xml, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
            $version = (new OfferInput($node, $xml))->toVersion($id, $catalog);
            if (isset($previous)) {
                $offers->closeVersions([$previous], $catalog);
            }
            $offers->createVersion($version);
            $previous = $version->id;
            $versionIds[] = $previous;
        }

        return [$id, $versionIds];
    }

    private function post(string $path, array $query, array $values): ServerRequest
    {
        $container = $this->runner->getContainer();
        $uri = $query === [] ? $path : $path . '?' . http_build_query($query);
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
        $id = $offers->create(new OfferEntity('TEST-HISTORY', '00123456789'));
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
