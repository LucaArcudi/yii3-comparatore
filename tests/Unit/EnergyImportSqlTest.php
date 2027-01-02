<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogHistory;
use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogInput;
use App\Energy\Catalog\CatalogReader;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\Commands\ImportCommand;
use App\Energy\Catalog\Commands\ImportHistoryCommand;
use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportChangeReader;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogReader;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Inspection\InspectionComparator;
use App\Energy\Inspection\InspectionReader;
use App\Energy\MarketPrice\Commands\ImportPunCommand;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Energy\MarketPrice\MarketPriceRepository;
use App\Energy\MarketPrice\PunCsvReader;
use App\Energy\MarketPrice\PunImporter;
use App\Energy\Municipality\Commands\ImportLocalitiesCommand;
use App\Energy\Municipality\Commands\ImportMunicipalitiesCommand;
use App\Energy\Municipality\IstatLocalityReader;
use App\Energy\Municipality\IstatWorkbook;
use App\Energy\Municipality\LocalityImporter;
use App\Energy\Municipality\LocalityRepository;
use App\Energy\Municipality\MunicipalityImporter;
use App\Energy\Municipality\MunicipalityReader;
use App\Energy\Municipality\MunicipalityRepository;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;
use App\Energy\Tariff\Commands\ImportTariffsCommand;
use App\Energy\Tariff\TariffCsvReader;
use App\Energy\Tariff\TariffImporter;
use App\Energy\Tariff\TariffReader;
use App\Energy\Tariff\TariffRepository;
use App\Tests\Support\Data\CatalogDownloads;
use App\Tests\Support\Data\EnergyXml;
use App\Tests\Support\Data\IstatDownloads;
use App\Tests\Support\Data\TariffDownloads;
use Codeception\Attribute\Group;
use Codeception\Test\Unit;
use Symfony\Component\Console\Tester\CommandTester;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Db\Cache\SchemaCache;
use Yiisoft\Db\Connection\ConnectionInterface;

#[Group('database')]
final class EnergyImportSqlTest extends Unit
{
    private ConnectionInterface $db;
    private ?ConnectionInterface $lockConnection = null;
    private CatalogImporter $importer;
    private string $directory;

    protected function _before(): void
    {
        $this->directory = sys_get_temp_dir() . '/energy-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->db = $this->connection();
        $this->db->beginTransaction();
        $this->importer = new CatalogImporter(
            $this->db,
            new CatalogRepository($this->db),
            new OfferReader($this->db),
            new OfferRepository($this->db),
            new ImportLogRepository($this->db),
            new CatalogXmlReader(),
            new OfferPortal(),
        );
    }

    protected function _after(): void
    {
        if (isset($this->db)) {
            try {
                $this->db->getTransaction()?->rollBack();
            } finally {
                $this->db->close();
                $this->lockConnection?->close();
            }
        }
        foreach ([...glob($this->directory . '/*.xml'), ...glob($this->directory . '/*.csv'), ...glob($this->directory . '/*.xlsx')] as $path) {
            unlink($path);
        }
        rmdir($this->directory);
    }

    public function testHistoryIncludesOnlyChangesAndReturnsInDateOrder(): void
    {
        $a = EnergyXml::offer('00001');
        $b = EnergyXml::offer('00002');
        $c = EnergyXml::offer('00003');
        $d = EnergyXml::offer('00004');
        $newPrice = EnergyXml::offer('00001', '0.192632');
        $first = $this->file('20261218', EnergyXml::catalog($a, $b, $c, $d));
        $second = $this->file('20261219', EnergyXml::catalog($newPrice, $c, $d, EnergyXml::offer('00005')));

        [$start, $change] = $this->importer->run([$second, $first]);
        self::assertSame(4, $start->new);
        self::assertSame(ImportLogEntity::IMPORTED, $change->status);
        self::assertSame([4, 1, 1, 2, 1], [$change->read, $change->new, $change->changed, $change->unchanged, $change->removed]);
        self::assertSame(5, $this->countRows('energy_offer'));
        self::assertSame(6, $this->countRows('energy_offer_version'));
        self::assertSame(4, $this->countRows('energy_offer_version WHERE until_catalog_id IS NULL'));
        self::assertSame(2, $this->countRows('energy_offer_version WHERE until_catalog_id = ' . $change->catalogId));
        self::assertSame(6, $this->countRows('energy_offer_price'));

        $prices = $this->db->createCommand(
            "SELECT p.amount FROM energy_offer_price p JOIN energy_offer_version v ON p.version_id = v.id
             JOIN energy_offer o ON v.offer_id = o.id WHERE o.code = '00001' ORDER BY v.id",
        )->queryColumn();
        self::assertSame(['0.175120000000', '0.192632000000'], $prices);

        $third = $this->file('20261220', EnergyXml::catalog($newPrice, $b, $c, $d, EnergyXml::offer('00005')));
        $return = $this->importer->run([$third])[0];
        self::assertSame(1, $return->returned);
        self::assertSame(0, $return->new);
        self::assertSame(5, $this->countRows('energy_offer'));
        self::assertSame(7, $this->countRows('energy_offer_version'));
        self::assertSame(5, $this->countRows('energy_offer_version WHERE until_catalog_id IS NULL'));

        $changes = $this->changes($change);
        self::assertSame(['00001' => 'changed', '00002' => 'removed', '00005' => 'new'], array_column($changes, 'operation', 'code'));
        self::assertNotNull($changes[0]['previous_id']);
        self::assertNotNull($changes[0]['version_id']);
        self::assertNull($changes[1]['version_id']);
        self::assertCount(4, $this->changes($start, ['operation' => 'new']));
        self::assertSame(['00002' => 'returned'], array_column($this->changes($return), 'operation', 'code'));
        self::assertCount(0, $this->changes($change, ['operation' => 'removed', 'search' => '00005']));
    }

    public function testHistoryCommandResumesWithoutReplacingCurrentVersionsOrEnqueuingOldTariffs(): void
    {
        $a = EnergyXml::offer('A');
        $b = EnergyXml::offer('B');
        $c = EnergyXml::offer('C');
        $d = EnergyXml::offer('D');
        $other = str_replace('00123456789', '99999999999', $a);
        $first = EnergyXml::catalog(EnergyXml::offer('A', '0.1'), $b, $c, $other);
        $second = EnergyXml::catalog($a, $b, $c, $d);
        $today = EnergyXml::catalog($a, $b, $c, $d, $other);
        $http = new CatalogDownloads([
            '20261214' => '', '20261215' => $first, '20261217' => $second, '20261218' => $today, '20261219' => '',
        ]);
        $portal = new OfferPortal($http);
        $catalogs = new CatalogRepository($this->db);
        $offers = new OfferReader($this->db);
        $command = new CommandTester(new ImportHistoryCommand(
            new CatalogHistory($catalogs, $portal),
            new CatalogImporter(
                $this->db,
                $catalogs,
                $offers,
                new OfferRepository($this->db),
                new ImportLogRepository($this->db),
                new CatalogXmlReader(),
                $portal,
            ),
        ));
        $options = ['--from' => '2026-12-15'];
        self::assertSame(1, $command->execute($options));
        $current = $this->importer->run([$this->file('20261218', $today)])[0];
        $active = $offers->versionsForImport();
        self::assertCount(5, $active);
        self::assertSame(1, $command->execute(['--from' => '2021-12-31']));
        self::assertSame(1, $command->execute(['--limit' => '0']));
        self::assertSame(1, $command->execute(['--expected-count' => '4']));
        self::assertSame(0, $command->execute($options + ['--dry-run' => true]));
        self::assertStringContainsString('2026-12-16', $command->getDisplay());
        self::assertSame(1, $this->countRows('energy_import_log'));
        self::assertSame(0, $command->execute($options + ['--limit' => '1']));
        self::assertSame('2026-12-17', $catalogs->oldestDate());
        self::assertSame(1, $command->execute($options + ['--limit' => '1', '--expected-count' => '3']));
        self::assertSame(2, $this->countRows('energy_catalog'));
        self::assertSame(0, $command->execute($options));
        self::assertSame(0, $command->execute($options));
        self::assertSame('2026-12-15', $catalogs->oldestDate());
        self::assertSame('2026-12-18', $catalogs->latestDate());
        self::assertEquals($active, $offers->versionsForImport());
        self::assertSame(5, $this->countRows('energy_offer'));
        self::assertSame(7, $this->countRows('energy_offer_version'));
        self::assertSame(4, $offers->getIndex(['edition' => '2026-12-15'])->count());
        self::assertSame(0, $offers->getIndex(['edition' => 'removed'])->count());
        self::assertSame(5, $offers->getIndex(['edition' => 'all'])->count());
        self::assertSame(['2026-12-18'], (new TariffReader($this->db))->pending());
        self::assertSame(['returned'], array_column($this->changes($current), 'operation'));
        $logs = new ImportLogReader($this->db);
        $row = $logs->getView((int) $current->id);
        self::assertSame(1, (int) $row['returned_count']);
        self::assertSame(0, (int) $row['new_count']);
        self::assertSame(1, $this->countRows('energy_import_log WHERE new_count = 1 AND changed_count = 1 AND removed_count = 1 AND unchanged_count = 2'));
        $earlier = CatalogInput::fromFile('PO_Offerte_E_MLIBERO_20261215.xml', $this->file('20261215', $first));
        self::assertSame('skipped', $this->importer->prepend($earlier, '2026-12-17')->status);
        self::assertSame('failed', $this->importer->prepend(
            CatalogInput::fromFile('PO_Offerte_E_MLIBERO_20261214.xml', $this->file('20261214', $first)),
            '2026-12-17',
        )->status);
        $future = $this->importer->run([$this->file('20261219', $today)])[0];
        self::assertSame(5, $future->unchanged);
    }

    public function testOfferListsAndPricesFollowTheSelectedEdition(): void
    {
        $a = EnergyXml::offer('00001');
        $b = EnergyXml::offer('00002');
        $newPrice = EnergyXml::offer('00001', '0.192632');
        $first = $this->file('20261218', EnergyXml::catalog($a, $b));
        $same = $this->file('20261219', EnergyXml::catalog($a, $b));
        $last = $this->file('20261220', EnergyXml::catalog($newPrice));
        $this->importer->run([$first, $same]);
        $this->importer->run([$last], 1);

        $reader = new OfferReader($this->db);
        $current = $reader->getIndex()->readOne();
        $previous = $reader->getIndex(['edition' => '2026-12-19', 'code' => '00001'])->readOne();
        self::assertSame('2026-12-18', $previous['observed_from']);
        self::assertSame('2026-12-20', $previous['observed_until']);
        self::assertSame('2026-12-20', $current['observed_from']);
        self::assertNull($current['observed_until']);
        self::assertSame(1, $reader->getIndex()->count());
        self::assertSame(1, $reader->getIndex(['edition' => '2026-12-20'])->count());
        self::assertSame(0, $reader->getIndex(['edition' => '2026-12-21'])->count());
        self::assertSame(2, $reader->getIndex(['edition' => 'all'])->count());
        $removed = $reader->getIndex(['edition' => 'removed'])->readOne();
        self::assertSame('00002', $removed['code']);

        $id = (int) $current['id'];
        $version = (int) $previous['version_id'];
        self::assertSame(2, $reader->history($id)->count());
        self::assertSame($current['version_id'], $reader->getView($id)['version_id']);
        self::assertSame($previous['version_id'], $reader->getView($id, $version)['version_id']);
        self::assertNull($reader->getView((int) $removed['id'], $version));
        self::assertSame('0.175120000000', $reader->prices($version)->readOne()['amount']);
        self::assertSame('0.192632000000', $reader->prices((int) $current['version_id'])->readOne()['amount']);

        $filters = ['name' => 'Sole', 'seller_vat' => '0012', 'customer_type' => '02', 'offer_type' => '01'];
        self::assertSame(1, $reader->getIndex($filters + ['valid_on' => '2026-10-13'])->count());
        self::assertSame(0, $reader->getIndex($filters + ['valid_on' => '2027-01-11'])->count());
        self::assertSame(0, $reader->getIndex(['customer_type' => '01'])->count());

        $return = $this->file('20261221', EnergyXml::catalog($newPrice, $b));
        $this->importer->run([$return]);
        self::assertSame(0, $reader->getIndex(['edition' => 'removed'])->count());
        self::assertSame(2, $reader->getIndex(['edition' => 'all'])->count());
        self::assertSame(1, $reader->getIndex(['edition' => '2026-12-20'])->count());
    }

    public function testInspectionUsesTheTwoSelectedEditionsAndRecognizesEarlierObservations(): void
    {
        $same = EnergyXml::offer('001');
        $calendar = EnergyXml::offer('002');
        $returned = EnergyXml::offer('003');
        $removed = EnergyXml::offer('004');
        $new = EnergyXml::offer('005');
        $price = EnergyXml::offer('006');
        $renamed = str_replace('Luce &amp; Sole', 'Solo prima', EnergyXml::offer('007'));
        $changed = str_replace('10/01/2027', '15/01/2027', $calendar);
        $editions = [
            '20261217' => [$returned, $calendar, $same],
            '20261218' => [$same, $calendar, $removed, $price, $renamed],
            '20261219' => [$calendar, EnergyXml::offer('008')],
            '20261220' => [$same, $changed, $returned, $new, EnergyXml::offer('006', '0.21'), EnergyXml::offer('007')],
            '20261221' => [$new],
        ];
        foreach ($editions as $date => $offers) {
            $file = $this->file((string) $date, EnergyXml::catalog(...$offers));
            $log = $this->importer->run([$file], count($offers))[0];
            self::assertSame(ImportLogEntity::IMPORTED, $log->status);
        }
        $reader = new InspectionReader($this->db, new OfferReader($this->db), new InspectionComparator(), new TariffReader($this->db));
        $dates = ['from' => '2026-12-18', 'to' => '2026-12-20'];
        $index = $reader->getIndex($dates + ['status' => 'all']);
        self::assertSame(7, $index['reader']->count());
        self::assertSame(5, $index['counts']['before']);
        self::assertSame(6, $index['counts']['after']);
        self::assertSame(4, $index['counts']['common']);
        self::assertSame(3, $index['counts']['changed']);
        self::assertSame(2, $index['counts']['review']);
        $statuses = [];
        foreach ($index['reader']->read() as $row) {
            $id = (int) $row['id'];
            $detail = $reader->getView($id, $dates['from'], $dates['to']);
            self::assertSame($detail['result']->status, $index['statuses'][$id]);
            self::assertSame(
                in_array($detail['result']->status, ['new', 'returned', 'removed'], true),
                $detail['simulation'] === null,
            );
            $statuses[$row['code']] = $index['statuses'][$id];
        }
        ksort($statuses);
        self::assertSame([
            '001' => 'unchanged', '002' => 'dates', '003' => 'returned', '004' => 'removed',
            '005' => 'new', '006' => 'price', '007' => 'commercial',
        ], $statuses);
        self::assertSame(2, $reader->getIndex($dates)['reader']->count());
        self::assertSame(1, $reader->getIndex($dates + ['status' => 'dates'])['reader']->count());
        self::assertSame('007', $reader->getIndex($dates + ['name' => 'Solo prima'])['reader']->readOne()['code']);
        self::assertSame(0, $reader->getIndex($dates + ['code' => '004'])['reader']->count());
        $absent = (new OfferReader($this->db))->getIndex(['edition' => 'all', 'code' => '008'])->readOne();
        self::assertNull($reader->getView((int) $absent['id'], $dates['from'], $dates['to']));
        self::assertSame(5, $this->countRows('energy_import_log'));
    }

    public function testIdenticalFileIsSkippedButANewEditionCanHaveIdenticalContent(): void
    {
        $xml = EnergyXml::catalog(EnergyXml::offer('00001'));
        $first = $this->file('20261218', $xml);
        $second = $this->file('20261219', $xml);
        [$start, $skip, $next] = $this->importer->run([$first, $first, $second]);
        self::assertSame($start->catalogId, $skip->catalogId);
        self::assertSame(ImportLogEntity::SKIPPED, $skip->status);
        self::assertSame(1, $next->unchanged);
        self::assertSame(2, $this->countRows('energy_catalog'));
        self::assertSame(1, $this->countRows('energy_offer_version'));
        self::assertSame(3, $this->countRows('energy_import_log WHERE finished_at IS NOT NULL'));

        $catalogs = new CatalogReader($this->db);
        $logs = new ImportLogReader($this->db);
        self::assertSame(['2026-12-19', '2026-12-18'], $catalogs->editionDates());
        self::assertSame(2, $catalogs->getIndex()->count());
        $filters = ['file_name' => '20261218', 'edition_date' => '2026-12-18'];
        self::assertSame($start->catalogId, (int) $catalogs->getIndex($filters, 'file_name')->readOne()['id']);
        $catalog = $catalogs->getView($start->catalogId);
        self::assertSame(1, (int) $catalog['read_count']);
        $import = $logs->getView((int) $start->id);
        self::assertSame(ImportLogEntity::IMPORTED, $import['status']);
        self::assertSame((int) $catalog['id'], (int) $import['catalog_id']);
        self::assertSame(1, $logs->getIndex(['status' => 'skipped', 'file_name' => '20261218'])->count());
        self::assertSame(0, $logs->getIndex(['started_at' => '2000-01-01'])->count());

        $conflict = $this->file('20261218', EnergyXml::catalog(EnergyXml::offer('00001', '0.40')));
        $older = $this->file('20261217', $xml);
        self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$conflict])[0]->status);
        self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$older])[0]->status);
        self::assertSame(2, $this->countRows('energy_catalog'));
    }

    public function testFailedEditionRollsBackAndStopsTheBatchButKeepsItsLog(): void
    {
        $a = EnergyXml::offer('00001');
        $b = EnergyXml::offer('00002');
        $first = $this->file('20261218', EnergyXml::catalog($a));
        $bad = $this->file('20261219', EnergyXml::catalog(EnergyXml::offer('00001', '0.22'), $b, $b));
        $last = $this->file('20261220', EnergyXml::catalog($a, $b));
        $http = new IstatDownloads();
        $command = new CommandTester(new ImportCommand($this->importer, $this->townImporter($http), $this->localityImporter($http)));
        $result = $command->execute(['files' => [$first, $bad, $last]], ['capture_stderr_separately' => true]);

        self::assertSame(1, $result);
        self::assertStringContainsString('COD_OFFERTA duplicato', $command->getErrorOutput());
        self::assertSame(1, $this->countRows('energy_catalog'));
        self::assertSame(1, $this->countRows('energy_offer'));
        self::assertSame(1, $this->countRows('energy_offer_version WHERE until_catalog_id IS NULL'));
        self::assertSame(1, $this->countRows('energy_offer_price'));
        self::assertSame(1, $this->countRows(
            "energy_import_log WHERE status = 'failed' AND read_count = 2 AND new_count = 0 AND catalog_id IS NULL
             AND file_sha256 IS NOT NULL AND finished_at IS NOT NULL",
        ));

        $truncated = $this->file('20261219', substr(EnergyXml::catalog($a, $b), 0, -10));
        self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$truncated])[0]->status);
        self::assertSame(1, $this->countRows('energy_offer_version'));
    }

    public function testYearEndTurnoverMustBeEntirelyExplainedByExpiry(): void
    {
        $expired = str_replace('10/01/2027', '31/12/2026', EnergyXml::offer('OLD'));
        $active = EnergyXml::offer('ACTIVE');
        $first = $this->file('20261231', EnergyXml::catalog($expired, $active));
        $partial = $this->file('20270101', EnergyXml::catalog(EnergyXml::offer('NEW')));
        $this->importer->run([$first]);
        self::assertSame('failed', $this->importer->run([$partial])[0]->status);
        $full = $this->file('20270101', EnergyXml::catalog($active, EnergyXml::offer('NEW')));
        $log = $this->importer->run([$full])[0];
        self::assertSame('imported', $log->status);
        self::assertSame(1, $log->removed);
        self::assertSame(1, $log->unchanged);
    }

    public function testUnexpectedLossRequiresVerifiedCountAndDoesNotCloseOffers(): void
    {
        $a = EnergyXml::offer('00001');
        $first = $this->file('20261218', EnergyXml::catalog($a, EnergyXml::offer('00002')));
        $second = $this->file('20261219', EnergyXml::catalog($a));
        $this->importer->run([$first]);

        self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$second])[0]->status);
        self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$second], 2)[0]->status);
        self::assertSame(2, $this->countRows('energy_offer_version WHERE until_catalog_id IS NULL'));
        self::assertSame(1, $this->importer->run([$second], 1)[0]->removed);
        self::assertSame(1, $this->countRows('energy_offer_version WHERE until_catalog_id IS NULL'));
    }

    public function testSecondConnectionCannotImportWhileTheLockIsHeld(): void
    {
        $this->lockConnection = $this->connection();
        $other = new CatalogRepository($this->lockConnection);
        self::assertTrue($other->acquireLock());
        try {
            $file = $this->file('20261218', EnergyXml::catalog(EnergyXml::offer('00001')));
            self::assertSame(ImportLogEntity::FAILED, $this->importer->run([$file])[0]->status);
            self::assertSame(0, $this->countRows('energy_catalog'));
        } finally {
            $other->releaseLock();
        }
        self::assertSame(ImportLogEntity::IMPORTED, $this->importer->run([$file])[0]->status);
    }

    public function testPunImportIsIncrementalAndTracksTheLastCorrectionOfEachMonth(): void
    {
        $path = $this->directory . '/prices.csv';
        $importer = $this->punImporter();
        $reader = new MarketPriceReader($this->db);
        $header = "AnnoMese;PUN (€/kWh)\n";
        file_put_contents($path, $header . "202412;0,113456789012\n202501;0,1");
        $first = $importer->run($path);
        self::assertSame(ImportLogEntity::IMPORTED, $first->status);
        self::assertSame(2, $first->new);
        self::assertSame(hash_file('sha256', $path), $first->fileSha256);
        self::assertSame(ImportLogEntity::SKIPPED, $importer->run($path)->status);
        file_put_contents($path, $header . "202412;0,123456789012\n202501;0,100\n202502;0");
        $update = $importer->run($path);
        self::assertSame([3, 1, 1, 1], [$update->read, $update->new, $update->changed, $update->unchanged]);
        self::assertSame(['2025-02', '2025-01', '2024-12'], $reader->months());
        self::assertSame(2, $reader->getIndex(['from' => '2024-12', 'to' => '2025-01'])->count());
        self::assertSame('0.123456789012', (string) $reader->punHistory()->prices['2024-12']);
        self::assertTrue($reader->punHistory()->prices['2025-02']->isZero());
        self::assertSame('2025-01-01', $reader->getIndex(['to' => '2025-01'])->readOne()['month_start']);
        self::assertSame('2024-12-01', $reader->getIndex(['to' => '2024-12'])->readOne()['month_start']);
        self::assertSame(1, $this->countRows("energy_market_price WHERE month_start = '2025-01-01' AND import_log_id = $first->id"));
        self::assertSame(1, $this->countRows("energy_market_price WHERE month_start = '2024-12-01' AND import_log_id = $update->id"));
        self::assertSame(3, (new ImportLogReader($this->db))->getIndex(['import_type' => 'pun'])->count());
        self::assertSame(4, $this->countRows('energy_import_price_change'));
        self::assertSame('0.113456789012', $this->changes($first, ['search' => '2024-12'])[0]['amount']);
        $correction = $this->changes($update, ['operation' => 'changed'])[0];
        self::assertSame('0.113456789012', $correction['previous_amount']);
        self::assertSame('0.123456789012', $correction['amount']);
        self::assertSame('0.000000000000', $this->changes($update, ['operation' => 'new'])[0]['amount']);
        self::assertSame(0, (new ImportLogReader($this->db))->getIndex(['import_type' => 'catalog'])->count());
        self::assertSame(0, $this->countRows('energy_catalog'));
    }

    public function testPunCommandRejectsTruncatedAndInvalidFilesWithoutChangingHistory(): void
    {
        $path = $this->directory . '/prices.csv';
        $command = new CommandTester(new ImportPunCommand($this->punImporter()));
        $header = "AnnoMese;PUN (€/kWh)\n";
        file_put_contents($path, $header . "202401;0,1\n202402;0,2");
        self::assertSame(0, $command->execute(['file' => $path]));
        self::assertStringContainsString('[imported]', $command->getDisplay());
        self::assertSame(0, $command->execute(['file' => $path]));
        self::assertStringContainsString('[skipped]', $command->getDisplay());
        foreach (["202401;0,9", "202401;0,9\n202402;err"] as $invalid) {
            file_put_contents($path, $header . $invalid);
            self::assertSame(1, $command->execute(['file' => $path]));
            self::assertStringContainsString('[failed]', $command->getDisplay());
        }
        self::assertSame(1, $command->execute(['file' => $path . '.missing']));
        self::assertSame(3, $this->countRows("energy_import_log WHERE status = 'failed' AND import_type = 'pun' AND finished_at IS NOT NULL"));
        $history = (new MarketPriceReader($this->db))->punHistory();
        self::assertTrue($history->average('2024-01', '2024-02')->isEqualTo('0.15'));
    }

    public function testConcurrentPunImportsAreLoggedAndCanBeRetried(): void
    {
        $this->lockConnection = $this->connection();
        $other = new MarketPriceRepository($this->lockConnection);
        $file = __DIR__ . '/../Support/Data/pun.csv';
        self::assertTrue($other->acquireLock());
        try {
            self::assertSame(ImportLogEntity::FAILED, $this->punImporter()->run($file)->status);
            self::assertSame(0, $this->countRows('energy_market_price'));
        } finally {
            $other->releaseLock();
        }
        self::assertSame(13, $this->punImporter()->run($file)->new);
    }

    public function testTariffsAreIdempotentByEditionAndIncompleteCorrectionsAreRejected(): void
    {
        $reader = new TariffReader($this->db);
        $http = new TariffDownloads();
        $loader = $this->tariffImporter($http);
        $command = new CommandTester(new ImportTariffsCommand($loader));
        $name = 'PO_Parametri_Mercato_Libero_E_20261225.csv';
        $path = $this->directory . '/' . $name;
        $csv = (string) file_get_contents(__DIR__ . '/../Support/Data/' . $name);
        $a = $this->file('20261225', EnergyXml::catalog(EnergyXml::offer('001')));
        $b = $this->file('20261226', EnergyXml::catalog(EnergyXml::offer('001')));
        $this->importer->run([$a, $b]);
        self::assertSame(['2026-12-26', '2026-12-25'], $reader->pending());
        file_put_contents($path, $csv);
        [$first] = iterator_to_array($loader->run($path));
        self::assertSame(36, $first->new);
        self::assertSame(hash_file('sha256', $path), $first->fileSha256);
        self::assertSame(['2026-12-26'], $reader->pending());
        self::assertSame(0, $command->execute(['file' => $path]));
        self::assertStringContainsString('[skipped]', $command->getDisplay());
        file_put_contents($path, str_replace('0.016776', '0.016776000001', $csv));
        [$corrected] = iterator_to_array($loader->run($path));
        self::assertSame([1, 35], [$corrected->changed, $corrected->unchanged]);
        file_put_contents($path, str_replace('msd,', 'unknown,', $csv));
        self::assertSame(1, $command->execute(['file' => $path]));
        self::assertSame(1, $command->execute(['--date' => '2026-02-31']));
        $rates = $reader->forEdition('2026-12-25');
        self::assertSame('0.016776000001', (string) $rates->values['cdispd']);
        self::assertSame('-0.01027', (string) $rates->values['ppe']);
        self::assertSame('sen', $rates->supplements['pd']);
        self::assertSame([], $http->requests);
        self::assertSame([], $reader->forEdition('2026-12-26')->values);
        self::assertSame(36, $this->countRows('energy_tariff'));
        self::assertSame(1, $this->countRows("energy_tariff WHERE import_log_id = $corrected->id"));
        self::assertSame(37, $this->countRows('energy_import_price_change'));
        self::assertSame('0.016776000000', $this->changes($first, ['search' => 'cdispd'])[0]['amount']);
        $change = $this->changes($corrected)[0];
        self::assertSame('0.016776000000', $change['previous_amount']);
        self::assertSame('0.016776000001', $change['amount']);
        self::assertSame(1, $reader->getIndex(['parameter_code' => 'pd', 'source' => 'sen'])->count());
        self::assertSame(0, $reader->getIndex(['edition_date' => '2026-12-26'])->count());
        self::assertSame(5, (new ImportLogReader($this->db))->getIndex(['import_type' => 'tariff'])->count());
        self::assertSame(2, $this->countRows("energy_import_log WHERE status = 'failed' AND import_type = 'tariff' AND finished_at IS NOT NULL"));
        self::assertSame(2, (new CatalogReader($this->db))->getIndex()->count());
    }

    public function testCronBackfillsDomesticRatesEvenWhenBothQuarterlyPricesArePresent(): void
    {
        $http = new TariffDownloads();
        $complete = $http->csv . "pd,0.01,PD\nppe,0,PPE\n";
        $http->csv = str_replace('arim_dnr_f,', 'ignored,', $complete);
        $reader = new TariffReader($this->db);
        $command = new CommandTester(new ImportTariffsCommand($this->tariffImporter($http)));
        $this->importer->run([
            $this->file('20261225', EnergyXml::catalog(EnergyXml::offer('001'))),
            $this->file('20261226', EnergyXml::catalog(EnergyXml::offer('001'))),
        ]);
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('Parametri domestici mancanti (arim_dnr_f)', $command->getDisplay());
        self::assertSame(['2026-12-26', '2026-12-25'], $reader->pending());
        self::assertSame(['arim_dnr_f'], $reader->forEdition('2026-12-25')->missingDomestic());
        $http->csv = $complete;
        self::assertSame(0, $command->execute([]));
        self::assertSame(2, substr_count($command->getDisplay(), 'Nuove 1, rettificate 0, invariate 35'));
        self::assertSame(['2026-12-26'], $reader->pending());
        self::assertTrue($reader->forEdition('2026-12-25')->values['arim_dnr_f']->isZero());
        $http->csv = str_replace('sigma2,', 'ignored,', $complete);
        self::assertSame(1, $command->execute([]));
        self::assertTrue($reader->forEdition('2026-12-26')->values['sigma2']->isEqualTo('23.52'));
    }

    public function testCronBackfillsMissingGridLossesWithoutRequiringNewCatalogs(): void
    {
        $http = new TariffDownloads();
        $complete = $http->csv . "pd,0.01,PD\nppe,0,PPE\n";
        $http->csv = str_replace('lambda,', 'ignored,', $complete);
        $reader = new TariffReader($this->db);
        $command = new CommandTester(new ImportTariffsCommand($this->tariffImporter($http)));
        $this->importer->run([
            $this->file('20261225', EnergyXml::catalog(EnergyXml::offer('001'))),
            $this->file('20261226', EnergyXml::catalog(EnergyXml::offer('001'))),
        ]);
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('Fattore di perdita (lambda) mancante', $command->getDisplay());
        self::assertSame(['2026-12-26', '2026-12-25'], $reader->pending());
        self::assertSame([], $reader->forEdition('2026-12-25')->missingDomestic());
        $http->csv = $complete;
        self::assertSame(0, $command->execute([]));
        self::assertSame(['2026-12-26'], $reader->pending());
        self::assertTrue($reader->forEdition('2026-12-25')->values['lambda']->isEqualTo('0.1'));
        self::assertSame(2, substr_count($command->getDisplay(), 'Nuove 1, rettificate 0, invariate 35'));
    }

    public function testQuarterlySupplementIsFlaggedOnlyAfterTheWholeCapacitySeriesChanges(): void
    {
        $http = new TariffDownloads();
        $loader = $this->tariffImporter($http);
        $reader = new TariffReader($this->db);
        $original = $http->csv;
        $partial = str_replace('cpty_mrkt_1,0.003765', 'cpty_mrkt_1,0.010985', $original);
        $next = str_replace(['0.003765', '0.010167'], ['0.005052', '0.002708'], $partial);
        foreach (['20261225' => $original, '20261229' => $partial, '20261230' => $next, '20261231' => $next, '20270101' => $next] as $date => $csv) {
            $path = $this->directory . '/PO_Parametri_Mercato_Libero_E_' . $date . '.csv';
            file_put_contents($path, $csv);
            [$log] = iterator_to_array($loader->run($path));
            self::assertSame(ImportLogEntity::IMPORTED, $log->status);
        }
        self::assertFalse($reader->forEdition('2026-12-25')->capacitySeriesChanged);
        self::assertFalse($reader->forEdition('2026-12-29')->capacitySeriesChanged);
        self::assertTrue($reader->forEdition('2026-12-30')->capacitySeriesChanged);
        self::assertTrue($reader->forEdition('2026-12-31')->capacitySeriesChanged);
        self::assertFalse($reader->forEdition('2027-01-01')->capacitySeriesChanged);
    }

    public function testDailyTariffsRecoverMissingEditionsAfterLatePublicationAndPreserveCorrections(): void
    {
        $http = new TariffDownloads();
        $http->xlsx = TariffDownloads::workbook(['ott-dic 2026' => ['Ottobre - Dicembre 2026', '0.01773', '-0.01027']]);
        $reader = new TariffReader($this->db);
        $command = new CommandTester(new ImportTariffsCommand($this->tariffImporter($http)));
        $this->importer->run([
            $this->file('20270101', EnergyXml::catalog(EnergyXml::offer('001'))),
            $this->file('20270102', EnergyXml::catalog(EnergyXml::offer('001'))),
        ]);
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('Trimestre ARERA gen-mar 2027 non disponibile', $command->getDisplay());
        self::assertSame(['2027-01-02', '2027-01-01'], $reader->pending());
        self::assertCount(4, $http->requests);
        self::assertSame(68, $this->countRows('energy_tariff'));
        self::assertArrayNotHasKey('pd', $reader->forEdition('2027-01-01')->values);

        $http->xlsx = TariffDownloads::workbook(['gen-mar 2027' => ['Gennaio - Marzo 2027', '0.015', '-0.001']]);
        self::assertSame(0, $command->execute([]));
        self::assertSame(2, substr_count($command->getDisplay(), 'Nuove 2'));
        self::assertSame(['2027-01-02'], $reader->pending());
        self::assertSame(4, $this->countRows("energy_tariff WHERE source = 'arera'"));
        self::assertSame(2, $this->countRows("energy_import_log WHERE message LIKE '%E2027-smt.xlsx%' AND new_count = 2"));
        self::assertSame('-0.001', (string) $reader->forEdition('2027-01-01')->values['ppe']);
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('[skipped]', $command->getDisplay());
        self::assertStringContainsString('invariate 36', $command->getDisplay());

        $http->xlsx = TariffDownloads::workbook(['gen-mar 2027' => ['Gennaio - Marzo 2027', '0.015', '0.002']]);
        self::assertSame(0, $command->execute(['--date' => '2027-01-01']));
        self::assertStringContainsString('rettificate 1', $command->getDisplay());
        self::assertSame('0.002', (string) $reader->forEdition('2027-01-01')->values['ppe']);
        $http->xlsx = 'ARERA temporaneamente non disponibile';
        self::assertSame(0, $command->execute(['--date' => '2027-01-01']));
        self::assertStringContainsString('Avviso', $command->getDisplay());
        self::assertSame('0.002', (string) $reader->forEdition('2027-01-01')->values['ppe']);
        self::assertSame(72, $this->countRows('energy_tariff'));
    }

    public function testTariffSourcesAreTrackedAndUnnecessaryDownloadsAreSkipped(): void
    {
        $http = new TariffDownloads();
        $http->xlsx = TariffDownloads::workbook(['ott-dic 2026' => ['Ottobre - Dicembre 2026', '0.01773', '-0.01027']]);
        $reader = new TariffReader($this->db);
        $command = new CommandTester(new ImportTariffsCommand($this->tariffImporter($http)));
        $input = ['--date' => '2026-12-25'];
        self::assertSame(0, $command->execute($input));
        self::assertStringContainsString('PD da ARERA', $command->getDisplay());
        self::assertSame(2, $this->countRows("energy_tariff WHERE source = 'arera'"));
        $http->html = '';
        self::assertSame(0, $command->execute($input));
        self::assertStringContainsString('Avviso', $command->getDisplay());
        self::assertStringContainsString('[skipped]', $command->getDisplay());

        $http->requests = [];
        $manual = $this->directory . '/tutela.csv';
        file_put_contents($manual, "dal,al,pd,ppe\n2026-10-01,2026-12-31,0.01773,-0.009");
        self::assertSame(0, $command->execute($input + ['--tutela' => $manual]));
        self::assertCount(1, $http->requests);
        self::assertSame(2, $this->countRows("energy_tariff WHERE source = 'csv'"));
        $http->csv = rtrim($http->csv) . "\npd,0,PD\nppe,-0.009,PPE";
        self::assertSame(0, $command->execute($input));
        self::assertCount(2, $http->requests);
        $rates = $reader->forEdition('2026-12-25');
        self::assertSame([], $rates->supplements);
        self::assertTrue($rates->values['pd']->isZero());
        self::assertSame(36, $this->countRows("energy_tariff WHERE source = 'portal'"));
        self::assertSame(1, $this->countRows("energy_import_price_change WHERE parameter_code = 'pd'
            AND previous_source = 'arera' AND source = 'csv' AND amount = previous_amount AND operation = 'changed'"));
    }

    public function testDailyCatalogRefreshesIstatOnlyWhenDueAndRetriesFailuresIndependently(): void
    {
        $http = new IstatDownloads();
        $towns = $this->townImporter($http);
        $reader = new MunicipalityReader($this->db);
        $catalog = new CatalogImporter(
            $this->db,
            new CatalogRepository($this->db),
            new OfferReader($this->db),
            new OfferRepository($this->db),
            new ImportLogRepository($this->db),
            new CatalogXmlReader(),
            new OfferPortal($http),
        );
        $command = new CommandTester(new ImportCommand($catalog, $towns, $this->localityImporter($http)));
        $path = $this->file('20261218', EnergyXml::catalog(EnergyXml::offer('00001')));
        self::assertSame(0, $command->execute(['files' => [$path]]));
        self::assertSame(0, $http->downloads);
        self::assertSame(0, $http->localityDownloads);
        $http->content = IstatDownloads::workbook(count: 20);
        self::assertSame(1, $command->execute([]));
        self::assertSame(1, $this->countRows('energy_catalog'));
        self::assertNull($reader->latestCheck());
        self::assertSame(1, $this->countRows("energy_import_log WHERE import_type = 'istat' AND status = 'failed'"));
        self::assertSame(0, $http->localityDownloads);
        $http->content = IstatDownloads::workbook();
        $http->localities = IstatDownloads::localityZip();
        self::assertSame(0, $command->execute([]));
        self::assertSame(1, $http->localityDownloads);
        self::assertSame(7001, $this->countRows('energy_locality'));
        self::assertSame('001001', $reader->resolve('Località Alta (TO)')?->code);
        self::assertNull($reader->resolve('Località Alta (MI)'));
        self::assertNull($reader->resolve('Località Alta'));
        self::assertSame(7001, $this->countRows('energy_municipality'));
        self::assertSame('Regione', $reader->find('001001')?->regionName);
        self::assertSame(['Agliè (TO) · 001001'], $reader->suggestions('Agli'));
        self::assertSame(['Agliè (TO) · 001001'], $reader->suggestions('001001'));
        self::assertSame([], $reader->suggestions('%_'));
        self::assertSame(0, $command->execute([]));
        self::assertSame(2, $http->downloads);
        $this->db->createCommand("UPDATE energy_import_log SET finished_at = '2020-01-01' WHERE import_type = 'istat'")->execute();
        self::assertSame(0, $command->execute([]));
        self::assertSame(3, $http->downloads);
        self::assertSame(1, $http->localityDownloads);
        self::assertSame(1, $this->countRows("energy_import_log WHERE import_type = 'istat' AND status = 'skipped' AND unchanged_count = 7001"));
        $this->db->createCommand("UPDATE energy_import_log SET finished_at = '2020-01-01' WHERE import_type = 'locality'")->execute();
        $http->localities = 'incompleto';
        self::assertSame(1, $command->execute([]));
        self::assertSame(7001, $this->countRows('energy_locality WHERE active = 1'));
        $http->localities = IstatDownloads::localityZip();
        self::assertSame(0, $command->execute([]));
        self::assertSame(3, $http->localityDownloads);
        self::assertSame(1, $this->countRows("energy_import_log WHERE import_type = 'locality' AND status = 'skipped' AND unchanged_count = 7001"));
    }

    public function testLocalitiesHaveIndependentHistoryAndKeepTheLastGoodFile(): void
    {
        $http = new IstatDownloads();
        $http->content = IstatDownloads::workbook();
        $this->townImporter($http)->run();
        $reader = new MunicipalityReader($this->db);
        $importer = $this->localityImporter($http);
        $path = $this->directory . '/localita.csv';
        file_put_contents($path, IstatDownloads::localityCsv());
        $command = new CommandTester(new ImportLocalitiesCommand($importer));
        self::assertSame(0, $command->execute(['file' => $path]));
        self::assertSame(0, $http->localityDownloads);
        self::assertSame(['Agliè (TO)'], $reader->localityNames()['BORGO ALTO (TO)']);
        self::assertNull($reader->resolve('Comune cessato (TO)'));
        self::assertSame(7001, $this->countRows('energy_import_locality_change'));
        $http->localities = IstatDownloads::localityCsv('Borgo Basso', '20002');
        $http->interruptLocalities = true;
        $log = $importer->run();
        self::assertSame(2, $http->localityDownloads);
        self::assertSame(hash('sha256', $http->localities), $log->fileSha256);
        self::assertSame([7002, 1, 1, 1, 6999], [$log->read, $log->new, $log->changed, $log->removed, $log->unchanged]);
        $changes = $this->changes($log, ['operation' => 'changed']);
        self::assertSame('00100120001', $changes[0]['code']);
        self::assertSame('Borgo Alto', $changes[0]['previous_name']);
        self::assertSame('Borgo Basso', $changes[0]['name']);
        $http->localities .= "1\t201\t1001\t100120001\t20001\t2\tDuplicato\t0\r\n";
        self::assertSame(ImportLogEntity::FAILED, $importer->run()->status);
        self::assertSame('001001', $reader->resolve('Borgo Basso (TO)')?->code);
        self::assertSame(1, $importer->run($path)->returned);
        self::assertSame(7001, $this->countRows('energy_locality WHERE active = 1'));
        $http->content = IstatDownloads::workbook(last: '008002');
        $this->townImporter($http)->run();
        self::assertNull($reader->resolve('Borgo 8001 (TO)'));
        self::assertTrue($reader->localitiesDue());
    }

    public function testIstatLocalCorrectionsAndRetirementsAreAtomic(): void
    {
        $http = new IstatDownloads();
        $importer = $this->townImporter($http);
        $reader = new MunicipalityReader($this->db);
        $path = $this->directory . '/comuni.xlsx';
        file_put_contents($path, IstatDownloads::workbook());
        $command = new CommandTester(new ImportMunicipalitiesCommand($importer));
        self::assertSame(0, $command->execute(['file' => $path]));
        self::assertSame(0, $http->downloads);
        $http->content = IstatDownloads::workbook('Nuovo', '008002');
        $log = $importer->run();
        self::assertSame([1, 1, 1, 6999], [$log->new, $log->changed, $log->removed, $log->unchanged]);
        self::assertNull($reader->find('008001'));
        self::assertSame('Nuovo', $reader->find('001001')?->name);
        $http->content = IstatDownloads::workbook(last: '001001');
        self::assertSame(ImportLogEntity::FAILED, $importer->run()->status);
        self::assertSame('Nuovo', $reader->find('001001')?->name);
        $restored = $importer->run($path);
        self::assertSame(1, $restored->returned);
        self::assertNotNull($reader->find('008001'));
        self::assertSame(7001, $this->countRows('energy_municipality WHERE active = 1'));
        $changes = $this->changes($log);
        self::assertSame(['001001' => 'changed', '008001' => 'removed', '008002' => 'new'], array_column($changes, 'operation', 'code'));
        self::assertSame('Agliè', $changes[0]['previous_name']);
        self::assertSame('Nuovo', $changes[0]['name']);
        self::assertNull($changes[1]['name']);
        self::assertSame('008001', $this->changes($restored, ['operation' => 'returned'])[0]['code']);
        self::assertSame('008002', $reader->getIndex(['active' => '0'])->readOne()['code']);
        self::assertSame(1, $reader->getIndex(['municipality' => '001001', 'region' => 'Regione', 'province' => 'TO'])->count());
        self::assertSame(7007, $this->countRows('energy_import_municipality_change'));
    }

    private function changes(ImportLogEntity $log, array $filters = []): array
    {
        $row = (new ImportLogReader($this->db))->getView((int) $log->id);
        self::assertNotNull($row);
        $reader = new ImportChangeReader($this->db);
        self::assertNull($reader->recoveredCount($row));

        return iterator_to_array($reader->getIndex($row, $filters)->read(), false);
    }

    private function localityImporter(IstatDownloads $http): LocalityImporter
    {
        return new LocalityImporter(
            $this->db,
            new MunicipalityRepository($this->db),
            new MunicipalityReader($this->db),
            new LocalityRepository($this->db),
            new ImportLogRepository($this->db),
            new IstatLocalityReader(),
            $http,
        );
    }

    private function townImporter(IstatDownloads $http): MunicipalityImporter
    {
        return new MunicipalityImporter(
            $this->db,
            new MunicipalityRepository($this->db),
            new MunicipalityReader($this->db),
            new ImportLogRepository($this->db),
            new IstatWorkbook(),
            $http,
        );
    }

    private function tariffImporter(TariffDownloads $http): TariffImporter
    {
        return new TariffImporter(
            $this->db,
            new TariffRepository($this->db),
            new TariffReader($this->db),
            new ImportLogRepository($this->db),
            new TariffCsvReader(),
            new OfferPortal($http),
            $http,
        );
    }

    private function punImporter(): PunImporter
    {
        return new PunImporter(
            $this->db,
            new MarketPriceRepository($this->db),
            new MarketPriceReader($this->db),
            new ImportLogRepository($this->db),
            new PunCsvReader(),
            new OfferPortal(),
        );
    }

    private function connection(): ConnectionInterface
    {
        $definitions = require dirname(__DIR__, 2) . '/config/common/di/db.php';
        return $definitions[ConnectionInterface::class](new SchemaCache(new ArrayCache()));
    }

    private function file(string $date, string $xml): string
    {
        $path = $this->directory . "/PO_Offerte_E_MLIBERO_$date.xml";
        file_put_contents($path, $xml);
        return $path;
    }

    private function countRows(string $from): int
    {
        return (int) $this->db->createCommand("SELECT COUNT(*) FROM $from")->queryScalar();
    }
}
