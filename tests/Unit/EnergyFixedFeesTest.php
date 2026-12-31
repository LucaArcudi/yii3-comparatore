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
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;

final class EnergyFixedFeesTest extends Unit
{
    private function xml(string $fees): string
    {
        return EnergyXml::tariff('01', EnergyXml::component('Energia', ['01' => '0.178']) . $fees);
    }

    private function fee(string $amount, string $name = 'Voce A'): string
    {
        return EnergyXml::component($name, ['' => $amount], '01', type: '02', description: 'Testo libero del venditore');
    }

    private function profile(array $choices = []): ConsumptionProfile
    {
        return new ConsumptionProfile(BigDecimal::of(172), BigDecimal::of(121), BigDecimal::of(221), decisions: $choices);
    }

    public function testTheXmlCodesAndPositiveRateDecideWhichChargesNeedConfirmation(): void
    {
        foreach (['Canone', 'Sconto sul prezzo', 'Voce rinominata'] as $name) {
            $terms = OfferSimulation::fromVersion($this->xml($this->fee('96.000001', $name)));
            $options = $terms->options();
            self::assertCount(1, $options->chargesToCheck);
            self::assertSame([], $options->conditions);
            $key = array_key_first($options->chargesToCheck);
            $result = $terms->calculate($this->profile());
            self::assertInstanceOf(OfferScenarios::class, $result);
            self::assertTrue($result->without->total->isEqualTo('91.492'));
            self::assertTrue($result->with->total->isEqualTo('187.492001'));
            foreach (['0', '1'] as $choice) {
                $profile = $this->profile([$key => $choice]);
                $estimate = $terms->calculate($profile);
                $expected = $choice === '1' ? $result->with : $result->without;
                self::assertEquals($expected, $estimate);
                self::assertEquals($expected, OfferQuote::calculate($terms, $this->profile(), null, [$key => $choice])->estimate);
            }
        }
    }

    public function testAStandardFeeAndOtherUnitsKeepTheExistingOptionalBehaviour(): void
    {
        $extra = $this->fee('96');
        foreach ([
            $this->fee('0'), $this->fee('-10'),
            EnergyXml::component('Canone', ['' => '25'], '05', area: '01', type: '02'),
            EnergyXml::component('Canone', ['' => '30'], '01', area: '06', type: '02'),
            EnergyXml::component('Base', ['' => '110'], '01') . $extra,
        ] as $part) {
            $terms = OfferSimulation::fromVersion($this->xml($part));
            self::assertSame([], $terms->options()->chargesToCheck);
            self::assertCount(1, $terms->options()->optionalCharges);
            self::assertInstanceOf(OfferEstimate::class, $terms->calculate($this->profile()));
        }
        $zero = EnergyXml::component('Base', ['' => '0'], '01');
        self::assertInstanceOf(OfferScenarios::class, OfferSimulation::fromVersion($this->xml($zero . $extra))->calculate($this->profile()));
        $duplicate = OfferSimulation::fromVersion($this->xml($extra . $extra));
        self::assertSame(['duplicate'], array_column($duplicate->exclusions, 0));
        self::assertNull(OfferQuote::calculate($duplicate, $this->profile(), null, [])->estimate);
    }

    public function testOnlyPendingFeesVaryAndAChoiceCannotBeForgedViaTheOtherOptions(): void
    {
        $terms = OfferSimulation::fromVersion($this->xml($this->fee('96') . $this->fee('20', 'B') . $this->fee('10', 'C')));
        $input = new SimulationInput(new Validator(), options: $terms->options());
        [$a, $b, $c] = array_keys($input->options->chargesToCheck);
        $data = ['f1' => '0', 'f2' => '0', 'f3' => '0'];
        foreach (['1', [$a => []], [$a => 'on'], ['absent' => '1']] as $invalid) {
            self::assertFalse($input->fill($data + ['decisions' => $invalid])->validate()->isValid());
        }
        self::assertFalse($input->fill($data + ['conditions' => [$a]])->validate()->isValid());
        $choices = [$a => '1', $b => '0', $c => ''];
        self::assertTrue($input->fill($data + ['decisions' => $choices])->validate()->isValid());
        $result = $terms->calculate($input->toProfile());
        self::assertInstanceOf(OfferScenarios::class, $result);
        self::assertTrue($result->without->total->isEqualTo(96));
        self::assertTrue($result->with->total->isEqualTo(106));
        $choices[$c] = '0';
        self::assertEquals($result->without, $terms->calculate($input->fill($data + ['decisions' => $choices])->toProfile()));
    }

    public function testTheProfileDeterminesWhetherATierOrPeriodActuallyCostsAnything(): void
    {
        $tier = '<IntervalloPrezzi><PREZZO>0</PREZZO><UNITA_MISURA>01</UNITA_MISURA>'
            . '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>514</CONSUMO_A></IntervalloPrezzi>';
        $free = str_replace('</ComponenteImpresa>', $tier . '</ComponenteImpresa>', $this->fee('120'));
        $terms = OfferSimulation::fromVersion($this->xml($free));
        self::assertInstanceOf(OfferEstimate::class, $terms->calculate($this->profile()));
        $larger = new ConsumptionProfile(BigDecimal::of(515), BigDecimal::zero(), BigDecimal::zero());
        self::assertInstanceOf(OfferScenarios::class, $terms->calculate($larger));
        $standard = str_replace('<TIPOLOGIA>02', '<TIPOLOGIA>01', $free);
        $period = '<IntervalloPrezzi><PREZZO>60</PREZZO><UNITA_MISURA>01</UNITA_MISURA>'
            . '<PeriodoValidita><DURATA>6</DURATA></PeriodoValidita></IntervalloPrezzi>';
        $extra = str_replace('</ComponenteImpresa>', $period . '</ComponenteImpresa>', $this->fee('100', 'B'));
        $terms = OfferSimulation::fromVersion($this->xml($standard . $extra));
        $result = $terms->calculate($this->profile());
        self::assertInstanceOf(OfferScenarios::class, $result);
        self::assertTrue($result->with->total->minus($result->without->total)->isEqualTo(80));
        self::assertInstanceOf(OfferEstimate::class, $terms->calculate($larger));
    }

    public function testHistoricalImpactChecksEachEditionAndPreservesTheCommonIndex(): void
    {
        $spread = EnergyXml::component('Spread', ['01' => '0.01']);
        $base = EnergyXml::component('Quota standard', ['' => '20'], '01');
        $old = EnergyXml::indexed('01', $spread . $base . $this->fee('96'));
        $new = EnergyXml::indexed('01', $spread . str_replace('>20<', '>0<', $base) . $this->fee('132'));
        $simulation = ImpactSimulation::fromVersions($old, $new);
        $key = array_key_first($simulation->options()->chargesToCheck);
        foreach ([null, BigDecimal::of('0.12')] as $price) {
            $result = $simulation->calculate($this->profile(), $price);
            self::assertInstanceOf(ImpactScenarios::class, $result);
            self::assertTrue($result->without->total->difference()->isEqualTo(-20));
            self::assertTrue($result->with->total->difference()->isEqualTo(16));
            self::assertEquals($result->with, $simulation->calculate($this->profile([$key => '1']), $price));
            self::assertEquals($result->without, $simulation->calculate($this->profile([$key => '0']), $price));
        }
    }

    public function testOneRenamedFeeHasOneChoiceButAmbiguousPairsStayExcluded(): void
    {
        $before = $this->xml($this->fee('96', 'Prima'));
        $after = $this->xml($this->fee('120', 'Dopo'));
        $impact = ImpactSimulation::fromVersions($before, $after);
        $fees = $impact->options()->chargesToCheck;
        self::assertCount(1, $fees);
        self::assertSame([], $impact->exclusions);
        $key = array_key_first($fees);
        self::assertSame(['Prima', 'Dopo'], array_column($fees[$key], 'name'));
        $pending = $impact->calculate($this->profile());
        self::assertInstanceOf(ImpactScenarios::class, $pending);
        self::assertTrue($pending->without->total->difference()->isZero());
        self::assertTrue($pending->with->total->difference()->isEqualTo(24));
        self::assertEquals($pending->with, $impact->calculate($this->profile([$key => '1'])));

        $two = $this->xml($this->fee('120', 'Dopo') . $this->fee('40', 'Altra'));
        $ambiguous = ImpactSimulation::fromVersions($before, $two);
        self::assertCount(3, $ambiguous->exclusions);
        self::assertSame([], $ambiguous->options()->chargesToCheck);
    }

    public function testAnUnmatchedChargeCannotRequireADateOrAChoiceForAPartialComparison(): void
    {
        $period = '<IntervalloPrezzi><PREZZO>60</PREZZO><UNITA_MISURA>01</UNITA_MISURA>'
            . '<PeriodoValidita><VALIDO_FINO>01/2027</VALIDO_FINO></PeriodoValidita></IntervalloPrezzi>';
        $fee = str_replace('</ComponenteImpresa>', $period . '</ComponenteImpresa>', $this->fee('120'));
        $impact = ImpactSimulation::fromVersions($this->xml(''), $this->xml($fee));
        self::assertSame(['unmatched'], array_column($impact->exclusions, 0));
        self::assertSame([], $impact->options()->chargesToCheck);
        self::assertFalse($impact->options()->needsStartMonth);
        self::assertTrue($impact->calculate($this->profile())->total->difference()->isZero());
    }

    public function testIncompleteQuotesStayOutOfTheRankingEvenAfterOtherSelections(): void
    {
        $price = EnergyXml::component('Energia', ['01' => '0.01'], type: '02');
        $rates = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.1')]);
        $terms = OfferSimulation::fromVersion(EnergyXml::indexed('01', $price . $this->fee('96')), $rates);
        $fee = array_key_last($terms->options()->chargesToCheck);
        $energy = $terms->options()->energyChoices[0];
        $pun = BigDecimal::of('0.1');
        $input = new ComparatorInput(new Validator(), null, true);
        $input->fill(['choices' => [10 => [$energy => '1', $fee => '0'], 11 => [$energy => '1', $fee => 'fake']]]);
        $quote = OfferQuote::calculate($terms, $this->profile(), $pun, $input->choices[11]);
        self::assertNull($quote->estimate);
        self::assertTrue($quote->scenarios?->with->total->isEqualTo('157.68'));
        $incomplete = OfferQuote::calculate($terms, $this->profile(), null, []);
        self::assertCount(3, $incomplete->reasons);
        self::assertNull($incomplete->scenarios);
        self::assertNull(OfferQuote::calculate($terms, $this->profile(), null, $input->choices[10])->estimate);
        self::assertNull(OfferQuote::calculate($terms, $this->profile(), $pun, [$fee => '1'])->estimate);
        self::assertTrue(OfferQuote::calculate($terms, $this->profile(), $pun, $input->choices[10])->estimate?->total->isEqualTo('61.68'));
    }
}
