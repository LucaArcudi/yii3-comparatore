<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\OfferQuote;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\DomesticBill;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Tariff\TariffCsvReader;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use App\Tests\Support\Data\TariffDownloads;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Codeception\Test\Unit;

/** Importi esterni e condizioni XML ridotte ai campi del calcolo. Fonti e profili in docs/energy-validation.md. */
final class EnergyFieldValidationTest extends Unit
{
    private const CDISPD = '<Dispacciamento><TIPO_DISPACCIAMENTO>14</TIPO_DISPACCIAMENTO></Dispacciamento>';

    private function decemberRates(): TariffRates
    {
        return (new TariffCsvReader())->read('PO_Parametri_Mercato_Libero_E_20261225.csv', (new TariffDownloads())->csv);
    }

    private function portalRates(): TariffRates
    {
        $earlier = $this->decemberRates();
        $updated = array_map(BigDecimal::of(...), [
            'sigma1' => '23.40', 'sigma2' => '24.84', 'sigma3' => '0.01211', 'cdispd' => '0.015771',
            'asos_dnr_f' => '97.4412', 'asos_dnr_v' => '0.031287', 'arim_dnr_v' => '0.001590',
            'asos_dr' => '0.031287', 'arim_dr' => '0.001590',
            'cpty_mrkt_1' => '0.010985', 'cpty_mrkt_2' => '0.005052', 'cpty_mrkt_3' => '0.002708',
        ]);
        return new TariffRates('2026-12-30', $updated + $earlier->values, $earlier->supplements, capacitySeriesChanged: true);
    }

    private function home(string $xml): string
    {
        return str_replace('<TIPO_CLIENTE>02', '<TIPO_CLIENTE>01', $xml);
    }

    /** @return array<string,string> */
    private function fixedOffers(): array
    {
        $bonus = str_replace('<VALIDITA>02', '<VALIDITA>01', EnergyXml::discount('Ingresso', '60'));
        return [
            '000753ESFML12XXP0114PB4074261222' => $this->home(EnergyXml::tariff('01', self::CDISPD
                . EnergyXml::component('Energia', ['01' => '0.178'], area: '06')
                . EnergyXml::component('Quota', ['' => '96'], '01', type: '02') . $bonus, '000753ESFML12XXP0114PB4074261222')),
            '000607ESFFL02XX20261215SAFEFIXEE' => $this->home(EnergyXml::tariff('03', self::CDISPD
                . EnergyXml::component('Energia', ['01' => '0.1705', '02' => '0.1705', '03' => '0.1705'])
                . EnergyXml::component('Quota', ['' => '130'], '01', type: '02'), '000607ESFFL02XX20261215SAFEFIXEE')),
        ];
    }

    public function testSixteenSupplierEstimatesBeforeTaxes(): void
    {
        $rates = $this->decemberRates();
        $offers = array_values($this->fixedOffers());
        // kWh, kW, residenza, stime nette delle schede Sinergas e Benaco.
        foreach ([
            [1500, '3', true, '494.19', '576.94'],
            [2200, '3', true, '664.06', '741.56'],
            [2700, '3', true, '785.38', '859.13'],
            [3200, '3', true, '906.71', '976.71'],
            [900, '3', false, '443.69', '530.94'],
            [4000, '3', false, '1195.92', '1259.92'],
            [3500, '4.5', true, '1015.09', '1082.84'],
            [6000, '6', true, '1657.31', '1706.31'],
        ] as [$kwh, $kw, $resident, $sinergas, $benaco]) {
            $profile = new ConsumptionProfile(BigDecimal::of($kwh), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::of($kw), resident: $resident);
            foreach ([$sinergas, $benaco] as $i => $published) {
                $offer = OfferSimulation::fromVersion($offers[$i], $rates);
                $bill = $offer->calculate($profile)->with->bill;
                self::assertNotNull($bill);
                $net = $bill->sales->plus($bill->network)->plus($bill->system)->toScale(2, RoundingMode::HalfUp);
                self::assertTrue($net->minus($published)->abs()->isLessThanOrEqualTo('0.01'), "$offer->code, $kwh kWh, $net / $published");
            }
        }
    }

    public function testPortalGrossAmountsRequireTheConfirmedAnnualFee(): void
    {
        $rates = $this->portalRates();
        foreach ($this->fixedOffers() as $code => $xml) {
            $terms = OfferSimulation::fromVersion($xml, $rates);
            $profile = new ConsumptionProfile(BigDecimal::of(891), BigDecimal::of(891), BigDecimal::of(918), BigDecimal::of(3), resident: true);
            $fee = array_key_first($terms->options()->chargesToCheck);
            $published = $code === '000753ESFML12XXP0114PB4074261222' ? '889.46' : '970.58';
            $pending = OfferQuote::calculate($terms, $profile, null, []);
            self::assertNull($pending->estimate);
            self::assertNotNull($pending->scenarios);
            $choice = [$fee => '1'];
            $confirmed = OfferQuote::calculate($terms, $profile, null, $choice)->estimate;
            self::assertEquals($pending->scenarios->with, $confirmed);
            self::assertSame($published, (string) $confirmed->total->toScale(2, RoundingMode::HalfUp));
            $impact = ImpactSimulation::fromVersions($xml, $xml, $rates)->calculate($profile->withDecisions([$fee], true));
            self::assertTrue($impact->total->after->isEqualTo($confirmed->total));
            self::assertTrue($impact->total->difference()->isZero());
        }
        $secondHome = new ConsumptionProfile(BigDecimal::of(900), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::of(3), resident: false);
        $sinergas = OfferSimulation::fromVersion($this->fixedOffers()['000753ESFML12XXP0114PB4074261222'], $rates);
        self::assertSame('516.80', (string) $sinergas->calculate($secondHome)->with->total->toScale(2, RoundingMode::HalfUp));
    }

    public function testIndexedDomesticOfferUsesOneMarketIndexPerBandAndNoLossesOnTheSpread(): void
    {
        $rates = $this->portalRates();
        $xml = $this->home(EnergyXml::indexed('03', self::CDISPD
            . EnergyXml::component('A', ['01' => '0.0542', '02' => '0.0542', '03' => '0.0542'])
            . EnergyXml::component('B', ['' => '124'], '01', type: '02') . EnergyXml::discount('C', '6', '03')));
        $profile = new ConsumptionProfile(BigDecimal::of(891), BigDecimal::of(891), BigDecimal::of(918), BigDecimal::of(3), resident: true);
        $pun = BigDecimal::of('0.1');
        $offer = OfferSimulation::fromVersion($xml, $rates);
        $fee = array_key_first($offer->options()->chargesToCheck);
        $estimate = OfferQuote::calculate($offer, $profile, $pun, [$fee => '1'])->estimate;
        self::assertTrue($estimate->bill->sales->isEqualTo('609.9217'));
        self::assertTrue($estimate->total->isEqualTo('945.2696'));
        $impact = ImpactSimulation::fromVersions($xml, $xml, $rates)->calculate($profile, $pun);
        self::assertTrue($impact->with->total->before->isEqualTo($estimate->total));
        self::assertTrue($impact->without->total->after->isEqualTo('808.8696'));
    }

    public function testCooperativeOfferDoesNotDeductAMemberDiscountTwice(): void
    {
        $parts = EnergyXml::component('A', ['01' => '0.0055', '02' => '0.0055', '03' => '0.0055'])
            . EnergyXml::component('B', ['' => '135'], '01')
            . EnergyXml::component('C', ['01' => '0.0099', '02' => '0.0099', '03' => '0.0099'], type: '02')
            . EnergyXml::discount('D', '50') . EnergyXml::discount('E', '0.0022', '99', '03', requirement: 'Requisito')
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>01</TIPO_DISPACCIAMENTO></Dispacciamento>'
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>09</TIPO_DISPACCIAMENTO></Dispacciamento>';
        $terms = OfferSimulation::fromVersion(EnergyXml::indexed('03', $parts), $this->portalRates());
        $options = $terms->options();
        $profile = new ConsumptionProfile(BigDecimal::of(4000), BigDecimal::of(3000), BigDecimal::of(3000), BigDecimal::of(6));
        $pun = BigDecimal::of('0.1');
        $choices = [array_key_first($options->chargesToCheck) => '1', array_key_first($options->confirmations) => '1'];
        $pending = OfferQuote::calculate($terms, $profile, $pun, $choices);
        self::assertNull($pending->estimate);
        self::assertTrue($pending->scenarios->with->total->isEqualTo('1474.71'));
        $choices[array_key_first($options->discountsToCheck)] = '0';
        $verified = OfferQuote::calculate($terms, $profile, $pun, $choices);
        self::assertTrue($verified->estimate->total->isEqualTo('1496.71'));
        self::assertNull($verified->estimate->bill);
    }

    public function testEarlierQuarterSupplementCannotBeCombinedWithNewCapacityPrices(): void
    {
        $parts = self::CDISPD . '<ComponentiRegolate><CODICE>01</CODICE><CODICE>02</CODICE></ComponentiRegolate>'
            . EnergyXml::component('Energia', ['01' => '0.25']) . EnergyXml::component('Quota', ['' => '180'], '01');
        $xml = $this->home(EnergyXml::tariff('01', $parts));
        $profile = new ConsumptionProfile(BigDecimal::of(2700), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::of(3), resident: true);
        $rates = $this->portalRates();
        $terms = OfferSimulation::fromVersion($xml, $rates);
        self::assertSame(['tariff_quarter', 'R02'], $terms->exclusions['R02']);
        self::assertNull($terms->calculate($profile)->bill);
        self::assertNull(OfferQuote::calculate($terms, $profile, null, [])->estimate);
        self::assertNull(ImpactSimulation::fromVersions($xml, $xml, $rates)->calculate($profile)->currentBill);
        // Controprova con la PPE mostrata direttamente dal Portale nel dettaglio della stessa offerta.
        $direct = new TariffRates($rates->editionDate, ['ppe' => BigDecimal::of('0.01819')] + $rates->values, capacitySeriesChanged: true);
        $verified = OfferSimulation::fromVersion($xml, $direct)->calculate($profile);
        self::assertSame('1361.02', (string) $verified->total->toScale(2, RoundingMode::HalfUp));
    }

    public function testRegulatedChargesFromTwoAnonymisedBills(): void
    {
        // Le fatture arrotondano le singole righe. Riportiamo la stima annua ai giorni o mesi fatturati.
        foreach ([
            ['136.2', '6', true, 18, 365, '27.15', '23', '0.28', ['10.17', '4.52', '3.09', '6.79', '75.00']],
            ['143', '3', false, 2, 12, '51.19', '-6.80', '0', ['17.81', '20.57', '3.25', '8.60', '94.62']],
        ] as [$kwh, $kw, $residence, $period, $year, $sales, $adjustment, $rounding, $invoice]) {
            $annual = static fn(BigDecimal $value): BigDecimal => $value->multipliedBy($year)->dividedBy($period, 12, RoundingMode::HalfUp);
            $profile = new ConsumptionProfile($annual(BigDecimal::of($kwh)), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::of($kw), resident: $residence);
            $bill = DomesticBill::calculate($this->decemberRates(), $profile, $annual(BigDecimal::of($sales)->plus($adjustment)));
            $items = [$bill->network, $bill->system, $bill->excise, $bill->vat, $bill->total];
            foreach ($items as $i => $value) {
                $prorated = $value->multipliedBy($period)->dividedBy($year, 2, RoundingMode::HalfUp);
                if ($i === 4) {
                    $prorated = $prorated->plus($rounding);
                }
                $error = $prorated->minus($invoice[$i])->abs();
                self::assertTrue($error->isLessThanOrEqualTo($i === 1 ? '0.02' : '0.01'), "$kwh kWh, $prorated / $invoice[$i]");
            }
        }
    }
}
