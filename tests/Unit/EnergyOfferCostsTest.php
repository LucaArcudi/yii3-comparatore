<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationOptions;
use App\Energy\Offer\SimulationPresenter;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use InvalidArgumentException;
use Yiisoft\Validator\Validator;

final class EnergyOfferCostsTest extends Unit
{
    public function testIndexIsChargedOnceRegardlessOfTheNamesOfStandardCharges(): void
    {
        $rates = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.1')]);
        $spread = EnergyXml::component('Spread', ['01' => '0.0143']);
        $green = EnergyXml::component('Corrispettivo Energia Verde', ['01' => '0.0036']);
        $fee = EnergyXml::component('Canone', ['' => '168'], '01');
        foreach (['02', '04', '06'] as $area) {
            $parts = str_replace('<MACROAREA>04', '<MACROAREA>' . $area, $spread) . $green . $fee;
            $simulation = OfferSimulation::fromVersion(EnergyXml::indexed('01', $parts), $rates);
            self::assertSame([], $simulation->exclusions);
            $result = $simulation->calculate($this->profile(), BigDecimal::of('0.1'));
            self::assertSame([null, 'Spread', 'Corrispettivo Energia Verde', 'Canone'], array_column($result->lines, 'component'));
            self::assertTrue($result->total->isEqualTo('551.7'));
        }
        $unclear = EnergyXml::component('Prezzo non identificato', ['01' => '0.12']);
        $simulation = OfferSimulation::fromVersion(EnergyXml::indexed('01', $spread . $unclear), $rates);
        self::assertSame([], $simulation->exclusions);
        self::assertTrue($simulation->calculate($this->profile(), BigDecimal::of('0.1'))->total->isEqualTo('732.9'));
        self::assertTrue(OfferSimulation::fromVersion(EnergyXml::indexed('01', $unclear))->canCalculate());
    }

    public function testGreenEnergyIsStandardOrOptionalBasedOnTheTypeInBothSimulations(): void
    {
        $spread = EnergyXml::component('Prezzo quota energia', ['01' => '0.0165']);
        $standard = EnergyXml::component('100% energia verde CO2FREE', ['01' => '0.00385'], area: '06');
        $option = EnergyXml::component('Energia Verde', ['01' => '0.013'], area: '06', type: '02');
        $a = EnergyXml::indexed('01', $spread . $standard . $option);
        $b = EnergyXml::indexed('01', $spread . $standard . str_replace('0.013', '0.014', $option));
        $offer = OfferSimulation::fromVersion($a);
        $impact = $this->compare($a, $b);
        self::assertSame(['green'], $offer->options()->conditions);
        self::assertSame(['green'], $impact->options()->conditions);
        $input = new SimulationInput(new Validator(), options: $offer->options());
        $price = BigDecimal::of('0.10');
        foreach ([[[], '361.05', 0], [['green'], '400.05', 3]] as [$selected, $expected, $difference]) {
            $input->fill(['f1' => '1200', 'f2' => '900', 'f3' => '900', 'conditions' => $selected]);
            self::assertTrue($input->validate()->isValid());
            $result = $offer->calculate($input->toProfile(), $price);
            $comparison = $impact->calculate($input->toProfile(), $price);
            self::assertTrue($result->total->isEqualTo($expected));
            self::assertTrue($result->total->isEqualTo($comparison->total->before));
            self::assertTrue($comparison->total->difference()->isEqualTo($difference));
        }
        self::assertFalse(OfferSimulation::fromVersion(EnergyXml::indexed('01', $option))->canCalculate());
    }

    public function testOptionalPriceCannotSilentlyLeaveJustTheIndexOrTheFee(): void
    {
        $xml = EnergyXml::indexed('01', EnergyXml::component('Servizio', ['' => '65'], '01')
            . EnergyXml::component('Quota', ['01' => '0.01'], type: '02')
            . EnergyXml::component('Potenza', ['' => '18'], '02', type: '02'));
        $offer = OfferSimulation::fromVersion($xml);
        $input = new SimulationInput(new Validator(), options: $offer->options());
        [$energy, $power] = array_keys($input->options->chargesToCheck);
        $data = ['f1' => '100', 'f2' => '0', 'f3' => '0'];
        self::assertFalse($input->fill($data)->validate()->isValid());
        self::assertFalse($input->fill($data + ['decisions' => [$power => '1'], 'power' => '3'])->validate()->isValid());
        self::assertFalse($input->fill($data + ['decisions' => [$energy => '1', $power => '1']])->validate()->isValid());
        self::assertTrue($input->fill($data + ['decisions' => [$energy => '1', $power => '0']])->validate()->isValid());
        self::assertTrue($offer->calculate($input->toProfile(), BigDecimal::of('0.10'))->total->isEqualTo(76));
        self::assertTrue($input->fill($data + ['decisions' => [$energy => '1', $power => '1'], 'power' => '3'])->validate()->isValid());
        self::assertTrue($offer->calculate($input->toProfile(), BigDecimal::of('0.10'))->total->isEqualTo(130));

        $this->expectException(InvalidArgumentException::class);
        $this->compare($xml, $xml)->calculate($this->profile(), BigDecimal::of('0.1'));
    }

    public function testPowerIsNotAnEnergyPriceAndHasNoImplicitDefault(): void
    {
        $power = EnergyXml::component('Quota potenza', ['' => '18'], '02');
        self::assertFalse(OfferSimulation::fromVersion(EnergyXml::tariff('01', $power))->canCalculate());
        $energy = EnergyXml::component('Energia', ['01' => '0.12']);
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', $energy . $power));
        $input = new SimulationInput(new Validator(), options: $offer->options());
        $values = ['f1' => '0', 'f2' => '0', 'f3' => '0'];
        foreach (['', '0', '0,000', '-1', '1e3', '4.0025', ['3'], null] as $invalid) {
            self::assertFalse($input->fill($values + ['power' => $invalid])->validate()->isValid());
        }
        self::assertTrue($input->fill($values + ['power' => '4,5'])->validate()->isValid());
        $result = $offer->calculate($input->toProfile());
        self::assertTrue($result->energy->isZero());
        self::assertNull($result->annualCharges);
        self::assertTrue($result->powerCharges->isEqualTo(81));
        self::assertTrue($result->total->isEqualTo(81));

        $this->expectException(InvalidArgumentException::class);
        $offer->calculate($this->profile());
    }

    public function testPowerLimitsOnlyWarnAndZeroLimitsAreIgnored(): void
    {
        $terms = EnergyXml::component('Prezzo', ['01' => '0.2'])
            . '<CaratteristicheOfferta><POTENZA_MIN>0</POTENZA_MIN><POTENZA_MAX>0</POTENZA_MAX></CaratteristicheOfferta>';
        $first = EnergyXml::tariff('01', $terms);
        self::assertFalse(OfferSimulation::fromVersion($first)->options()->needsPower());
        $second = str_replace('MIN>0', 'MIN>6.0', $first);
        $comparison = $this->compare($first, $second);
        $input = new SimulationInput(new Validator(), options: $comparison->options());
        self::assertTrue($input->options->needsPower());
        self::assertFalse($input->options->powerCharge);
        $input->power = '4.5';
        $profile = $input->toProfile();
        self::assertSame(['B · Potenza sotto il minimo di 6 kW.'], SimulationPresenter::profileWarnings($input, $profile, ['A', 'B']));
        self::assertTrue($comparison->calculate($profile)->total->difference()->isZero());
        $input->power = '6';
        self::assertSame([], SimulationPresenter::profileWarnings($input, $input->toProfile(), ['A', 'B']));
    }

    public function testAnnualConsumptionLimitsDoNotChangeThePrice(): void
    {
        $terms = EnergyXml::component('Prezzo', ['01' => '0.2'])
            . '<CaratteristicheOfferta><CONSUMO_MIN>1000</CONSUMO_MIN><CONSUMO_MAX>2000</CONSUMO_MAX></CaratteristicheOfferta>';
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', $terms));
        $input = new SimulationInput(new Validator(), options: $offer->options());
        self::assertFalse($input->options->needsPower());
        self::assertFalse($input->options->tiers);
        foreach (['499.9' => 'consumption_min', '500' => null, '1500' => null, '1500.1' => 'consumption_max'] as $quantity => $violation) {
            $profile = $input->fill(['f1' => '500', 'f2' => (string) $quantity, 'f3' => '0'])->toProfile();
            $total = $profile->kwh();
            self::assertSame($violation, array_key_first($offer->limits->violations($profile)));
            self::assertTrue($offer->calculate($profile)->total->isEqualTo($total->multipliedBy('0.2')));
        }
    }

    public function testFirstYearSeparatesActivationAndAppliesOnlySelectedConditions(): void
    {
        $parts = EnergyXml::component('Prezzo', ['01' => '0.2']) . EnergyXml::component('Attivazione', ['' => '30'], '05')
            . EnergyXml::discount('Benvenuto', '10', unit: '05') . EnergyXml::discount('Mail', '6', '01')
            . EnergyXml::discount('Entrambe', '15', '03')
            . EnergyXml::discount('SEPA', '24', '99', requirement: 'Domiciliazione bancaria');
        $simulation = OfferSimulation::fromVersion(EnergyXml::tariff('01', $parts));
        $confirm = array_key_first($simulation->options()->confirmations);
        self::assertSame(['email', 'debit', $confirm], $simulation->options()->conditions);
        $input = new SimulationInput(new Validator(), options: $simulation->options());
        $values = ['f1' => '100', 'f2' => '900', 'f3' => '0'];
        foreach ([['', 220], [['email'], 214], [['debit'], 220], [['email', 'debit'], 199], [[$confirm], 196], [['email', 'debit', $confirm], 175]] as [$selected, $expected]) {
            self::assertTrue($input->fill($values + ['conditions' => $selected])->validate()->isValid());
            $result = $simulation->calculate($input->toProfile());
            self::assertTrue($result->total->isEqualTo($expected));
            self::assertTrue($result->energy->isEqualTo(200));
            self::assertTrue($result->oneOffCharges->isEqualTo(30));
            self::assertTrue($result->beforeDiscountsAndOneOffs()->isEqualTo(200));
            self::assertTrue($result->discounts->isEqualTo($expected - 230));
        }
        foreach (['email', ['gas'], [['debit']], ['debit' => 'email']] as $invalid) {
            self::assertFalse($input->fill($values + ['conditions' => $invalid])->validate()->isValid());
        }
    }

    public function testCodesDecideDiscountsEvenWithContradictoryOrUnfamiliarText(): void
    {
        $parts = EnergyXml::component('Energia', ['01' => '0.2'])
            . EnergyXml::discount('Sconto SDD', '10', '00', extra: '<DESCRIZIONE>Solo sui primi 840 kWh</DESCRIZIONE>')
            . EnergyXml::discount('Web', '8', '02', requirement: 'Descrizione modificabile')
            . EnergyXml::discount('Digitale', '4', '01', requirement: 'Invio elettronico')
            . EnergyXml::discount('Combinato', '2', '03', requirement: 'Vedi contratto');
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', $parts));
        $input = new SimulationInput(new Validator(), options: $offer->options());
        self::assertSame(['online', 'email', 'debit'], $input->options->conditions);
        self::assertSame([], $offer->exclusions);
        foreach ([[[], 190], [['debit'], 190], [['online'], 182], [['email'], 186], [['email', 'debit'], 184]] as [$selected, $expected]) {
            $input->fill(['f1' => '1000', 'f2' => '0', 'f3' => '0', 'conditions' => $selected]);
            self::assertTrue($input->validate()->isValid());
            self::assertTrue($offer->calculate($input->toProfile())->total->isEqualTo($expected));
        }
    }

    public function testEachOtherDiscountRequiresItsOwnExplicitConfirmationEvenAcrossEditions(): void
    {
        $parts = EnergyXml::component('Luce', ['01' => '0.1'])
            . EnergyXml::discount('Premio', '20', '99', requirement: 'Domiciliazione bancaria')
            . EnergyXml::discount('Partner', '10', '99', requirement: 'Domiciliazione bancaria');
        $a = EnergyXml::tariff('01', $parts);
        $b = str_replace('Domiciliazione bancaria', 'Nuova condizione', $a);
        $comparison = $this->compare($a, $b);
        $input = new SimulationInput(new Validator(), options: $comparison->options());
        self::assertCount(4, $input->options->confirmations);
        $key = array_key_first(OfferSimulation::fromVersion($a)->options()->confirmations);
        $data = ['f1' => '1000', 'f2' => '0', 'f3' => '0'];
        self::assertFalse($input->fill($data + ['conditions' => ['debit']])->validate()->isValid());
        self::assertFalse($input->fill($data + ['conditions' => ['discount-unknown']])->validate()->isValid());
        self::assertTrue($input->fill($data + ['conditions' => [$key]])->validate()->isValid());
        $result = $comparison->calculate($input->toProfile());
        self::assertTrue($result->total->before->isEqualTo(80));
        self::assertTrue($result->total->after->isEqualTo(100));
        self::assertCount(2, $this->compare($a, $a)->options()->confirmations);
    }

    public function testDiscountOnOneBandAndItsRemovalUseTheSameAnnualProfile(): void
    {
        $terms = EnergyXml::component('Prezzo', ['01' => '0.2', '02' => '0.19', '03' => '0.18']);
        $discount = EnergyXml::discount('Promozione', '0.015', unit: '03', extra: '<CODICE_COMPONENTE_FASCIA>11</CODICE_COMPONENTE_FASCIA><PeriodoValidita><DURATA>4</DURATA></PeriodoValidita>');
        $a = EnergyXml::tariff('03', $terms . $discount);
        $b = EnergyXml::tariff('03', $terms);
        $key = array_key_first(OfferSimulation::fromVersion($a)->options()->discountsToCheck);
        $confirmed = $this->profile()->withDecisions([$key], true);
        $impact = $this->compare($a, $b)->calculate($confirmed);
        self::assertTrue($impact->discounts->before->isEqualTo(-6));
        self::assertTrue($impact->beforeDiscountsAndOneOffs()->difference()->isZero());
        self::assertTrue($impact->total->difference()->isEqualTo(6));
        self::assertTrue($impact->total->before->isEqualTo(OfferSimulation::fromVersion($a)->calculate($confirmed)->total));
        self::assertTrue($this->compare($b, $a)->calculate($confirmed)->total->difference()->isEqualTo(-6));
    }

    public function testIneligibleOrAmbiguousDiscountsAreVisibleAndNeverSubtracted(): void
    {
        $price = EnergyXml::component('Prezzo', ['01' => '0.10']);
        $bonus = EnergyXml::discount('Premio', '60');
        foreach ([
            $bonus . $bonus,
            str_replace('VALIDITA>02', 'VALIDITA>03', $bonus),
            str_replace('IVA_SCONTO>01', 'IVA_SCONTO>02', $bonus),
            str_replace('MISURA>01', 'MISURA>06', $bonus),
            str_replace('PREZZO>60', 'PREZZO>-60', $bonus),
            EnergyXml::discount('Premio', '60', '04'),
            EnergyXml::discount('Premio', '60', '99', requirement: '   '),
            EnergyXml::discount('Premio', '60', '99'),
        ] as $invalid) {
            $xml = EnergyXml::tariff('01', $price . $invalid);
            $offer = OfferSimulation::fromVersion($xml);
            self::assertSame([['discount', 'Premio']], array_values($offer->exclusions));
            self::assertNull($offer->calculate($this->profile())->discounts);
            $scenario = $this->compare(EnergyXml::tariff('01', $price . $bonus), $xml);
            self::assertTrue($scenario->calculate($this->profile())->total->difference()->isZero());
        }
    }

    public function testTiersUseTheTotalAcrossBandsAndNeverRepeatTheIndex(): void
    {
        $base = EnergyXml::component('Spread', ['01' => '0.023', '02' => '0.023', '03' => '0.023']);
        $steps = '';
        foreach (['01', '02', '03'] as $band) {
            $steps .= $this->interval('0.018', '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>2200</CONSUMO_A>', $band);
            $steps .= $this->interval('0.023', '<CONSUMO_DA>2201</CONSUMO_DA>', $band);
        }
        $a = EnergyXml::indexed('03', $this->addIntervals($base, $steps));
        $b = EnergyXml::indexed('03', str_replace('2200', '2000', str_replace('2201', '2001', $this->addIntervals($base, $steps))));
        $simulation = OfferSimulation::fromVersion($a);
        self::assertTrue($simulation->options()->tiers);
        $price = BigDecimal::of('0.1');
        $result = $simulation->calculate($this->profile(), $price);
        self::assertCount(6, $result->lines);
        self::assertTrue($result->total->isEqualTo(358));
        self::assertTrue($result->lines[1]->amount->isEqualTo('23.2'));
        $impact = $this->compare($a, $b)->calculate($this->profile(), $price);
        self::assertTrue($impact->total->before->isEqualTo($result->total));
        self::assertTrue($impact->total->difference()->isEqualTo(1));
    }

    public function testPriceFallbackCoversGapsAndFractionalKwhAndSelectsOneAnnualFee(): void
    {
        $tier = '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>500</CONSUMO_A>';
        $energy = $this->addIntervals(
            EnergyXml::component('Energia', ['01' => '0.3']),
            $this->interval('0.1', $tier) . $this->interval('0.2', '<CONSUMO_DA>1001</CONSUMO_DA>'),
        );
        $fee = $this->addIntervals(
            EnergyXml::component('Canone', ['' => '120'], '01'),
            '<IntervalloPrezzi><PREZZO>60</PREZZO><UNITA_MISURA>01</UNITA_MISURA>' . $tier . '</IntervalloPrezzi>',
        );
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', $energy . $fee));
        foreach (['0' => '60', '500' => '110', '500.5' => '170.15', '1000.5' => '320.1'] as $use => $expected) {
            $profile = new ConsumptionProfile(BigDecimal::of($use), BigDecimal::zero(), BigDecimal::zero());
            self::assertTrue($offer->calculate($profile)->total->isEqualTo($expected));
        }
    }

    public function testValidityWindowsAndDefaultPriceAreAppliedForExactlyTwelveMonths(): void
    {
        $base = EnergyXml::component('Luce', ['01' => '0.2']);
        foreach ([
            ['DURATA', '6', '450'],
            ['DURATA', '24', '300'],
            ['MESE_VALIDITA', '03', '575'],
            ['VALIDO_FINO', '06/2026', '600'],
            ['VALIDO_FINO', '12/2026', '450'],
            ['VALIDO_FINO', '12/2029', '300'],
        ] as [$field, $value, $expected]) {
            $step = $this->interval('0.1', "<PeriodoValidita><$field>$value</$field></PeriodoValidita>");
            $xml = EnergyXml::tariff('01', $this->addIntervals($base, $step));
            $offer = OfferSimulation::fromVersion($xml);
            self::assertTrue($offer->options()->periods);
            self::assertSame($field === 'VALIDO_FINO', $offer->options()->needsStartMonth);
            self::assertTrue($offer->calculate($this->profile())->total->isEqualTo($expected));
        }
        $prices = $this->interval('0.15', '<PeriodoValidita><VALIDO_FINO>03/2027</VALIDO_FINO></PeriodoValidita>')
            . $this->interval('0.1', '<PeriodoValidita><VALIDO_FINO>12/2026</VALIDO_FINO></PeriodoValidita>');
        $offer = OfferSimulation::fromVersion(EnergyXml::tariff('01', $this->addIntervals($base, $prices)));
        self::assertTrue($offer->calculate($this->profile())->total->isEqualTo('412.5'));
    }

    public function testOverlapsAndMissingDefaultAreRejected(): void
    {
        $base = EnergyXml::component('Prezzo', ['01' => '0.2']);
        $a = $this->interval('0.1', '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>500</CONSUMO_A>');
        $b = $this->interval('0.15', '<CONSUMO_DA>500</CONSUMO_DA>');
        $c = $this->interval('0.1', '<PeriodoValidita><DURATA>6</DURATA></PeriodoValidita>');
        foreach ([
            $this->addIntervals($base, $a . $b),
            $this->addIntervals($base, $c . $c),
            $this->addIntervals($base, $c . $a),
            $this->addIntervals($base, $this->interval('0.1', '<PeriodoValidita><MESE_VALIDITA>13</MESE_VALIDITA></PeriodoValidita>')),
            EnergyXml::component('Prezzo', ['01' => '0.2'], extra: '<CONSUMO_DA>0</CONSUMO_DA>'),
        ] as $invalid) {
            $simulation = OfferSimulation::fromVersion(EnergyXml::tariff('01', $invalid));
            self::assertFalse($simulation->canCalculate());
            self::assertNotEmpty($simulation->exclusions);
        }
        $input = new SimulationInput(new Validator(), options: new SimulationOptions(needsStartMonth: true));
        $values = ['f1' => '0', 'f2' => '0', 'f3' => '0'];
        foreach (['', '2027-13', '11/2026', ['2026-03']] as $invalid) {
            self::assertFalse($input->fill($values + ['startMonth' => $invalid])->validate()->isValid());
        }
    }

    private function profile(): ConsumptionProfile
    {
        return new ConsumptionProfile(BigDecimal::of(1200), BigDecimal::of(900), BigDecimal::of(900), startMonth: '2026-07');
    }

    private function interval(string $amount, string $limits, string $band = '01'): string
    {
        return "<IntervalloPrezzi><FASCIA_COMPONENTE>$band</FASCIA_COMPONENTE>$limits<PREZZO>$amount</PREZZO>"
            . '<UNITA_MISURA>03</UNITA_MISURA></IntervalloPrezzi>';
    }

    private function addIntervals(string $component, string $intervals): string
    {
        return str_replace('</ComponenteImpresa>', $intervals . '</ComponenteImpresa>', $component);
    }

    private function compare(string $first, string $second): ImpactSimulation
    {
        return ImpactSimulation::fromVersions($first, $second);
    }
}
