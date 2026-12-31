<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\OfferQuote;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Tariff\AreraTariffs;
use App\Energy\Tariff\AreraWorkbook;
use App\Energy\Tariff\TariffCsvReader;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use App\Tests\Support\Data\TariffDownloads;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use DomainException;
use Yiisoft\Validator\Validator;

final class EnergyTariffTest extends Unit
{
    private const FILE = 'PO_Parametri_Mercato_Libero_E_20261225.csv';

    public function testOfficialParameterUnitsAndExactQuarterlyCapacityAverage(): void
    {
        $rates = $this->rates();
        self::assertTrue($rates->capacity()->isEqualTo('0.005899'));
        self::assertTrue($rates->dispatch()->isEqualTo('0.010877'));
        self::assertSame(['pd' => 'sen', 'ppe' => 'sen'], $rates->supplements);
        self::assertTrue($rates->values['iva_c']->isEqualTo('0.10'));
        self::assertTrue($rates->values['arim_dnr_f']->isZero());
        self::assertSame([], $rates->missingDomestic());
        self::assertArrayNotHasKey('iva_a', $rates->values);
        $csv = str_replace('0.010167', '0.010168', $this->csv());
        $rates = (new TariffCsvReader())->read(self::FILE, $csv);
        self::assertTrue($rates->capacity()->multipliedBy(3)->isEqualTo('0.017698'));
        self::assertTrue($rates->dispatch()->plus($rates->capacity())->isEqualTo('0.016776'));
    }

    public function testOnlyPunCodesUseTheEditionLossFactorBeforeRounding(): void
    {
        $spread = EnergyXml::component('Prezzo', ['01' => '0.01']);
        $pun = BigDecimal::of('0.1')->toBigRational()->dividedBy(3);
        $rates = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.08')]);
        foreach (['01', '08', '12', '05', '99'] as $code) {
            $xml = EnergyXml::indexed('01', $spread, $code, '<ALTRO>PUN</ALTRO>');
            $terms = OfferSimulation::fromVersion($xml, $rates);
            $expected = in_array($code, ['05', '99'], true) ? 130 : 138;
            $estimate = $terms->calculate($this->profile(3000), $pun);
            self::assertTrue($estimate->total->isEqualTo($expected), $code);
            self::assertSame($pun, $estimate->indexPrice);
            $impact = ImpactSimulation::fromVersions($xml, $xml, $rates)->calculate($this->profile(3000), $pun);
            self::assertTrue($impact->total->after->isEqualTo($expected), $code);
        }
    }

    public function testMissingLossRateIsDifferentFromAPublishedZero(): void
    {
        $xml = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.01']));
        $pun = BigDecimal::of('0.1');
        $profile = $this->profile(3000);
        $missing = OfferSimulation::fromVersion($xml, new TariffRates('2026-12-25', []));
        self::assertSame(['losses', ''], $missing->exclusions['losses']);
        self::assertNull(OfferQuote::calculate($missing, $profile, $pun, [])->estimate);
        $zero = new TariffRates('2026-12-25', ['lambda' => BigDecimal::zero()]);
        $terms = OfferSimulation::fromVersion($xml, $zero);
        self::assertSame([], $terms->exclusions);
        self::assertTrue(OfferQuote::calculate($terms, $profile, $pun, [])->estimate->total->isEqualTo(330));
    }

    public function testDomesticDispatchAndCommercialFeesAreNotChargedTwice(): void
    {
        $xml = $this->offer($this->dispatch('14') . $this->dispatch('01') . $this->dispatch('09')
            . $this->dispatch('13') . $this->regulated('01', '02'));
        $xml = str_replace('TIPO_CLIENTE>02', 'TIPO_CLIENTE>01', $xml);
        $offer = OfferSimulation::fromVersion($xml, $this->rates());
        self::assertSame([], $offer->exclusions);
        self::assertSame(['D14', 'D13', 'R01', 'R02'], array_keys($offer->charges->rates));
        $result = $offer->calculate($this->profile());
        self::assertTrue($result->energy->isEqualTo('319.518'));
        self::assertTrue($result->annualCharges->isEqualTo('42.287'));
        self::assertTrue($result->total->isEqualTo('361.805'));
        self::assertTrue($offer->calculate($this->profile(0))->total->isEqualTo('42.287'));
        self::assertNull($result->discounts);
    }

    public function testSingleCustomerTypeSelectsItsOwnFixedAmounts(): void
    {
        $xml = $this->offer($this->dispatch('13') . $this->regulated('01'));
        $rates = new TariffRates('2026-12-25', [
            'pcv_c' => BigDecimal::of(10), 'pcv_a' => BigDecimal::of(50),
            'dispbt_d' => BigDecimal::of(2), 'dispbt_nd' => BigDecimal::of(5),
        ]);
        self::assertTrue(OfferSimulation::fromVersion($xml, $rates)->calculate($this->profile(0))->total->isEqualTo(55));
        $home = str_replace('TIPO_CLIENTE>02', 'TIPO_CLIENTE>01', $xml);
        self::assertTrue(OfferSimulation::fromVersion($home, $rates)->calculate($this->profile(0))->total->isEqualTo(12));
    }

    public function testCombinedAndSeparateCapacityComponents(): void
    {
        $rates = $this->rates();
        $pd = OfferSimulation::fromVersion($this->offer($this->dispatch('02') . $this->dispatch('10')), $rates);
        self::assertTrue($pd->calculate($this->profile())->total->isEqualTo('353.19'));
        $legacy = '';
        foreach (['03', '04', '05', '06', '07', '08'] as $code) {
            $legacy .= $this->dispatch($code);
        }
        foreach ([$legacy, $this->dispatch('01')] as $terms) {
            $offer = OfferSimulation::fromVersion($this->offer($terms . $this->dispatch('10')), $rates);
            self::assertSame([], $offer->exclusions);
            self::assertTrue($offer->calculate($this->profile())->total->isEqualTo('351.21'));
        }
    }

    public function testTwoRealBusinessOffersChangeOrderAtEqualIndexWithoutDiscounts(): void
    {
        $common = $this->dispatch('11') . $this->dispatch('01') . $this->dispatch('13');
        $amounts = [];
        foreach ([['0.018700', '238.80', '0.024200', '0.017783'], ['0.016500', '240', '0.027500', '0.013511']] as [$spread, $fixed, $balancing, $capacity]) {
            $xml = EnergyXml::indexed('01', EnergyXml::component('SPREAD', ['01' => $spread])
                . EnergyXml::component('Commercializzazione', ['' => $fixed], '01')
                . EnergyXml::component('Gestione', ['' => '36'], '01')
                . EnergyXml::component('Oneri', ['01' => $balancing]) . $common . $this->dispatch('99', $capacity));
            $offer = OfferSimulation::fromVersion($xml, $this->rates());
            $amounts[] = $offer->calculate($this->profile(3000, ['custom' => 'extra']), BigDecimal::of('0.1'))->total;
        }
        self::assertTrue($amounts[0]->isEqualTo('822.303'));
        self::assertTrue($amounts[1]->isEqualTo('813.987'));
        self::assertTrue($amounts[0]->minus($amounts[1])->isEqualTo('8.316'));
    }

    public function testSupplierAmountCanReplaceOtherDispatchChargesAndSurvivesMissingParameters(): void
    {
        $terms = $this->dispatch('99', '0.015') . $this->dispatch('01') . $this->dispatch('13') . $this->regulated('01');
        $xml = $this->offer($terms);
        $profile = $this->profile(3000, ['custom' => 'total']);
        $offer = OfferSimulation::fromVersion($xml, $this->rates());
        self::assertTrue($offer->calculate($profile)->total->isEqualTo('387.287'));
        $partial = OfferSimulation::fromVersion($xml);
        self::assertTrue($partial->calculate($profile)->total->isEqualTo(345));
        self::assertSame(['D01', 'D13', 'R01'], array_keys($partial->exclusions));
        $zero = OfferSimulation::fromVersion($this->offer($this->dispatch('99', '0')));
        self::assertTrue($zero->charges->rates['D99']->isZero());
        self::assertSame([], $zero->exclusions);
    }

    public function testAlternativeServicesRequireAnExplicitValidChoice(): void
    {
        $xml = $this->offer($this->dispatch('09') . $this->dispatch('10') . $this->dispatch('11') . $this->dispatch('12'));
        $offer = OfferSimulation::fromVersion($xml, $this->rates());
        $form = new SimulationInput(new Validator(), options: $offer->options());
        $values = ['f1' => '1000', 'f2' => '0', 'f3' => '0'];
        foreach ([[], 'invalid', ['capacity' => ['D09']], ['capacity' => 'D10', 'reintegration' => 'D11', 'custom' => 'total']] as $invalid) {
            self::assertFalse($form->fill($values + ['tariffs' => $invalid])->validate()->isValid());
        }
        foreach ([['D09', 'D12', '105.899'], ['D10', 'D11', '106.765']] as [$capacity, $reintegration, $total]) {
            self::assertTrue($form->fill($values + ['tariffs' => ['capacity' => $capacity, 'reintegration' => $reintegration]])->validate()->isValid());
            self::assertTrue($offer->calculate($form->toProfile())->total->isEqualTo($total));
        }
    }

    public function testComparisonIncludesChangedAddedAndRemovedTariffsByCode(): void
    {
        $a = $this->offer($this->dispatch('99', '0.003') . $this->regulated('01'));
        $b = $this->offer($this->dispatch('99', '0.004') . $this->regulated('02'));
        $rates = $this->rates();
        $impact = ImpactSimulation::fromVersions($a, $b, $rates)->calculate($this->profile());
        self::assertTrue($impact->total->before->isEqualTo('350.18'));
        self::assertTrue($impact->total->after->isEqualTo('281.19'));
        self::assertTrue($impact->total->difference()->isEqualTo('-68.99'));
        $identical = ImpactSimulation::fromVersions($a, $a, $rates)->calculate($this->profile());
        self::assertTrue($identical->total->difference()->isZero());
        self::assertTrue($identical->total->before->isEqualTo(OfferSimulation::fromVersion($a, $rates)->calculate($this->profile())->total));
    }

    public function testUnknownAndInvalidChargesNeverCreateAnArtificialDifference(): void
    {
        $good = $this->offer($this->dispatch('99', '0.123'));
        foreach (['', '-0.01', '0.0000001', '123', '1,5', 'abc'] as $amount) {
            $bad = $this->offer($this->dispatch('99', $amount));
            $comparison = ImpactSimulation::fromVersions($good, $bad);
            self::assertSame(['tariff_invalid', 'D99'], $comparison->exclusions[0]);
            self::assertTrue($comparison->calculate($this->profile())->total->difference()->isZero());
        }
        $xml = $this->offer($this->dispatch('01') . $this->dispatch('01') . $this->dispatch('80') . $this->regulated('01', '01'));
        $offer = OfferSimulation::fromVersion($xml, $this->rates());
        self::assertCount(3, $offer->exclusions);
        self::assertSame([], $offer->charges->rates);
    }

    public function testMissingOrExpiredDataIsNeverReusedAcrossQuarters(): void
    {
        $reader = new TariffCsvReader();
        $rates = $reader->read('PO_Parametri_Mercato_Libero_E_20270101.csv', $this->csv());
        self::assertSame([], $rates->supplements);
        $xml = $this->offer($this->regulated('02') . $this->dispatch('02'));
        self::assertCount(2, OfferSimulation::fromVersion($xml, $rates)->exclusions);
        $rates = $reader->read('PO_Parametri_Mercato_Libero_E_20270101.csv', $this->csv(), "dal,al,pd,ppe\n2027-01-01,2027-03-31,0.01,-0.002");
        self::assertTrue(OfferSimulation::fromVersion($xml, $rates)->calculate($this->profile())->total->isEqualTo(324));
        $rates = $reader->read(self::FILE, $this->csv() . "\nppe,-0.01,rettifica");
        self::assertSame(['pd' => 'sen'], $rates->supplements);
        self::assertTrue($rates->values['ppe']->isEqualTo('-0.01'));
    }

    public function testAreraDiscoversTheWorkbookAndSelectsTheQuarterForEachEdition(): void
    {
        $http = new TariffDownloads();
        $http->html .= '<a href="https://www.arera.it' . TariffDownloads::FILE . '?version=1">Tariffe</a>';
        $http->xlsx = TariffDownloads::workbook([
            'gen-mar 2027' => ['Gennaio - Marzo 2027', '0.012340', '0.005'],
            'ott-dic 2026' => ['Ottobre - Dicembre 2026', '1.7730000000000003E-2', '-1.027E-2'],
        ]);
        $rates = new AreraTariffs($http);
        foreach (['2026-10-01', '2026-12-31'] as $date) {
            $prices = $rates->forEdition($date);
            self::assertSame('0.01773', (string) $prices['pd']);
            self::assertSame('-0.01027', (string) $prices['ppe']);
        }
        self::assertSame('0.005', (string) $rates->forEdition('2027-01-01')['ppe']);
        self::assertSame('0.01234', (string) $rates->forEdition('2027-03-31')['pd']);
        self::assertSame([TariffDownloads::PAGE, 'https://www.arera.it' . TariffDownloads::FILE], $http->requests);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Trimestre ARERA apr-giu 2027 non disponibile');
        $rates->forEdition('2027-04-01');
    }

    public function testInvalidCalendarDateCannotSelectAQuarter(): void
    {
        $file = TariffDownloads::workbook(['gen-mar 2027' => ['Gennaio - Marzo 2027', '0.01', '0']]);
        $book = AreraWorkbook::read($file);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Data di riferimento ARERA non valida');
        $book->pricesFor('2027-02-29');
    }

    public function testAreraRejectsAmbiguousExternalOrAbsentLinksAndDoesNotRetryInsideOneRun(): void
    {
        $http = new TariffDownloads();
        $pages = [
            '',
            '<a href="https://example.org' . TariffDownloads::FILE . '">Altra fonte</a>',
            $http->html . str_replace('2027', '2026', $http->html),
        ];
        foreach ($pages as $html) {
            $http->html = $html;
            $http->requests = [];
            $rates = new AreraTariffs($http);
            foreach (['2027-01-01', '2027-01-02'] as $date) {
                try {
                    $rates->forEdition($date);
                    self::fail('Sorgente ARERA non valida accettata');
                } catch (DomainException $error) {
                    self::assertStringContainsString('Link', $error->getMessage());
                }
            }
            self::assertSame([TariffDownloads::PAGE], $http->requests);
        }
    }

    public function testAreraRejectsInvalidDocumentsAndConflictingQuarterValues(): void
    {
        $documents = ['<html>Errore</html>', "PK\x03\x04"];
        $invalidSheets = [
            ['Gennaio - Marzo 2026', '0.011', '0.02'],
            ['Gennaio - Marzo 2027', '0.011', '0.02', '-0.02'],
            ['Gennaio - Marzo 2027', '0.011', ''],
            ['Gennaio - Marzo 2027', 'err', '0.02'],
            ['Gennaio - Marzo 2027', '1E500', '0.02'],
        ];
        foreach ($invalidSheets as $sheet) {
            $documents[] = TariffDownloads::workbook(['gen-mar 2027' => $sheet]);
        }
        foreach ($documents as $document) {
            try {
                AreraWorkbook::read($document)->pricesFor('2027-01-01');
                self::fail('Prezzi incoerenti accettati');
            } catch (DomainException $error) {
                self::assertStringContainsString('ARERA', $error->getMessage());
            }
        }
    }

    public function testPortalPriceIncludingZeroHasPriorityAndBothSimulationsIdentifyArera(): void
    {
        $prices = ['pd' => BigDecimal::of('0.012'), 'ppe' => BigDecimal::of('-0.002')];
        $rates = (new TariffCsvReader())->read(self::FILE, $this->csv() . "\npd,0,Portale")->withArera($prices);
        self::assertSame(['ppe' => 'arera'], $rates->supplements);
        self::assertTrue($rates->values['pd']->isZero());
        $xml = $this->offer($this->regulated('02') . $this->dispatch('02'));
        $offer = OfferSimulation::fromVersion($xml, $rates);
        self::assertTrue($offer->calculate($this->profile())->total->isEqualTo('294'));
        self::assertSame(['PPE (ARERA)'], $offer->options()->tariffSupplements);
        $comparison = ImpactSimulation::fromVersions($xml, $xml, $rates);
        self::assertSame(['PPE (ARERA)'], $comparison->options()->tariffSupplements);
        self::assertTrue($comparison->calculate($this->profile())->total->difference()->isZero());
    }

    public function testAPriceThatIncludesCapacityDoesNotChargeAnotherCapacityService(): void
    {
        $xml = $this->offer($this->dispatch('02') . $this->dispatch('09'));
        $offer = OfferSimulation::fromVersion($xml, $this->rates());
        self::assertSame(['tariff_conflict', 'D09'], $offer->exclusions['D09']);
        self::assertTrue($offer->calculate($this->profile())->total->isEqualTo('353.19'));
        $before = $this->offer($this->dispatch('14'));
        $after = $this->offer($this->dispatch('15'));
        $march = new TariffRates('2027-03-01', ['cdisp' => BigDecimal::of('0.02'), 'rstg' => BigDecimal::of('0.001')]);
        $comparison = ImpactSimulation::fromVersions($before, $after, $march);
        self::assertNotEmpty($comparison->exclusions);
        self::assertTrue($comparison->calculate($this->profile())->total->difference()->isZero());
    }

    public function testDispatchCodeChangeInMarchAndVulnerableProfile(): void
    {
        $march = new TariffRates('2027-03-01', ['cdisp' => BigDecimal::of('0.02'), 'rstg' => BigDecimal::of('0.001')]);
        $old = OfferSimulation::fromVersion($this->offer($this->dispatch('14')), $march);
        self::assertSame(['tariff_date', 'D14'], $old->exclusions['D14']);
        $xml = str_replace('TIPO_CLIENTE>02', 'TIPO_CLIENTE>01', $this->offer($this->dispatch('15')));
        self::assertSame(['tariff_date', 'D15'], OfferSimulation::fromVersion($xml, $this->rates())->exclusions['D15']);
        self::assertTrue(OfferSimulation::fromVersion($xml, $march)->calculate($this->profile(1000, ['customer' => 'vulnerable']))->total->isEqualTo(119));
    }

    public function testIncompleteMalformedOrDuplicateParametersFail(): void
    {
        $csv = $this->csv();
        foreach ([
            '', str_replace('cpty_mrkt_2', 'x', $csv), str_replace('0.003765', 'x', $csv), $csv . "\nmsd,0.1,duplicate",
            $csv . "\nlambda,0,duplicate", str_replace('lambda,0.100000', 'lambda,-0.01', $csv),
            str_replace('lambda,0.100000', 'lambda,10', $csv),
            $csv . "\nuc3,0,duplicate", str_replace('iva_c,0.100000', 'iva_c,10', $csv),
        ] as $invalid) {
            try {
                (new TariffCsvReader())->read(self::FILE, $invalid);
                self::fail('CSV non valido accettato');
            } catch (DomainException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    private function offer(string $terms): string
    {
        return EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.1']) . $terms);
    }

    private function dispatch(string $code, string $value = ''): string
    {
        $amount = $value === '' ? '' : "<VALORE_DISP>$value</VALORE_DISP>";
        return "<Dispacciamento><TIPO_DISPACCIAMENTO>$code</TIPO_DISPACCIAMENTO>$amount</Dispacciamento>";
    }

    private function regulated(string ...$codes): string
    {
        return '<ComponentiRegolate><CODICE>' . implode('</CODICE><CODICE>', $codes) . '</CODICE></ComponentiRegolate>';
    }

    private function profile(int $kwh = 3000, array $choices = []): ConsumptionProfile
    {
        return new ConsumptionProfile(BigDecimal::of($kwh), BigDecimal::zero(), BigDecimal::zero(), tariffChoices: $choices);
    }

    private function csv(): string
    {
        return trim((string) file_get_contents(__DIR__ . '/../Support/Data/' . self::FILE));
    }

    private function rates(): TariffRates
    {
        return (new TariffCsvReader())->read(self::FILE, $this->csv());
    }
}
