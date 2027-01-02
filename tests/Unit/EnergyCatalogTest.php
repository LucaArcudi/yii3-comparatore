<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogInput;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\OfferPortal;
use App\Energy\Offer\OfferInput;
use App\Tests\Support\Data\CatalogDownloads;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use DomainException;

final class EnergyCatalogTest extends Unit
{
    public function testArchiveOnlyIncludesElectricityAndOrdersDistinctDates(): void
    {
        $editions = (new OfferPortal())->editions(<<<'HTML'
            <a href="/offerteML/2026_12/PO_Offerte_E_MLIBERO_20261225.xml">Elettrico</a>
            <a href="/offerteML/2026_12/PO_Offerte_G_MLIBERO_20261225.xml">Gas</a>
            <a href="/offerteML/2026_12/PO_Offerte_D_MLIBERO_20261219.xml">Dual</a>
            <a href="/offerteML/2026_12/PO_Offerte_E_MLIBERO_20261218.xml">Elettrico</a>
            <a href="/offerteML/2026_12/PO_Offerte_E_MLIBERO_20261225.xml">Elettrico</a>
            HTML);

        self::assertSame(['2026-12-18', '2026-12-25'], array_keys($editions));
        $this->expectException(DomainException::class);
        CatalogInput::fromFile('PO_Offerte_E_MLIBERO_20260229.xml');
    }

    public function testMonthlyDirectoriesUseUnpaddedMonthsButFilesKeepEightDigits(): void
    {
        foreach (['2027-01-02' => '2027_1', '2027-09-10' => '2027_9', '2027-10-11' => '2027_10'] as $date => $directory) {
            $digits = str_replace('-', '', $date);
            $http = new CatalogDownloads([$digits => 'XML']);
            $portal = new OfferPortal($http);
            $file = "PO_Offerte_E_MLIBERO_$digits.xml";
            $path = $portal->download(CatalogInput::fromFile($file));
            try {
                self::assertSame('XML', file_get_contents($path));
                $portal->tariffs($date);
                self::assertStringEndsWith("/offerteML/$directory/$file", $http->urls[0]);
                self::assertStringEndsWith("/parametriML/$directory/PO_Parametri_Mercato_Libero_E_$digits.csv", $http->urls[1]);
            } finally {
                unlink($path);
            }
        }
    }

    public function testOnlyClosedHistoricalVersionsAllowMissingComponents(): void
    {
        $input = $this->read(EnergyXml::catalog(EnergyXml::tariff('01', '', 'old')));
        self::assertSame([], $input->toVersion(1, 3, 2)->prices);
        $this->expectException(DomainException::class);
        $input->toVersion(1, 3);
    }

    public function testScalarValuesPreserveZerosAndDecimalPrecision(): void
    {
        $discount = '<Sconto><NOME>Promo</NOME><PrezziSconto><TIPOLOGIA>01</TIPOLOGIA>'
            . '<UNITA_MISURA>03</UNITA_MISURA><PREZZO>0.010</PREZZO></PrezziSconto></Sconto>';
        $offer = $this->read(EnergyXml::catalog(EnergyXml::offer('00001', '0.123456789012', $discount)));
        $version = $offer->toVersion(1, 2);

        self::assertSame('00001', $offer->code);
        self::assertSame('00123456789', $version->sellerVat);
        self::assertSame('Luce & Sole', $version->name);
        self::assertSame('2026-10-13 17:57:02', $version->validFrom);
        self::assertSame('2027-01-10 23:59:59', $version->validTo);
        self::assertCount(2, $version->prices);
        self::assertSame('0.123456789012', $version->prices[0]->amount);
        self::assertSame('01', $version->prices[0]->band);
        self::assertSame('0', $version->prices[0]->consumptionFrom);
        self::assertSame('50000', $version->prices[0]->consumptionTo);
        self::assertSame('discount', $version->prices[1]->kind);
        self::assertSame('0.010', $version->prices[1]->amount);
    }

    public function testOrderWhitespaceAndPrefixesAreIgnoredButRepetitionsAndParentsMatter(): void
    {
        $a = '<MetodoPagamento><MODALITA_PAGAMENTO>01</MODALITA_PAGAMENTO></MetodoPagamento>';
        $b = str_replace('01', '02', $a);
        $base = EnergyXml::catalog(EnergyXml::offer('X', extra: $a . $b));
        $hash = $this->read($base)->contentHash;
        $reordered = str_replace([$a . $b, '>X<'], [$b . $a, '> X <'], $base);
        $prefixed = str_replace('xmlns=', 'xmlns:p=', preg_replace('~<(/?)(\w+)~', '<$1p:$2', $reordered));
        self::assertSame($hash, $this->read($prefixed)->contentHash);
        self::assertNotSame($hash, $this->read(str_replace($a, $a . $a, $base))->contentHash);
        self::assertNotSame($hash, $this->read(str_replace($a, "<Altro>$a</Altro>", $base))->contentHash);
        self::assertNotSame($hash, $this->read(str_replace('0.175120', '0.17512', $base))->contentHash);
    }

    public static function invalidCatalogs(): iterable
    {
        $offer = EnergyXml::offer('0001');
        $xml = EnergyXml::catalog($offer);
        yield 'radice' => [str_replace('ListaOfferteMercatoLibero', 'AltraLista', $xml)];
        yield 'namespace' => [str_replace('OffertaRetail/01', 'OffertaRetail/02', $xml)];
        yield 'vuoto' => [EnergyXml::catalog()];
        yield 'tronco' => [substr($xml, 0, -30)];
        yield 'DTD' => ['<!DOCTYPE ListaOfferteMercatoLibero [<!ENTITY x "x">]>' . $xml];
        yield 'duplicato' => [EnergyXml::catalog($offer, $offer)];
        yield 'senza codice' => [str_replace('<COD_OFFERTA>0001</COD_OFFERTA>', '', $xml)];
        yield 'codice vuoto' => [EnergyXml::catalog(EnergyXml::offer(' '))];
        yield 'prezzo non valido' => [EnergyXml::catalog(EnergyXml::offer('0001', '0.1234567890123'))];
        yield 'validità' => [str_replace('10/01/2027', '31/02/2027', $xml)];
        yield 'altro mercato' => [str_replace('TIPO_MERCATO>01', 'TIPO_MERCATO>02', $xml)];
    }

    #[DataProvider('invalidCatalogs')]
    public function testInvalidCatalogIsRejected(string $xml): void
    {
        $this->expectException(DomainException::class);
        $this->read($xml)->toVersion(1, 2);
    }

    private function read(string $xml): OfferInput
    {
        $path = tempnam(sys_get_temp_dir(), 'energy-xml-');
        try {
            file_put_contents($path, $xml);
            $offers = iterator_to_array((new CatalogXmlReader())->offers($path));
            return $offers[0];
        } finally {
            unlink($path);
        }
    }
}
