<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use InvalidArgumentException;
use LogicException;
use Yiisoft\Validator\Validator;

final class EnergySimulationTest extends Unit
{
    public function testThreeBandsRoundOnlyAfterAddingAllDifferences(): void
    {
        $fixed = EnergyXml::component('QFC', ['' => '216'], '01');
        $before = EnergyXml::component('Prezzo fisso', ['01' => '0.175120', '02' => '0.188120', '03' => '0.158600']);
        $after = EnergyXml::component('Prezzo fisso', ['03' => '0.174460', '01' => '0.192632', '02' => '0.206932']);
        $scenario = $this->compare(EnergyXml::tariff('03', $before . $fixed), EnergyXml::tariff('03', $fixed . $after));
        self::assertSame([], $scenario->exclusions);
        $result = $scenario->calculate((new SimulationInput(new Validator()))->toProfile());

        self::assertSame(['F1', 'F2', 'F3', 'annual'], array_column($result->lines, 'band'));
        self::assertSame('70.048000', (string) $result->lines[0]->amount->difference());
        self::assertSame('56.436000', (string) $result->lines[1]->amount->difference());
        self::assertSame('47.580000', (string) $result->lines[2]->amount->difference());
        self::assertSame('1.956,64 €', SimulationPresenter::money($result->total->before));
        self::assertSame('2.130,70 €', SimulationPresenter::money($result->total->after));
        self::assertSame('+174,06 €', SimulationPresenter::money($result->total->difference(), signed: true));
        self::assertSame('14.51', (string) $result->total->monthlyDifference());
        self::assertSame('8.90', (string) $result->total->percentage());
        self::assertSame('10.00', (string) $result->energy->percentage());
    }

    public function testSingleRateAppliesEveryComponentToTheWholeProfile(): void
    {
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '12,5', 'f2' => '0', 'f3' => '7.5']);
        self::assertTrue($input->validate()->isValid());
        $fee = EnergyXml::component('Servizio', ['01' => '0.05']);
        $before = EnergyXml::tariff('01', EnergyXml::component('Prezzo', ['01' => '0.20']) . $fee);
        $after = EnergyXml::tariff('01', $fee . EnergyXml::component('Prezzo', ['01' => '0.10']));
        $result = $this->compare($before, $after)->calculate($input->toProfile());
        self::assertSame('F0', $result->lines[0]->band);
        self::assertSame('5,00 €', SimulationPresenter::money($result->total->before));
        self::assertSame('-2,00 €', SimulationPresenter::money($result->total->difference(), signed: true));
        self::assertSame('-40,00%', ImpactPresenter::percent($result->total));
    }

    public function testTwoRateTariffCombinesF2AndF3AndKeepsAllTwelveDecimalPlaces(): void
    {
        $old = EnergyXml::tariff('91', EnergyXml::component('Luce', ['01' => '0', '91' => '0']));
        $new = EnergyXml::tariff('91', EnergyXml::component('Luce', ['91' => '0.123456789012', '01' => '1']));
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '2', 'f2' => '3', 'f3' => '7']);
        $result = $this->compare($old, $new)->calculate($input->toProfile());
        self::assertSame(['F1', 'F23'], array_column($result->lines, 'band'));
        self::assertSame('3.234567890120', (string) $result->total->after);
        self::assertNull($result->total->percentage());
        self::assertSame('–', ImpactPresenter::percent($result->total));
    }

    public function testZeroConsumptionStillIncludesTheAnnualChargeOnce(): void
    {
        $price = EnergyXml::component('Luce', ['01' => '0.15']);
        $old = EnergyXml::tariff('01', $price . EnergyXml::component('Canone', ['' => '99'], '01'));
        $new = EnergyXml::tariff('01', $price . EnergyXml::component('Canone', ['' => '87'], '01'));
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '0', 'f2' => '0', 'f3' => '0']);
        self::assertTrue($input->validate()->isValid());
        $result = $this->compare($old, $new)->calculate($input->toProfile());
        self::assertSame('-12,00 €', SimulationPresenter::money($result->total->difference()));
        self::assertNull($result->energy->percentage());
    }

    public function testInvalidOrMissingConsumptionNeverFallsBackToExampleValues(): void
    {
        foreach (['', '-1', '0.0001', '1e4', '1000000000', '40 kWh', ['1'], null] as $value) {
            $input = (new SimulationInput(new Validator()))->fill(['f1' => $value, 'f2' => '1']);
            self::assertSame(['f1', 'f3'], array_keys($input->validate()->getErrorMessagesIndexedByProperty()));
        }
    }

    public function testIndexPriceIsOptionalAndZeroIsAnExplicitPrice(): void
    {
        $input = new SimulationInput(new Validator());
        $profile = ['f1' => '1200', 'f2' => '900', 'f3' => '900'];
        foreach (['0' => '0', ' 0,100 ' => '0.100', '0.123456789012' => '0.123456789012'] as $value => $price) {
            $input->fill($profile + ['indexPrice' => (string) $value]);
            self::assertTrue($input->validate()->isValid());
            self::assertSame($price, (string) $input->toIndexPrice());
        }
        foreach ([$profile, $profile + ['indexPrice' => '  ']] as $data) {
            self::assertTrue($input->fill($data)->validate()->isValid());
            self::assertNull($input->toIndexPrice());
        }
        foreach (['-1', '100', '1e-1', '0.1234567890123', '0,1.2', '0,', '0,1 €', ['0.1'], null] as $value) {
            $input->fill($profile + ['indexPrice' => $value]);
            self::assertSame(['indexPrice'], array_keys($input->validate()->getErrorMessagesIndexedByProperty()));
        }
    }

    public function testAmbiguousAndUnsupportedComponentsCannotBeCountedAsZero(): void
    {
        $rate = EnergyXml::component('Luce', ['01' => '1']);
        $old = EnergyXml::tariff('01', $rate);
        $examples = [
            'duplicate' => EnergyXml::tariff('01', $rate . $rate),
            'invalid' => EnergyXml::tariff('01', EnergyXml::component('Luce', ['01' => ''])),
            'bands' => EnergyXml::tariff('03', $rate),
            'incompatible' => EnergyXml::tariff('91', EnergyXml::component('Luce', ['01' => '1', '91' => '2'])),
            'unsupported_bands' => EnergyXml::tariff('07', EnergyXml::component('Luce', ['07' => '1', '08' => '2'])),
            'variable' => EnergyXml::tariff('01', $rate . '<RiferimentiPrezzoEnergia/>'),
            'unit' => EnergyXml::tariff('01', EnergyXml::component('Luce', ['' => '10'], '06')),
            'code' => EnergyXml::tariff('01', $rate, '0002-D1'),
            'unmatched' => EnergyXml::tariff('01', EnergyXml::component('Altro', ['01' => '1'], area: '06')),
        ];
        foreach ($examples as $reason => $xml) {
            $simulation = $this->compare($old, $xml);
            self::assertFalse($simulation->canCalculate(), $reason);
            self::assertSame($reason, $simulation->exclusions[0][0]);
        }

        $this->expectException(LogicException::class);
        $simulation->calculate((new SimulationInput(new Validator()))->toProfile());
    }

    public function testDuplicateBandsAndRepeatedRatePlansAreAmbiguous(): void
    {
        $rate = EnergyXml::component('Luce', ['01' => '1']);
        $old = EnergyXml::tariff('01', $rate);
        $repeatedBand = str_replace('<IntervalloPrezzi>', '<IntervalloPrezzi><FASCIA_COMPONENTE>01</FASCIA_COMPONENTE>', $old);
        $plan = '<TipoPrezzo><TIPOLOGIA_FASCE>03</TIPOLOGIA_FASCE></TipoPrezzo>';
        $twoRates = str_replace('</ComponenteImpresa>', '<IntervalloPrezzi><FASCIA_COMPONENTE>01</FASCIA_COMPONENTE>'
            . '<PREZZO>2</PREZZO><UNITA_MISURA>03</UNITA_MISURA></IntervalloPrezzi></ComponenteImpresa>', $old);
        foreach ([$twoRates, $repeatedBand, EnergyXml::tariff('01', $rate . $plan)] as $after) {
            self::assertFalse($this->compare($old, $after)->canCalculate());
        }
    }

    public function testChangingFromFixedToVariableExcludesTheEntireOfferIncludingItsAnnualFee(): void
    {
        $old = EnergyXml::tariff('01', EnergyXml::component('Quota', ['' => '100'], '01')
            . EnergyXml::component('Luce', ['01' => '0.2']));
        $variable = str_replace('<TIPO_OFFERTA>01', '<TIPO_OFFERTA>02', $old);
        foreach ([$this->compare($old, $variable), $this->compare($variable, $old)] as $simulation) {
            self::assertFalse($simulation->canCalculate());
            self::assertSame([['variable', '']], $simulation->exclusions);
        }
    }

    public function testIndexedOfferIsolatesSpreadAndAnnualChargesAtTheSameIndex(): void
    {
        $before = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.008800'])
            . EnergyXml::component('Quota', ['' => '96'], '01'), extra: '<COEFFICIENTE>1</COEFFICIENTE><ALTRO>PUN</ALTRO>');
        $after = EnergyXml::indexed('01', EnergyXml::component('Quota', ['' => '108'], '01')
            . EnergyXml::component('Spread', ['01' => '0.011800']), extra: '<ALTRO>PUN</ALTRO><COEFFICIENTE>1.00</COEFFICIENTE>');
        $simulation = $this->compare($before, $after);
        self::assertSame('12', $simulation->index->code);
        self::assertSame([], $simulation->exclusions);
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '1200', 'f2' => '900', 'f3' => '900']);
        $result = $simulation->calculate($input->toProfile());
        self::assertSame('9.000000', (string) $result->energy->difference());
        self::assertSame('12', (string) $result->annualCharges->difference());
        self::assertSame('21.000000', (string) $result->total->difference());
        self::assertSame('1.75', (string) $result->total->monthlyDifference());
        self::assertNull($result->indexPrice);

        $estimate = $simulation->calculate($input->toProfile(), BigDecimal::of('0.100'));
        self::assertSame([null, 'Spread', 'Quota'], array_column($estimate->lines, 'component'));
        self::assertTrue($estimate->lines[0]->amount->before->isEqualTo(300));
        self::assertTrue($estimate->lines[0]->amount->difference()->isZero());
        self::assertSame('326,40 €', SimulationPresenter::money($estimate->energy->before));
        self::assertSame('335,40 €', SimulationPresenter::money($estimate->energy->after));
        self::assertSame('422,40 €', SimulationPresenter::money($estimate->total->before));
        self::assertSame('443,40 €', SimulationPresenter::money($estimate->total->after));
        self::assertTrue($estimate->total->difference()->isEqualTo($result->total->difference()));
        self::assertSame('4.97', (string) $estimate->total->percentage());

        $zero = $input->fill(['f1' => '0', 'f2' => '0', 'f3' => '0'])->toProfile();
        self::assertTrue($simulation->calculate($zero)->total->difference()->isEqualTo(12));
        self::assertTrue($this->compare($before, $before)->calculate($zero)->total->difference()->isZero());
        self::assertTrue($simulation->calculate($zero, BigDecimal::of('0.1'))->total->before->isEqualTo(96));
    }

    public function testManualIndexAppliesOnceToEachBandWithNoRounding(): void
    {
        $profile = (new SimulationInput(new Validator()))->fill(['f1' => '2', 'f2' => '3', 'f3' => '7.5'])->toProfile();
        $price = BigDecimal::of('0.123456789012');
        foreach (['91' => ['01' => '0', '91' => '0'], '03' => ['01' => '0', '02' => '0', '03' => '0']] as $type => $rates) {
            $before = EnergyXml::indexed((string) $type, EnergyXml::component('Spread', $rates));
            $rates['01'] = '0.01';
            $after = EnergyXml::indexed((string) $type, EnergyXml::component('Spread', $rates));
            $simulation = $this->compare($before, $after);
            $estimate = $simulation->calculate($profile, $price);
            self::assertCount(2 * count($rates), $estimate->lines);
            self::assertSame('1.5432098626500', (string) $estimate->total->before);
            self::assertTrue($estimate->total->difference()->isEqualTo('0.02'));
            self::assertNull($simulation->calculate($profile, BigDecimal::zero())->total->percentage());
        }
    }

    public function testUnchangedNonUnitCoefficientAllowsDifferencesOnly(): void
    {
        $xml = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.01']), extra: '<COEFFICIENTE>1.1</COEFFICIENTE>');
        $simulation = $this->compare($xml, $xml);
        self::assertTrue($simulation->canCalculate());
        self::assertFalse($simulation->index->allowsManualPrice());

        $this->expectException(InvalidArgumentException::class);
        $simulation->calculate((new SimulationInput(new Validator()))->toProfile(), BigDecimal::of('0.10'));
    }

    public function testIndexedBandsUseTheSameConsumptionAndPreservePrecisionForDecreases(): void
    {
        $input = (new SimulationInput(new Validator()))->fill(['f1' => '2', 'f2' => '3', 'f3' => '7']);
        $before = EnergyXml::indexed('91', EnergyXml::component('SPREAD', ['01' => '0.02', '91' => '0.03']));
        $after = EnergyXml::indexed('91', EnergyXml::component('SPREAD', ['91' => '0.012345678901', '01' => '0.01']));
        $result = $this->compare($before, $after)->calculate($input->toProfile());
        self::assertSame(['F1', 'F23'], array_column($result->lines, 'band'));
        self::assertSame('-0.196543210990', (string) $result->total->difference());
        self::assertNull($result->annualCharges);

        $before = EnergyXml::indexed('03', EnergyXml::component('Spread sul PUN', ['01' => '0', '02' => '0', '03' => '0']));
        $after = EnergyXml::indexed('03', EnergyXml::component('Spread sul PUN', ['03' => '0.03', '01' => '0.01', '02' => '0.02']));
        $result = $this->compare($before, $after)->calculate($input->toProfile());
        self::assertSame('0.29', (string) $result->total->difference());
    }

    public function testUncertainOrChangedIndexRulesPreventEvenAPartialEstimate(): void
    {
        $parts = EnergyXml::component('SPREAD', ['01' => '0.01']) . EnergyXml::component('Quota', ['' => '100'], '01');
        $old = EnergyXml::indexed('01', $parts, extra: '<COEFFICIENTE>1</COEFFICIENTE>');
        $scenarios = [
            'index_changed' => EnergyXml::indexed('01', $parts, '01', '<COEFFICIENTE>1</COEFFICIENTE>'),
            'coefficient' => EnergyXml::indexed('01', $parts, extra: '<COEFFICIENTE>1.1</COEFFICIENTE>'),
            'index_bands' => EnergyXml::indexed('03', $parts, extra: '<COEFFICIENTE>1</COEFFICIENTE>'),
            'variable' => EnergyXml::tariff('01', $parts),
        ];
        foreach ($scenarios as $reason => $after) {
            $simulation = $this->compare($old, $after);
            self::assertFalse($simulation->canCalculate());
            self::assertSame($reason, $simulation->exclusions[0][0]);
        }
        $changed = $this->compare($old, EnergyXml::indexed('01', $parts, extra: '<COEFFICIENTE>1</COEFFICIENTE><ALTRO>Altro</ALTRO>'));
        self::assertTrue($changed->canCalculate());
        self::assertTrue($changed->index->allowsPunHistory());
        $other = EnergyXml::indexed('01', $parts, '99', '<ALTRO>A</ALTRO>');
        self::assertFalse($this->compare($other, str_replace('>A<', '>B<', $other))->canCalculate());
        foreach ([
            EnergyXml::tariff('01', $parts, offerType: '02'),
            EnergyXml::indexed('01', $parts, ''),
            EnergyXml::indexed('01', $parts, '99'),
            EnergyXml::indexed('01', $parts, '02'),
            EnergyXml::indexed('01', $parts, '77'),
            EnergyXml::indexed('01', $parts . '<RiferimentiPrezzoEnergia><IDX_PREZZO_ENERGIA>12</IDX_PREZZO_ENERGIA></RiferimentiPrezzoEnergia>'),
            EnergyXml::indexed('01', $parts, extra: '<IDX_PREZZO_ENERGIA>12</IDX_PREZZO_ENERGIA>'),
            EnergyXml::indexed('01', $parts, extra: '<COEFFICIENTE>abc</COEFFICIENTE>'),
            EnergyXml::indexed('01', $parts, extra: '<COEFFICIENTE>1</COEFFICIENTE><COEFFICIENTE>1</COEFFICIENTE>'),
        ] as $invalid) {
            self::assertFalse($this->compare($invalid, $invalid)->canCalculate());
        }
    }

    public function testRenamedComponentsArePairedOnlyWhenTheStructuredMatchIsUnique(): void
    {
        $a = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.01']), extra: EnergyXml::PUN_DESCRIPTION);
        $b = EnergyXml::indexed('01', EnergyXml::component('Contributo', ['01' => '0.02']), extra: '<ALTRO>PUN</ALTRO>');
        $impact = $this->compare($a, $b);
        self::assertSame([], $impact->exclusions);
        $result = $impact->calculate((new SimulationInput(new Validator()))->toProfile(), BigDecimal::of('0.1'));
        self::assertTrue($result->total->difference()->isEqualTo(100));
        self::assertSame([null, 'Spread → Contributo'], array_column($result->lines, 'component'));

        $a = EnergyXml::indexed('01', EnergyXml::component('A', ['01' => '0.01']) . EnergyXml::component('B', ['01' => '0.02']));
        $b = str_replace(['>A<', '>B<'], ['>C<', '>D<'], $a);
        self::assertFalse($this->compare($a, $b)->canCalculate());
    }

    public function testIndexedOffersRequireUsableConsumptionRatesEvenIfAFeeIsPresent(): void
    {
        $fee = EnergyXml::component('Canone', ['' => '96'], '01');
        $spread = EnergyXml::component('SPREAD', ['01' => '0.01']);
        foreach ([
            '',
            $spread . $spread,
            str_replace('<TIPOLOGIA>01', '<TIPOLOGIA>XX', $spread),
            str_replace('<MACROAREA>04', '<MACROAREA>99', $spread),
            EnergyXml::component('SPREAD %', ['01' => '0.1'], '06'),
            EnergyXml::component('Spread', ['01' => '1'], '06'),
            EnergyXml::component('Spread', ['02' => '0.1']),
            EnergyXml::component('Spread', ['01' => '0.1'], extra: '<CONSUMO_DA>0</CONSUMO_DA>'),
            EnergyXml::component('Spread', ['01' => '0.1'], extra: '<PeriodoValidita><DURATA>3</DURATA></PeriodoValidita>'),
        ] as $unusable) {
            $xml = EnergyXml::indexed('01', $unusable . $fee);
            self::assertFalse($this->compare($xml, $xml)->canCalculate(), $unusable);
        }
        self::assertFalse($this->compare(EnergyXml::indexed('01', $spread . $fee), EnergyXml::indexed('01', $fee))->canCalculate());
    }

    public function testOtherConsumptionChargesAndDiscountsAreReportedSeparatelyFromTheSpread(): void
    {
        $before = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.02'])
            . EnergyXml::component('Capacità', ['01' => '0.01']));
        $after = EnergyXml::indexed('01', EnergyXml::component('Spread', ['01' => '0.01'])
            . EnergyXml::component('Capacità', ['01' => '0.03']) . '<Sconto><NOME>Bonus</NOME></Sconto>');
        $simulation = $this->compare($before, $after);
        self::assertSame([['discount', 'Bonus']], $simulation->exclusions);
        $result = $simulation->calculate((new SimulationInput(new Validator()))->toProfile());
        self::assertSame(['Spread', 'Capacità'], array_column($result->lines, 'component'));
        self::assertSame('100.00', (string) $result->total->difference());
        $estimate = $simulation->calculate((new SimulationInput(new Validator()))->toProfile(), BigDecimal::of('0.10'));
        self::assertTrue($estimate->total->before->isEqualTo(1300));
        self::assertTrue($estimate->total->after->isEqualTo(1400));
    }

    public function testIncompleteDiscountsTiersAndValidityRulesAreExcludedFromPartialTotals(): void
    {
        $tier = '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>500</CONSUMO_A>';
        $period = '<PeriodoValidita><DURATA>6</DURATA></PeriodoValidita>';
        $parts = EnergyXml::component('A', ['01' => '0.15'], extra: $tier)
            . EnergyXml::component('B', ['01' => '0.17'], extra: $period)
            . '<Sconto><NOME>Bonus</NOME></Sconto><ComponentiRegolate><CODICE>01</CODICE></ComponentiRegolate>';
        $a = EnergyXml::tariff('01', $parts . EnergyXml::component('Quota', ['' => '100'], '01'));
        $b = EnergyXml::tariff('01', $parts . EnergyXml::component('Quota', ['' => '112'], '01'));

        $simulation = $this->compare($a, $b);
        self::assertTrue($simulation->canCalculate());
        self::assertSame(['tier', 'period', 'discount', 'regulated'], array_column($simulation->exclusions, 0));
        $result = $simulation->calculate((new SimulationInput(new Validator()))->toProfile());
        self::assertCount(1, $result->lines);
        self::assertNull($result->energy);
        self::assertSame('12', (string) $result->total->difference());
    }

    private function compare(string $before, string $after): ImpactSimulation
    {
        // Isola gli abbinamenti e le variazioni di spread con una perdita pubblicata pari a zero.
        $tariffs = new TariffRates('2026-12-25', ['lambda' => BigDecimal::zero()]);
        return ImpactSimulation::fromVersions($before, $after, $tariffs);
    }
}
