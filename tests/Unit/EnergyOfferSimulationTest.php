<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\InspectionResult;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use InvalidArgumentException;
use LogicException;
use Yiisoft\Validator\Validator;

final class EnergyOfferSimulationTest extends Unit
{
    public function testAnnualAndMonthlyCostsUseAllThreeBandsAndOneCharge(): void
    {
        $price = EnergyXml::component('Prezzo fisso', ['01' => '0.175120', '02' => '0.188120', '03' => '0.158600']);
        $fee = EnergyXml::component('Canone', ['' => '216'], '01');
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('03', $price . $fee));
        self::assertTrue($offer->canCalculate());
        self::assertSame([], $offer->exclusions);
        $estimate = $offer->calculate((new SimulationInput(new Validator()))->toProfile());
        self::assertSame(['F1', 'F2', 'F3', 'annual'], array_column($estimate->lines, 'band'));
        self::assertSame('1.740,64 €', SimulationPresenter::money($estimate->energy));
        self::assertSame('216,00 €', SimulationPresenter::money($estimate->annualCharges));
        self::assertSame('1.956,64 €', SimulationPresenter::money($estimate->total));
        self::assertSame('163.05', (string) $estimate->monthlyAverage());

        $zero = BigDecimal::zero();
        $empty = $offer->calculate(new ConsumptionProfile($zero, $zero, $zero));
        self::assertTrue($empty->total->isEqualTo(216));
        self::assertTrue($empty->energy->isZero());
    }

    public function testMonthlyAverageIsComputedBeforeRoundingTheAnnualCost(): void
    {
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', EnergyXml::component('Prezzo', ['01' => '0.059'])));
        $estimate = $offer->calculate(new ConsumptionProfile(BigDecimal::one(), BigDecimal::zero(), BigDecimal::zero()));
        self::assertSame('0,06 €', SimulationPresenter::money($estimate->total));
        self::assertSame('0.00', (string) $estimate->monthlyAverage());
        self::assertNull($estimate->annualCharges);
    }

    public function testSingleOfferAndComparisonUseIdenticalCostsWithARepeatingIndexAverage(): void
    {
        $spread = EnergyXml::component('Spread', ['01' => '0.0088', '91' => '0.01']);
        $xml = EnergyXml::indexed('91', $spread . EnergyXml::component('Quota', ['' => '96'], '01'));
        $next = str_replace('0.0088', '0.0098', $xml);
        $profile = new ConsumptionProfile(BigDecimal::of(1000), BigDecimal::of('750.5'), BigDecimal::of('1249.5'));
        $price = BigDecimal::of('0.305')->toBigRational()->dividedBy(3);
        $estimate = OfferSimulation::fromVersion($xml)->calculate($profile, $price);
        $impact = ImpactSimulation::fromVersions($xml, $next, new InspectionResult('price'))->calculate($profile, $price);
        self::assertSame([null, 'Spread', null, 'Spread', 'Quota'], array_column($estimate->lines, 'component'));
        self::assertSame(['F1', 'F1', 'F23', 'F23', 'annual'], array_column($estimate->lines, 'band'));
        self::assertTrue($estimate->total->isEqualTo('429.8'));
        self::assertTrue($estimate->total->isEqualTo($impact->total->before));
        self::assertTrue($impact->total->difference()->isEqualTo(1));
        self::assertTrue(OfferSimulation::fromVersion($next)->calculate($profile, $price)->total->isEqualTo($impact->total->after));
    }

    public function testOneVersionIncludesItemsAbsentFromTheOtherVersion(): void
    {
        $energy = EnergyXml::component('Prezzo', ['01' => '0.1']);
        $extra = EnergyXml::component('Nuovo canone', ['' => '50'], '01');
        $first = EnergyXml::tariff('01', $energy);
        $second = EnergyXml::tariff('01', $energy . $extra);
        $profile = (new SimulationInput(new Validator()))->toProfile();
        $offer = OfferSimulation::fromVersion($second);
        $impact = ImpactSimulation::fromVersions($first, $second, new InspectionResult('price'));
        self::assertTrue($offer->calculate($profile)->total->isEqualTo(1050));
        self::assertSame([['unmatched', 'Nuovo canone']], $impact->exclusions);
        self::assertTrue($impact->calculate($profile)->total->after->isEqualTo(1000));
    }

    public function testSingleOfferRequiresAPriceForTheIndexIncludingExplicitZero(): void
    {
        $input = new SimulationInput(new Validator(), requireIndexPrice: true);
        $profile = ['f1' => '1000', 'f2' => '1200', 'f3' => '800'];
        foreach ([[], ['indexPrice' => ''], ['indexPrice' => '  '], ['indexPrice' => ['0.1']], ['indexMode' => 'difference']] as $invalid) {
            self::assertFalse($input->fill($profile + $invalid)->validate()->isValid());
        }
        self::assertTrue($input->fill($profile + ['indexPrice' => '0'])->validate()->isValid());
        $spread = EnergyXml::component('Spread', ['01' => '0.01']);
        $offer = OfferSimulation::fromVersion(EnergyXml::indexed('01', $spread));
        self::assertTrue($offer->calculate($input->toProfile(), $input->toIndexPrice())->total->isEqualTo(30));

        $this->expectException(InvalidArgumentException::class);
        $offer->calculate($input->toProfile());
    }

    public function testUnsupportedTariffsDoNotProduceZeroOrFeeOnlyEstimates(): void
    {
        $fee = EnergyXml::component('Canone', ['' => '96'], '01');
        $tier = EnergyXml::component('Energia', ['01' => '0.1'], extra: '<CONSUMO_DA>100</CONSUMO_DA>');
        $spread = EnergyXml::component('Spread', ['01' => '0.01']);
        foreach ([
            EnergyXml::tariff('01', $fee),
            EnergyXml::tariff('01', $fee . $tier),
            EnergyXml::tariff('01', $spread, offerType: '04'),
            EnergyXml::indexed('01', $fee),
            EnergyXml::indexed('01', $fee . $spread . $spread),
            EnergyXml::indexed('01', $spread, extra: '<COEFFICIENTE>1.1</COEFFICIENTE>'),
        ] as $xml) {
            $offer = OfferSimulation::fromVersion($xml);
            self::assertFalse($offer->canCalculate());
            self::assertNotEmpty(SimulationPresenter::exclusions($offer));
        }

        $this->expectException(LogicException::class);
        $offer->calculate((new SimulationInput(new Validator()))->toProfile(), BigDecimal::of('0.1'));
    }
}
