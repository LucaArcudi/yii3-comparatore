<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\OfferQuote;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\DomesticBill;
use App\Energy\Offer\OfferScenarios;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Energy\Tariff\TariffCsvReader;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use App\Tests\Support\Data\TariffDownloads;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;

final class EnergyDomesticBillTest extends Unit
{
    private function rates(): TariffRates
    {
        return (new TariffCsvReader())->read('PO_Parametri_Mercato_Libero_E_20261225.csv', (new TariffDownloads())->csv);
    }

    private function profile(string $kwh = '514', string $power = '3', bool $resident = false): ConsumptionProfile
    {
        return new ConsumptionProfile(BigDecimal::of($kwh), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::of($power), resident: $resident);
    }

    private function offer(string $terms, string $detail = ''): string
    {
        return str_replace('<TIPO_CLIENTE>02', $detail . '<TIPO_CLIENTE>01', EnergyXml::tariff('01', $terms));
    }

    public function testExciseExemptionAndRecoveryOnlyForResidentsUpToThreeKw(): void
    {
        $rates = $this->rates();
        foreach ([
            ['0', '0'], ['1799.999', '0'], ['1800', '0'], ['1800.001', '0.001'],
            ['2640', '840'], ['2640.001', '840.002'], ['3000', '1560'], ['4439', '4438'], ['4440', '4440'], ['5000', '5000'],
        ] as [$kwh, $taxable]) {
            $bill = DomesticBill::calculate($rates, $this->profile($kwh, resident: true), BigDecimal::zero());
            self::assertTrue($bill->excise->isEqualTo(BigDecimal::of($taxable)->multipliedBy('0.0227')), $kwh);
        }
        $prices = new TariffRates('2026-12-25', [
            'acc_c_nr' => BigDecimal::of('0.03'), 'acc_c_r_h' => BigDecimal::of('0.04'),
        ] + $rates->values);
        self::assertTrue(DomesticBill::calculate($prices, $this->profile('1000'), BigDecimal::zero())->excise->isEqualTo(30));
        self::assertTrue(DomesticBill::calculate($prices, $this->profile('1000', '3.001', true), BigDecimal::zero())->excise->isEqualTo(40));
    }

    public function testNetworkAndSystemIncludeAnnualChargesEvenWithoutConsumption(): void
    {
        $rates = $this->rates();
        $home = DomesticBill::calculate($rates, $this->profile('0', '4.5', true), BigDecimal::zero());
        self::assertTrue($home->network->isEqualTo('129.7746'));
        self::assertTrue($home->system->isZero());
        $other = DomesticBill::calculate($rates, $this->profile('0'), BigDecimal::zero());
        self::assertTrue($other->network->isEqualTo('94.1964'));
        self::assertTrue($other->system->isEqualTo('95.0916'));
        self::assertTrue($other->excise->isZero());
        $home = DomesticBill::calculate($rates, $this->profile('136.2', '6', true), BigDecimal::zero());
        self::assertTrue($home->excise->isEqualTo('3.09174'));
        self::assertTrue($home->system->isEqualTo('4.5154386'));
    }

    public function testPublishedEditionsAndOptionalFeeGiveReproducibleFirstYearAmounts(): void
    {
        $xml = $this->offer(EnergyXml::component('Energia', ['01' => '0.178'])
            . EnergyXml::component('Quota', ['' => '96'], '01', type: '02')
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>14</TIPO_DISPACCIAMENTO></Dispacciamento>'
            . EnergyXml::discount('Ingresso', '60', unit: '05'));
        $rates = $this->rates();
        $terms = OfferSimulation::fromVersion($xml, $rates);
        $profile = $this->profile();
        $estimates = $terms->calculate($profile);
        self::assertInstanceOf(OfferScenarios::class, $estimates);
        $estimate = $estimates->with;
        self::assertTrue($estimate->bill->sales->isEqualTo('136.114864'));
        self::assertTrue($estimate->bill->network->isEqualTo('101.76762'));
        self::assertTrue($estimate->bill->system->isEqualTo('112.132242'));
        self::assertTrue($estimate->bill->excise->isEqualTo('11.6678'));
        self::assertTrue($estimate->bill->vat->isEqualTo('36.1682526'));
        self::assertTrue($estimate->total->isEqualTo('397.8507786'));
        self::assertTrue($estimate->monthlyAverage()->isEqualTo('33.15'));
        self::assertTrue($estimate->total->minus($estimates->without->total)->isEqualTo('105.6'));
        self::assertNull(OfferQuote::calculate($terms, $profile, null, [])->estimate);
        $choice = [array_key_first($terms->options()->chargesToCheck) => '1'];
        self::assertEquals($estimate, OfferQuote::calculate($terms, $profile, null, $choice)->estimate);

        $changed = array_map(BigDecimal::of(...), [
            'sigma1' => '23.40', 'sigma2' => '24.84', 'sigma3' => '0.01211', 'cdispd' => '0.015771',
            'asos_dnr_f' => '97.4412', 'asos_dnr_v' => '0.031287', 'arim_dnr_v' => '0.001590',
        ]);
        $later = new TariffRates('2026-12-30', $changed + $rates->values);
        $impact = ImpactSimulation::fromVersions($xml, str_replace('Quota', 'Altra quota', $xml), $later)->calculate($profile);
        self::assertTrue($impact->with->total->before->isEqualTo('404.5817952'));
        self::assertTrue($impact->with->total->difference()->isZero());
        self::assertTrue($impact->with->total->after->isEqualTo(OfferSimulation::fromVersion($xml, $later)->calculate($profile)->with->total));
    }

    public function testDiscountsBeforeAndAfterVatAndRecurringReference(): void
    {
        $price = EnergyXml::component('Energia', ['01' => '0.2']) . EnergyXml::component('Attivazione', ['' => '10'], '05', area: '05');
        $credit = EnergyXml::discount('Credito', '60');
        $before = $this->offer($price . $credit);
        $after = $this->offer($price . str_replace('IVA_SCONTO>01', 'IVA_SCONTO>02', $credit));
        $rates = $this->rates();
        $profile = $this->profile('1000');
        $a = OfferSimulation::fromVersion($before, $rates)->calculate($profile);
        $b = OfferSimulation::fromVersion($after, $rates)->calculate($profile);
        self::assertTrue($a->bill->sales->isEqualTo(150));
        self::assertTrue($b->bill->sales->isEqualTo(210));
        self::assertTrue($b->bill->afterVat->isEqualTo(-60));
        self::assertTrue($b->total->minus($a->total)->isEqualTo(6));
        $recurring = DomesticBill::calculate($rates, $profile, BigDecimal::of(200));
        self::assertTrue($b->recurringBill()->sales->isEqualTo($recurring->sales));
        self::assertTrue($b->recurringBill()->total->isEqualTo($recurring->total));
        self::assertTrue($a->beforeDiscountsAndOneOffs()->isEqualTo($recurring->total));
        $impact = ImpactSimulation::fromVersions($before, $after, $rates)->calculate($profile);
        self::assertTrue($impact->total->difference()->isEqualTo(6));
        self::assertTrue($impact->beforeDiscountsAndOneOffs()->difference()->isZero());
    }

    public function testInclusivePricesDoNotAddTheNetworkTwiceAndUseOnlyTheDifferenceInKwh(): void
    {
        $price = EnergyXml::component('Quota', ['' => '500'], '01') . EnergyXml::component('Conguaglio', ['01' => '0.2'], area: '02');
        $single = '<OFFERTA_ONNICOMPRENSIVA>01</OFFERTA_ONNICOMPRENSIVA>';
        $plan = '<OFFERTA_ONNICOMPRENSIVA>02</OFFERTA_ONNICOMPRENSIVA><CONSUMO_CANONE>1200</CONSUMO_CANONE>';
        $rates = $this->rates();
        $profile = $this->profile('1000');
        $fixed = OfferSimulation::fromVersion($this->offer($price, $single), $rates);
        $estimate = OfferQuote::calculate($fixed, $profile, null, [])->estimate;
        self::assertTrue($estimate->bill->sales->isEqualTo(700));
        self::assertNull($estimate->bill->network);
        self::assertNull($estimate->bill->system);
        $subscription = OfferSimulation::fromVersion($this->offer($price, $plan), $rates);
        $estimate = $subscription->calculate($profile);
        self::assertTrue($estimate->bill->sales->isEqualTo(460));
        self::assertTrue($estimate->bill->excise->isEqualTo('22.7'));
        self::assertTrue($estimate->total->isEqualTo('530.97'));
        $impact = ImpactSimulation::fromVersions($this->offer($price, $plan), $this->offer($price, str_replace('1200', '900', $plan)), $rates)->calculate($profile);
        self::assertTrue($impact->total->difference()->isEqualTo(66));
        foreach ([$single . $plan, str_replace('1200', 'oops', $plan), str_replace('01', '02', $single)] as $invalid) {
            self::assertFalse(OfferSimulation::fromVersion($this->offer($price, $invalid), $rates)->canCalculate());
        }
        self::assertFalse(OfferSimulation::fromVersion($this->offer($price . '<ComponentiRegolate><CODICE>01</CODICE></ComponentiRegolate>', $single), $rates)->canCalculate());
    }

    public function testNoGrossTotalWithPartialDataOrAnUnpricedIndex(): void
    {
        $price = EnergyXml::component('Energia', ['01' => '0.2']);
        $xml = $this->offer($price);
        $rates = $this->rates();
        $terms = OfferSimulation::fromVersion($xml, $rates);
        $input = new SimulationInput(new Validator(), options: $terms->options());
        $kwh = ['f1' => '100', 'f2' => '200', 'f3' => '214'];
        self::assertFalse($input->fill($kwh + ['residence' => ['01']])->validate()->isValid());
        self::assertFalse($input->fill($kwh + ['residence' => '03'])->validate()->isValid());
        foreach ([['residence' => '01'], ['power' => '3']] as $partial) {
            $profile = $input->fill($kwh + $partial)->toProfile();
            self::assertNull($terms->calculate($profile)->bill);
        }
        $profile = $input->fill($kwh + ['residence' => '02', 'power' => '3'])->toProfile();
        self::assertTrue($input->validate()->isValid());
        self::assertFalse($profile->resident);
        $missing = new TariffRates($rates->editionDate, array_diff_key($rates->values, ['uc3' => true]));
        $partial = OfferSimulation::fromVersion($xml, $missing);
        self::assertNull($partial->calculate($profile)->bill);
        self::assertNull(OfferQuote::calculate($partial, $profile, null, [])->estimate);
        $duplicate = $this->offer($price . EnergyXml::discount('X', '5') . EnergyXml::discount('X', '10'));
        self::assertNull(OfferSimulation::fromVersion($duplicate, $rates)->calculate($profile)->bill);
        $indexed = str_replace('<TIPO_CLIENTE>02', '<TIPO_CLIENTE>01', EnergyXml::indexed('01', $price));
        $comparison = ImpactSimulation::fromVersions($indexed, $indexed, $rates);
        self::assertNull($comparison->calculate($profile)->currentBill);
        $pun = BigDecimal::of('0.1');
        self::assertTrue($comparison->calculate($profile, $pun)->currentBill->sales->isEqualTo('159.34'));
        self::assertNull(OfferSimulation::fromVersion(EnergyXml::tariff('01', $price), $rates)->calculate($profile)->bill);
    }

    public function testResidenceEligibilityNeverReplacesTheSelectedFiscalProfile(): void
    {
        $xml = $this->offer(EnergyXml::component('Energia', ['01' => '0.2']), '<DOMESTICO_RESIDENTE>01</DOMESTICO_RESIDENTE>');
        $terms = OfferSimulation::fromVersion($xml, $this->rates());
        $input = new SimulationInput(new Validator(), options: $terms->options());
        self::assertSame('', $input->residence);
        $profile = $this->profile('1000');
        self::assertCount(1, SimulationPresenter::profileWarnings($input, $profile, []));
        self::assertTrue($terms->calculate($profile)->bill->excise->isEqualTo('22.7'));
        self::assertSame([], SimulationPresenter::profileWarnings($input, $this->profile(resident: true), []));
    }
}
