<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\Commands\ImportCommand;
use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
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
        foreach (glob($this->directory . '/*.xml') as $path) {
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
