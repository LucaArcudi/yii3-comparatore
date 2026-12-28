<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogReader;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\Commands\ImportCommand;
use App\Energy\Catalog\OfferPortal;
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
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Attribute\Group;
use Codeception\Test\Unit;
use Symfony\Component\Console\Tester\CommandTester;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Db\Cache\SchemaCache;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Transaction\TransactionInterface;

#[Group('database')]
final class EnergyImportSqlTest extends Unit
{
    private ConnectionInterface $db;
    private TransactionInterface $transaction;
    private CatalogImporter $importer;
    private string $directory;

    protected function _before(): void
    {
        $this->directory = sys_get_temp_dir() . '/energy-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->db = $this->connection();
        $this->transaction = $this->db->beginTransaction();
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
        if (isset($this->transaction)) {
            $this->transaction->rollBack();
        }
        foreach ([...glob($this->directory . '/*.xml'), ...glob($this->directory . '/*.csv')] as $path) {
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
        $reader = new InspectionReader($this->db, new OfferReader($this->db), new InspectionComparator());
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
        self::assertSame(ImportLogEntity::IMPORTED, $logs->getView((int) $catalog['log_id'])['status']);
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
        $command = new CommandTester(new ImportCommand($this->importer));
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
        $other = new CatalogRepository($this->connection());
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
        self::assertSame($first->id, (int) $reader->getIndex(['to' => '2025-01'])->readOne()['import_log_id']);
        self::assertSame($update->id, (int) $reader->getIndex(['to' => '2024-12'])->readOne()['import_log_id']);
        self::assertSame(3, (new ImportLogReader($this->db))->getIndex(['import_type' => 'pun'])->count());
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
        $other = new MarketPriceRepository($this->connection());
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
