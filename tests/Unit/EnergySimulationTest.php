<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\InspectionComparator;
use App\Energy\Inspection\InspectionResult;
use App\Energy\Inspection\SimulationInput;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Test\Unit;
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
        self::assertSame('1.956,64 €', ImpactPresenter::money($result->total->before));
        self::assertSame('2.130,70 €', ImpactPresenter::money($result->total->after));
        self::assertSame('+174,06 €', ImpactPresenter::money($result->total->difference(), signed: true));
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
        self::assertSame('5,00 €', ImpactPresenter::money($result->total->before));
        self::assertSame('-2,00 €', ImpactPresenter::money($result->total->difference(), signed: true));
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
        self::assertSame('-12,00 €', ImpactPresenter::money($result->total->difference()));
        self::assertNull($result->energy->percentage());
    }

    public function testInvalidOrMissingConsumptionNeverFallsBackToExampleValues(): void
    {
        foreach (['', '-1', '0.0001', '1e4', '1000000000', '40 kWh', ['1'], null] as $value) {
            $input = (new SimulationInput(new Validator()))->fill(['f1' => $value, 'f2' => '1']);
            self::assertSame(['f1', 'f3'], array_keys($input->validate()->getErrorMessagesIndexedByProperty()));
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
            'unit' => EnergyXml::tariff('01', EnergyXml::component('Luce', ['' => '10'], '02')),
            'code' => EnergyXml::tariff('01', $rate, '0002-D1'),
            'unmatched' => EnergyXml::tariff('01', EnergyXml::component('Altro', ['01' => '1'])),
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

    public function testVariableVersionExcludesTheEntireOfferIncludingItsAnnualFee(): void
    {
        $old = EnergyXml::tariff('01', EnergyXml::component('Quota', ['' => '100'], '01')
            . EnergyXml::component('Luce', ['01' => '0.2']));
        $variable = str_replace('<TIPO_OFFERTA>01', '<TIPO_OFFERTA>02', $old);
        foreach ([$this->compare($old, $variable), $this->compare($variable, $old)] as $simulation) {
            self::assertFalse($simulation->canCalculate());
            self::assertSame([['variable', '']], $simulation->exclusions);
        }
    }

    public function testDiscountsTiersAndValidityRulesAreExcludedFromPartialTotals(): void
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
        $comparison = InspectionResult::modified((new InspectionComparator())->changes($before, $after));
        return ImpactSimulation::fromVersions($before, $after, $comparison);
    }
}
