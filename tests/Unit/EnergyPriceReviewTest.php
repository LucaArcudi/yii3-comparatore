<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\ComparatorInput;
use App\Energy\Comparator\OfferQuote;
use App\Energy\Inspection\ImpactScenarios;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferEstimate;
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

final class EnergyPriceReviewTest extends Unit
{
    private function profile(array $decisions = [], array $conditions = [], int $kwh = 10000): ConsumptionProfile
    {
        return new ConsumptionProfile(
            BigDecimal::of($kwh),
            BigDecimal::zero(),
            BigDecimal::zero(),
            BigDecimal::of(6),
            $conditions,
            '2027-01',
            decisions: $decisions,
            resident: false,
        );
    }

    public function testPowerAndConsumptionAreReviewedSeparatelyEvenWithAStandardSpread(): void
    {
        $parts = EnergyXml::component('Standard', ['01' => '0.0165'])
            . EnergyXml::component('A', ['01' => '0.0022'], type: '02')
            . EnergyXml::component('B', ['' => '15'], '02', type: '02')
            . EnergyXml::component('C', ['01' => '0.003'], area: '02', type: '02');
        $xml = EnergyXml::indexed('01', $parts);
        $rates = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.1')]);
        $terms = OfferSimulation::fromVersion($xml, $rates);
        $pun = BigDecimal::of('0.1');
        [$a, $b, $c] = array_keys($terms->options()->chargesToCheck);
        $quote = OfferQuote::calculate($terms, $this->profile(), $pun, [$a => '1', $c => '0']);
        self::assertNull($quote->estimate);
        self::assertTrue($quote->scenarios->without->total->isEqualTo(1287));
        self::assertTrue($quote->scenarios->with->total->isEqualTo(1377));
        $choice = [$a => '1', $b => '1', $c => '0'];
        $resolved = $terms->calculate($this->profile($choice), $pun);
        self::assertEquals($quote->scenarios->with, $resolved);
        self::assertEquals($resolved, OfferQuote::calculate($terms, $this->profile(), $pun, $choice)->estimate);
        self::assertTrue($terms->calculate($this->profile(kwh: 0), $pun)->with->total->isEqualTo(90));
        self::assertInstanceOf(OfferEstimate::class, $terms->calculate($this->profile([$b => '0'], kwh: 0), $pun));

        $after = str_replace(['>A<', '>B<', '>0.0022<', '>15<'], ['>Nuova<', '>Altra<', '>0.0032<', '>12<'], $xml);
        $impact = ImpactSimulation::fromVersions($xml, $after, $rates);
        self::assertSame([], $impact->exclusions);
        self::assertCount(3, $impact->options()->chargesToCheck);
        $preview = $impact->calculate($this->profile([$c => '0']));
        self::assertInstanceOf(ImpactScenarios::class, $preview);
        self::assertTrue($preview->without->total->difference()->isZero());
        self::assertTrue($preview->with->total->difference()->isEqualTo(-8));
        self::assertTrue($impact->calculate($this->profile($choice), $pun)->total->before->isEqualTo(1377));
    }

    public function testOnlyActiveBandsAndTiersRequireVerificationAndPowerCannotBeGuessed(): void
    {
        $price = EnergyXml::component('Energia', ['01' => '0.15', '02' => '0.16', '03' => '0.17']);
        $option = EnergyXml::component('A', ['01' => '0', '02' => '0.03', '03' => '0'], type: '02');
        $xml = EnergyXml::tariff('03', $price . $option);
        $terms = OfferSimulation::fromVersion($xml);
        self::assertInstanceOf(OfferEstimate::class, $terms->calculate($this->profile()));
        $f2 = new ConsumptionProfile(BigDecimal::zero(), BigDecimal::of(100), BigDecimal::zero());
        self::assertTrue($terms->calculate($f2)->with->total->isEqualTo(19));

        $power = EnergyXml::component('B', ['' => '12'], '02', area: '01', type: '02');
        $terms = OfferSimulation::fromVersion(EnergyXml::tariff('03', $price . $power));
        $input = new SimulationInput(new Validator(), options: $terms->options());
        $key = array_key_first($input->options->chargesToCheck);
        $data = ['f1' => '100', 'f2' => '0', 'f3' => '0'];
        self::assertFalse($input->fill($data)->validate()->isValid());
        $noPower = new ConsumptionProfile(BigDecimal::of(100), BigDecimal::zero(), BigDecimal::zero());
        self::assertNull(OfferQuote::calculate($terms, $noPower, null, [])->estimate);
        self::assertFalse($input->fill($data + ['power' => '3', 'conditions' => [$key]])->validate()->isValid());
        self::assertTrue($input->fill($data + ['decisions' => [$key => '0']])->validate()->isValid());
        self::assertTrue($terms->calculate($input->toProfile())->total->isEqualTo(15));

        $tier = '<IntervalloPrezzi><FASCIA_COMPONENTE>01</FASCIA_COMPONENTE><PREZZO>0.02</PREZZO>'
            . '<UNITA_MISURA>03</UNITA_MISURA><CONSUMO_DA>1001</CONSUMO_DA></IntervalloPrezzi>';
        $part = str_replace('</ComponenteImpresa>', $tier . '</ComponenteImpresa>', $option);
        $terms = OfferSimulation::fromVersion(EnergyXml::tariff('03', $price . $part));
        self::assertInstanceOf(OfferEstimate::class, $terms->calculate($this->profile(kwh: 1000)));
        self::assertTrue($terms->calculate($this->profile(kwh: 1100))->with->total->isEqualTo(167));
    }

    public function testEntitlementAloneCannotSubtractADiscountAlreadyInTheSpread(): void
    {
        $parts = EnergyXml::component('Quota', ['01' => '0.0099'], type: '02')
            . EnergyXml::discount('Premio', '0.0022', '99', '03', requirement: 'Condizione A');
        $xml = EnergyXml::indexed('01', $parts);
        $rates = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.1')]);
        $terms = OfferSimulation::fromVersion($xml, $rates);
        $options = $terms->options();
        $charge = array_key_first($options->chargesToCheck);
        $member = array_key_first($options->confirmations);
        $credit = array_key_first($options->discountsToCheck);
        $pun = BigDecimal::of('0.1');
        $base = [$charge => '1'];
        $eligible = $base + [$member => '1'];
        $profile = $this->profile();
        self::assertNull(OfferQuote::calculate($terms, $profile, $pun, [$member => '1'])->estimate);
        self::assertTrue(OfferQuote::calculate($terms, $profile, $pun, $base + [$credit => '1'])->estimate->total->isEqualTo(1199));
        $quote = OfferQuote::calculate($terms, $profile, $pun, $eligible);
        self::assertNull($quote->estimate);
        self::assertTrue($quote->scenarios->without->total->isEqualTo(1199));
        self::assertTrue($quote->scenarios->with->total->isEqualTo(1177));
        foreach (['0' => 1199, '1' => 1177] as $choice => $expected) {
            $decisions = $base + [$credit => (string) $choice];
            $verified = $this->profile($decisions, [$member]);
            $estimate = $terms->calculate($verified, $pun);
            self::assertTrue($estimate->total->isEqualTo($expected));
            self::assertEquals($estimate, OfferQuote::calculate($terms, $profile, $pun, $eligible + $decisions)->estimate);
            self::assertTrue(ImpactSimulation::fromVersions($xml, $xml, $rates)->calculate($verified, $pun)->total->before->isEqualTo($expected));
        }
        $after = str_replace('Condizione A', 'Condizione B', $xml);
        $comparison = ImpactSimulation::fromVersions($xml, $after, $rates);
        self::assertCount(2, $comparison->options()->discountsToCheck);
        $both = $comparison->calculate($this->profile($base, [$member]), $pun);
        self::assertTrue($both->with->total->difference()->isEqualTo(22));
        self::assertTrue($both->without->total->difference()->isZero());

        $input = new ComparatorInput(new Validator(), null, true);
        $input->fill(['choices' => [1 => $eligible + [$credit => 'yes'], 2 => [$credit => '0']]]);
        self::assertSame($eligible, $input->choices[1]);
        self::assertSame([$credit => '0'], $input->choices[2]);
    }

    public function testDiscountsWithTheSameEconomicTermsNeedIndependentDecisionsIncludingAfterVat(): void
    {
        $base = EnergyXml::component('Energia', ['01' => '0.1']);
        $one = EnergyXml::discount('Primo', '10');
        $two = EnergyXml::discount('Altro', '10.0000');
        $xml = str_replace(['<TIPO_CLIENTE>02', 'IVA_SCONTO>01'], ['<TIPO_CLIENTE>01', 'IVA_SCONTO>02'], EnergyXml::tariff('01', $base . $one . $two));
        $rates = (new TariffCsvReader())->read('PO_Parametri_Mercato_Libero_E_20261225.csv', (new TariffDownloads())->csv);
        $terms = OfferSimulation::fromVersion($xml, $rates);
        [$a, $b] = array_keys($terms->options()->discountsToCheck);
        $result = $terms->calculate($this->profile());
        self::assertInstanceOf(OfferScenarios::class, $result);
        self::assertTrue($result->without->total->minus($result->with->total)->isEqualTo(20));
        $once = $terms->calculate($this->profile([$a => '1', $b => '0']));
        self::assertTrue($once->bill->afterVat->isEqualTo(-10));
        self::assertTrue($once->bill->vat->isEqualTo($result->without->bill->vat));
        self::assertTrue(OfferQuote::calculate($terms, $this->profile(), null, [], true)->estimate->total->isEqualTo($result->without->total));
        $single = EnergyXml::tariff('01', $base . $one);
        self::assertSame([], ImpactSimulation::fromVersions($single, $single)->options()->discountsToCheck);
        $month = '<PeriodoValidita><MESE_VALIDITA>01</MESE_VALIDITA></PeriodoValidita>';
        $jan = EnergyXml::discount('Uno', '12', extra: $month);
        $feb = EnergyXml::discount('Due', '12', extra: str_replace('>01<', '>02<', $month));
        self::assertSame([], OfferSimulation::fromVersion(EnergyXml::tariff('01', $base . $jan . $feb))->options()->discountsToCheck);
    }

    public function testADuplicateInOneEditionDoesNotCancelTheOriginalDiscountInTheOther(): void
    {
        $base = EnergyXml::component('Base', ['01' => '0.1']) . EnergyXml::discount('Primo', '10');
        $impact = ImpactSimulation::fromVersions(
            EnergyXml::tariff('01', $base),
            EnergyXml::tariff('01', $base . EnergyXml::discount('Secondo', '10')),
        );
        $options = $impact->options();
        $labels = SimulationPresenter::decisionLabels($options, null, editions: ['Prima', 'Dopo']);
        self::assertCount(2, $labels);
        foreach ($labels as $label) {
            self::assertStringStartsWith('Dopo · Sconto', $label);
        }
        $preview = $impact->calculate($this->profile());
        self::assertTrue($preview->without->total->before->isEqualTo(990));
        self::assertTrue($preview->with->total->before->isEqualTo(990));
        self::assertTrue($preview->without->total->after->isEqualTo(1000));
        self::assertTrue($preview->with->total->after->isEqualTo(980));
    }

    public function testFixedDiscountsOnlyNeedReviewIfBothConditionsApply(): void
    {
        $parts = EnergyXml::component('Base', ['01' => '0.1'])
            . EnergyXml::discount('Posta', '5', '01') . EnergyXml::discount('Web', '5', '02');
        $terms = OfferSimulation::fromVersion(EnergyXml::tariff('01', $parts));
        $mail = $this->profile(conditions: ['email']);
        self::assertTrue($terms->calculate($mail)->total->isEqualTo(995));
        $both = $this->profile(conditions: ['email', 'online']);
        self::assertInstanceOf(OfferScenarios::class, $terms->calculate($both));
        self::assertNull(OfferQuote::calculate($terms, $both, null, [])->estimate);
    }

    public function testAnAbnormalRateCannotHideInAWeightedAverageAndExpiredRatesAreIgnored(): void
    {
        $part = EnergyXml::component('Quota', ['01' => '0.1']);
        $period = '<IntervalloPrezzi><FASCIA_COMPONENTE>01</FASCIA_COMPONENTE><PREZZO>10</PREZZO>'
            . '<UNITA_MISURA>03</UNITA_MISURA><PeriodoValidita><VALIDO_FINO>01/2027</VALIDO_FINO></PeriodoValidita></IntervalloPrezzi>';
        $xml = EnergyXml::tariff('01', str_replace('</ComponenteImpresa>', $period . '</ComponenteImpresa>', $part));
        $terms = OfferSimulation::fromVersion($xml);
        $estimate = $terms->calculate($this->profile());
        self::assertTrue($estimate->total->isEqualTo(9250));
        self::assertStringContainsString('10,000 €/kWh', SimulationPresenter::anomalies($estimate)[0]);
        $expired = OfferSimulation::fromVersion(str_replace('01/2027', '12/2026', $xml));
        self::assertSame([], $expired->calculate($this->profile())->anomalies);
        $overridden = OfferSimulation::fromVersion(str_replace(['01/2027', '>0.1<', '>10<'], ['12/2027', '>11<', '>0.2<'], $xml));
        self::assertSame([], $overridden->calculate($this->profile())->anomalies);
    }

    public function testGreenOutlierIsShownAtTheOriginalRateAndBlocksOnlyTheSelectedScenario(): void
    {
        $base = EnergyXml::component('Base', ['01' => '0.15']);
        $extra = EnergyXml::component('Opzione', ['01' => '10'], area: '06', type: '02');
        $xml = EnergyXml::tariff('01', $base . $extra);
        $terms = OfferSimulation::fromVersion($xml);
        $green = $this->profile(conditions: ['green']);
        $result = $terms->calculate($green);
        self::assertTrue($result->total->isEqualTo(101500));
        self::assertSame(['rate', 'annual'], array_column($result->anomalies, 'reason'));
        self::assertStringContainsString('10,000 €/kWh', SimulationPresenter::anomalies($result)[0]);
        self::assertNull(OfferQuote::calculate($terms, $green, null, [])->estimate);
        self::assertNull(OfferQuote::calculate($terms, $this->profile(), null, ['green' => '1'], current: true)->estimate);
        self::assertTrue(OfferQuote::calculate($terms, $this->profile(), null, [])->estimate->total->isEqualTo(1500));
        $impact = ImpactSimulation::fromVersions(str_replace('>10<', '>0.01<', $xml), $xml)->calculate($green);
        self::assertSame([], $impact->previousAnomalies);
        self::assertEquals($result->anomalies, $impact->currentAnomalies);
    }

    public function testAnImplausibleDiscountCannotBeForcedIntoTheRanking(): void
    {
        $xml = EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.2'])
            . EnergyXml::discount('Bonus', '26.4', unit: '03'));
        $terms = OfferSimulation::fromVersion($xml);
        $key = array_key_first($terms->options()->discountsToCheck);
        $quote = OfferQuote::calculate($terms, $this->profile(), null, [$key => '1']);
        self::assertNull($quote->estimate);
        self::assertStringContainsString('26,400 €/kWh', $quote->reasons[0]);
        self::assertCount(2, $quote->reasons);
        self::assertTrue(OfferQuote::calculate($terms, $this->profile(), null, [$key => '0'])->estimate->total->isEqualTo(2000));
        self::assertTrue(OfferQuote::calculate($terms, $this->profile(), null, [], true)->estimate->total->isEqualTo(2000));
    }

    public function testOnlyLikeUnitsOverlapAndLargeVolumesAreNotInherentlySuspicious(): void
    {
        $base = EnergyXml::component('Prezzo', ['01' => '0.15']);
        foreach ([
            ['overlap', EnergyXml::component('B', ['01' => '0.150000'])],
            ['rate', EnergyXml::component('Potenza', ['' => '0.003'], '02')],
            ['unit', EnergyXml::component('Servizio', ['' => '15'], '01', area: '05')],
            ['rate', EnergyXml::component('Quota', ['' => '1000'], '01')],
        ] as [$reason, $extra]) {
            $terms = OfferSimulation::fromVersion(EnergyXml::tariff('01', $base . $extra));
            self::assertSame($reason, $terms->calculate($this->profile())->anomalies[0]->reason);
            self::assertNull(OfferQuote::calculate($terms, $this->profile(), null, [])->estimate);
        }
        $large = $this->profile(kwh: 5000000);
        $xml = EnergyXml::tariff('01', $base . EnergyXml::component('C', ['01' => '0.15000'], area: '02'));
        self::assertSame([], OfferSimulation::fromVersion($xml)->calculate($large)->anomalies);
        $bad = EnergyXml::component('D', ['' => '12'], '01', area: '02');
        self::assertSame(['unit'], array_column(OfferSimulation::fromVersion(EnergyXml::tariff('01', $base . $bad))->exclusions, 0));
        $repeat = str_replace('</IntervalloPrezzi>', '<UNITA_MISURA>01</UNITA_MISURA></IntervalloPrezzi>', $base);
        self::assertSame(['invalid'], array_column(OfferSimulation::fromVersion(EnergyXml::tariff('01', $repeat))->exclusions, 0));
    }
}
