<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\OfferPortal;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\MarketPrice\PunCsvReader;
use App\Energy\MarketPrice\PunHistory;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use DomainException;
use Yiisoft\Validator\Validator;

final class EnergyPunTest extends Unit
{
    public function testPortalSelectsOnlyTheHistoricalPriceDownload(): void
    {
        $other = '<a href="/portaleOfferte/resources/cms/documents/other.csv">Offerte (csv)</a>';
        $prices = '<a title="Download Prezzi storici" href="/portaleOfferte/resources/cms/documents/9876.csv">'
            . '<img alt="CSV"/>Prezzi storici (csv)</a>';
        $portal = new OfferPortal();
        self::assertSame('9876.csv', $portal->historicalPricesFile($other . $prices . $prices));

        $this->expectException(DomainException::class);
        $portal->historicalPricesFile($prices . str_replace('9876', '1234', $prices));
    }

    public function testRemoteLinkOutsideThePortalIsRejected(): void
    {
        $this->expectException(DomainException::class);
        (new OfferPortal())->historicalPricesFile('<a href="https://example.org/portaleOfferte/resources/cms/documents/a.csv">Prezzi storici (csv)</a>');
    }

    public function testPortalEncodingDecimalCommaAndColumnNames(): void
    {
        $prices = (new PunCsvReader())->read("AnnoMese;PSV (\x80/Smc);PUN (\x80/kWh)\r\n202401;9;0,123456789012\r\n202312;;0\r\n");
        self::assertSame(['2023-12', '2024-01'], array_keys($prices));
        self::assertSame('0.123456789012', (string) $prices['2024-01']);
        self::assertTrue($prices['2023-12']->isZero());
        $utf8 = (new PunCsvReader())->read("\xEF\xBB\xBF\"AnnoMese\";\"PUN (€/kWh)\"\n202406;0.099");
        self::assertSame('0.099', (string) $utf8['2024-06']);
    }

    public static function invalidFiles(): iterable
    {
        $header = "AnnoMese;PUN (€/kWh)\n";
        yield 'senza righe' => [$header];
        yield 'unità errata' => ["AnnoMese;PUN (€/MWh)\n202401;100"];
        yield 'colonna ambigua' => ["AnnoMese;PUN (€/kWh);PUN (€/kWh)\n202401;0,1;0,2"];
        yield 'mese non valido' => [$header . '202413;0,1'];
        yield 'mese futuro' => [$header . '999912;0,1'];
        yield 'mese ripetuto' => [$header . "202401;0,1\n202401;0,1"];
        yield 'mese mancante' => [$header . "202401;0,1\n202403;0,2"];
        yield 'riga troncata' => [$header . '202401'];
        yield 'valore assente' => [$header . '202401;'];
        yield 'precisione eccessiva' => [$header . '202401;0,1234567890123'];
        yield 'formato non valido' => [$header . '202401;1e-1'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFileIsRejected(string $csv): void
    {
        $this->expectException(DomainException::class);
        (new PunCsvReader())->read($csv);
    }

    public function testHistoricalPunRequiresACompatibleReferenceAndCoefficient(): void
    {
        $spread = EnergyXml::component('Spread sul PUN', ['01' => '0.01']);
        foreach ([
            ['01', '', true],
            ['12', '<ALTRO>PUN INDEX GME</ALTRO><COEFFICIENTE>1.0</COEFFICIENTE>', true],
            ['12', EnergyXml::PUN_DESCRIPTION, true],
            ['12', "<ALTRO>Il PUN è il prezzo di riferimento per l'acquisto dell'energia in Italia.</ALTRO>", true],
            ['12', "<ALTRO>Il PUN  Index\nGME è il prezzo di riferimento per l’acquisto dell’energia in Italia</ALTRO>", true],
            ['12', '<ALTRO>PUN Index GME + 0,015 €/kWh</ALTRO>', true],
            ['12', str_replace('</ALTRO>', ' Si applica un tetto.</ALTRO>', EnergyXml::PUN_DESCRIPTION), true],
            ['12', EnergyXml::PUN_DESCRIPTION . '<COEFFICIENTE>1.1</COEFFICIENTE>', false],
            ['08', EnergyXml::PUN_DESCRIPTION, true],
            ['12', '<ALTRO>Altro indice</ALTRO>', true],
            ['01', '<COEFFICIENTE>1.1</COEFFICIENTE>', false],
            ['08', '<ALTRO>PUN</ALTRO>', true],
            ['08', '', true],
            ['99', '<ALTRO>PUN</ALTRO>', false],
            ['05', '<ALTRO>PUN Index GME</ALTRO>', false],
        ] as [$code, $extra, $allowed]) {
            $xml = EnergyXml::indexed('01', $spread, $code, $extra);
            $simulation = ImpactSimulation::fromVersions($xml, $xml);
            self::assertSame($allowed, $simulation->index->allowsPunHistory(), $code . ' ' . $extra);
        }
    }

    public function testConsumptionChargeFollowsCodesEvenWhenItsDescriptionChanges(): void
    {
        $profile = (new SimulationInput(new Validator()))->toProfile();
        $index = BigDecimal::of('0.1');
        foreach ([
            ['Contributo al consumo', '0.022', 1220],
            ['Importo aggiuntivo', '0.022', 1220],
            ['Contributo al consumo azzerato', '0', 1000],
            ['Sarà fatturato al cliente un contributo al consumo a maggiorazione del PUN Index GME.', '0.021', 1210],
            ['Non sarà fatturato al cliente alcun contributo al consumo a maggiorazione del PUN Index GME.', '0', 1000],
        ] as [$description, $rate, $expected]) {
            $part = EnergyXml::component('Contributo al consumo', ['01' => $rate]);
            $part = str_replace('</NOME>', "</NOME><DESCRIZIONE>$description</DESCRIZIONE>", $part);
            $offer = OfferSimulation::fromVersion(EnergyXml::indexed('01', $part, extra: EnergyXml::PUN_DESCRIPTION));
            self::assertTrue($offer->canCalculate());
            $result = $offer->calculate($profile, $index);
            self::assertSame([null, 'Contributo al consumo'], array_column($result->lines, 'component'));
            self::assertTrue($result->total->isEqualTo($expected));
        }

        $part = EnergyXml::component('Contributo al consumo', ['01' => '0.02']);
        $part = str_replace('</NOME>', '</NOME><DESCRIZIONE>Contributo al consumo</DESCRIZIONE>', $part);
        foreach ([
            str_replace('<MACROAREA>04', '<MACROAREA>99', $part),
            str_replace('<TIPOLOGIA>01', '<TIPOLOGIA>99', $part),
            $part . $part,
            EnergyXml::component('Opzione Verde', ['01' => '0.003'], area: '06', type: '02'),
        ] as $invalid) {
            $offer = OfferSimulation::fromVersion(EnergyXml::indexed('01', $invalid, extra: EnergyXml::PUN_DESCRIPTION));
            self::assertFalse($offer->canCalculate());
        }
    }

    public function testPeriodsRequireAllMonthsAndDoNotTrustPostedPrices(): void
    {
        $history = new PunHistory((new PunCsvReader())->read(file_get_contents(__DIR__ . '/../Support/Data/pun.csv')));
        $input = new SimulationInput(new Validator());
        $input->useHistory($history);
        self::assertSame('year', $input->indexMode);
        self::assertSame('2023-12', $input->indexFrom);
        self::assertSame('2024-11', $input->indexTo);
        self::assertTrue($input->toIndexPrice()->isEqualTo('0.10'));

        $values = ['f1' => '1', 'f2' => '0', 'f3' => '2', 'indexPrice' => '0.5'];
        $input->fill($values + ['indexMode' => 'latest', 'indexTo' => '2023-11']);
        self::assertTrue($input->validate()->isValid());
        self::assertTrue($input->toIndexPrice()->isEqualTo('0.21'));
        $input->fill($values + ['indexMode' => 'period', 'indexFrom' => '2024-10', 'indexTo' => '2024-11']);
        self::assertTrue($input->validate()->isValid());
        self::assertTrue($input->toIndexPrice()->isEqualTo('0.15'));
        $input->fill($values + ['indexMode' => 'difference']);
        self::assertNull($input->toIndexPrice());
        $input->fill($values + ['indexMode' => 'manual']);
        self::assertTrue($input->toIndexPrice()->isEqualTo('0.5'));

        foreach ([
            ['indexMode' => 'period', 'indexFrom' => '2024-11', 'indexTo' => '2024-10'],
            ['indexMode' => 'period', 'indexFrom' => '2024-01', 'indexTo' => '2024-12'],
            ['indexMode' => 'period', 'indexFrom' => ['2024-01'], 'indexTo' => '2024-11'],
            ['indexMode' => 'unknown'],
            ['indexMode' => ['year']],
            ['indexMode' => 'manual', 'indexPrice' => ''],
        ] as $invalid) {
            self::assertFalse($input->fill($invalid + $values)->validate()->isValid());
        }
    }

    public function testGapsCannotProduceAPartialAverageOrAnAnnualDefault(): void
    {
        $prices = (new PunCsvReader())->read(file_get_contents(__DIR__ . '/../Support/Data/pun.csv'));
        unset($prices['2024-06']);
        $history = new PunHistory($prices);
        self::assertNull($history->average('2024-01', '2024-11'));
        $input = new SimulationInput(new Validator());
        $input->useHistory($history);
        self::assertSame('latest', $input->indexMode);
        self::assertFalse($input->fill(['f1' => '1', 'f2' => '0', 'f3' => '2', 'indexMode' => 'year'])->validate()->isValid());
        self::assertNull((new PunHistory(['2024-12' => BigDecimal::one()]))->lastYearStart());
    }

    public function testRepeatingMonthlyMeanIsMultipliedBeforeRounding(): void
    {
        $history = new PunHistory((new PunCsvReader())->read("AnnoMese;PUN (€/kWh)\n202401;0.1\n202402;0.1\n202403;0.105"));
        $price = $history->average('2024-01', '2024-03');
        $xml = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0']));
        $simulation = ImpactSimulation::fromVersions($xml, $xml);
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '1', 'f2' => '1', 'f3' => '1']);
        $result = $simulation->calculate($input->toProfile(), $price);
        self::assertTrue($result->total->before->isEqualTo('0.305'));
        self::assertTrue($result->total->difference()->isZero());
    }
}
