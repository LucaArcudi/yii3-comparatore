<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\ComparatorInput;
use App\Energy\Comparator\OfferEligibility;
use App\Energy\Comparator\OfferQuote;
use App\Energy\MarketPrice\PunHistory;
use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Tariff\TariffRates;
use App\Tests\Support\Data\EnergyXml;
use Brick\Math\BigDecimal;
use Codeception\Test\Unit;
use SimpleXMLElement;
use Yiisoft\Validator\Validator;

final class EnergyComparatorTest extends Unit
{
    private function town(): MunicipalityEntity
    {
        return new MunicipalityEntity('048017', 'Firenze', '048', 'Firenze', 'FI', '09', 'Toscana');
    }

    private function input(array $values = []): ComparatorInput
    {
        $input = new ComparatorInput(new Validator(), new PunHistory(['2026-09' => BigDecimal::of('0.12')]), true);
        $input->fill($values + [
            'municipality' => '048017', 'power' => '3', 'f1' => '1000', 'f2' => '1200', 'f3' => '800',
            'startMonth' => '2027-01', 'indexMode' => 'latest',
        ]);
        return $input;
    }

    private function offer(string $extra = '', string $detail = '', string $operation = '99', string $single = 'SI'): SimpleXMLElement
    {
        return new SimpleXMLElement('<offerta><DettaglioOfferta><OFFERTA_SINGOLA>' . $single . '</OFFERTA_SINGOLA>'
            . '<TIPOLOGIA_ATT_CONTR>' . $operation . '</TIPOLOGIA_ATT_CONTR>' . $detail . '</DettaglioOfferta>' . $extra . '</offerta>');
    }

    public function testAreasAreAlternativesAndRetainLeadingZeros(): void
    {
        $input = $this->input();
        $check = new OfferEligibility($input, $this->town(), $input->profile());
        self::assertNull($check->exclusion($this->offer()));
        foreach ([
            '<REGIONE>02</REGIONE><REGIONE>09</REGIONE>',
            '<PROVINCIA>048</PROVINCIA>', '<COMUNE>048017</COMUNE>',
            '<REGIONE>01</REGIONE><PROVINCIA>001</PROVINCIA><COMUNE>048017</COMUNE>',
        ] as $zone) {
            self::assertNull($check->exclusion($this->offer("<ZoneOfferta>$zone</ZoneOfferta>")));
        }
        foreach (['<PROVINCIA>248</PROVINCIA>', '<COMUNE>48017</COMUNE>', '<REGIONE>01</REGIONE>', ''] as $zone) {
            self::assertSame('Zona di fornitura', $check->exclusion($this->offer("<ZoneOfferta>$zone</ZoneOfferta>")));
        }
    }

    public function testActivationResidenceLimitsPaymentAndTextualWarnings(): void
    {
        $input = $this->input(['channel' => '01', 'payment' => '01']);
        $check = new OfferEligibility($input, $this->town(), $input->profile());
        $channel = '<ModalitaAttivazione><MODALITA>02</MODALITA></ModalitaAttivazione>';
        $pay = '<MetodoPagamento><MODALITA_PAGAMENTO>01</MODALITA_PAGAMENTO></MetodoPagamento>';
        $limits = '<CaratteristicheOfferta><CONSUMO_MIN>3000</CONSUMO_MIN><POTENZA_MAX>3</POTENZA_MAX></CaratteristicheOfferta>';
        $warning = '<CondizioniContrattuali><LIMITANTE>01</LIMITANTE><DESCRIZIONE>Solo per soci</DESCRIZIONE></CondizioniContrattuali>';
        $detail = $channel . '<TIPOLOGIA_ATT_CONTR>01</TIPOLOGIA_ATT_CONTR><DOMESTICO_RESIDENTE>03</DOMESTICO_RESIDENTE>';
        self::assertNull($check->exclusion($this->offer($pay . $limits . $warning, $detail, '03')));
        self::assertSame(['Solo per soci'], $check->warnings);
        self::assertSame('Operazione contrattuale', $check->exclusion($this->offer(operation: '04')));
        self::assertSame('Residenza', $check->exclusion($this->offer(detail: '<DOMESTICO_RESIDENTE>02</DOMESTICO_RESIDENTE>')));
        self::assertSame('Fornitura singola non confermata', $check->exclusion($this->offer(single: 'NO')));
        self::assertSame('Limiti di potenza o consumo', $check->exclusion($this->offer(str_replace('3000', '3001', $limits))));
        self::assertSame('Limiti di potenza o consumo', $check->exclusion($this->offer(str_replace('>3<', '>2.9<', $limits))));
        self::assertSame('Canale di attivazione', $check->exclusion($this->offer($pay, str_replace('02', '04', $channel))));
        self::assertSame('Metodo di pagamento', $check->exclusion($this->offer(str_replace('01', '04', $pay), $channel)));
        self::assertNull($check->exclusion($this->offer(str_replace('01', '99', $pay), $channel)));
        self::assertStringContainsString('Pagamento da verificare', $check->warnings[0]);
    }

    public function testManualContractUsesSameProfileAndPunAndSupportsZero(): void
    {
        foreach (['mono' => '445', 'dual' => '645', 'tri' => '725', 'pun' => '805'] as $contract => $expected) {
            $input = $this->input([
                'contract' => $contract, 'rate' => '0,1', 'rate2' => '0.2', 'rate3' => '0.3',
                'monthly' => '10', 'other' => '-5', 'dispatch' => '0.01', 'indexPrice' => '9.9',
            ]);
            self::assertSame([], $input->errors($this->town(), []));
            self::assertTrue($input->current->manualCost($input->profile(), $input->simulation->toIndexPrice())?->isEqualTo($expected));
        }
        $input = $this->input(['contract' => 'pun', 'rate' => '0,1', 'monthly' => '0', 'indexMode' => 'manual', 'indexPrice' => '0']);
        self::assertSame([], $input->errors($this->town(), []));
        self::assertTrue($input->current->manualCost($input->profile(), $input->simulation->toIndexPrice())?->isEqualTo(300));
    }

    public function testRejectsMissingInputsAndNeverUsesThePunForADifferentIndex(): void
    {
        foreach ([
            'rate2' => ['contract' => 'tri', 'rate2' => ['0.1']],
            'power' => ['power' => '0'], 'customer' => ['customer' => '03'],
            'indexPrice' => ['indexMode' => 'manual', 'indexPrice' => ''],
            'indexMode' => ['contract' => 'pun', 'indexMode' => 'difference'],
        ] as $field => $data) {
            self::assertArrayHasKey($field, $this->input($data)->errors($this->town(), []));
        }
        $input = $this->input();
        $price = EnergyXml::component('Qualsiasi', ['01' => '0.01']);
        $other = OfferSimulation::fromVersion(EnergyXml::indexed('01', $price, '99', '<ALTRO>PUN</ALTRO>'));
        $quote = OfferQuote::calculate($other, $input->profile(), $input->simulation->toIndexPrice(), []);
        self::assertTrue($quote->unsupported);
        self::assertNull($quote->estimate);
        $tariffs = new TariffRates('2026-12-25', ['lambda' => BigDecimal::of('0.1')]);
        $pun = OfferSimulation::fromVersion(EnergyXml::indexed('01', $price), $tariffs);
        self::assertNull(OfferQuote::calculate($pun, $input->profile(), null, [])->estimate);
        self::assertTrue(OfferQuote::calculate($pun, $input->profile(), $input->simulation->toIndexPrice(), [])->estimate?->total->isEqualTo(426));
    }

    public function testStandardGreenCanCoverEnergyButOptionalEnergyPricesRequireSelectionForRanking(): void
    {
        $green = EnergyXml::component('Verde', ['01' => '0.000001'], area: '06');
        $price = EnergyXml::component('Voce rinominata', ['01' => '0.1899'], type: '02');
        $input = $this->input();
        $terms = OfferSimulation::fromVersion(EnergyXml::tariff('01', $green . $price));
        $standard = OfferSimulation::fromVersion(EnergyXml::tariff('01', EnergyXml::component('Verde', ['01' => '0.185'], area: '06')));
        self::assertTrue(OfferQuote::calculate($standard, $input->profile(), null, [])->estimate?->total->isEqualTo(555));
        self::assertNull(OfferQuote::calculate($terms, $input->profile(), null, [])->estimate);
        $choices = [$terms->options()->optionalEnergyPrices[0] => '1'];
        $quote = OfferQuote::calculate($terms, $input->profile(), null, $choices);
        self::assertTrue($quote->estimate?->total->isEqualTo('569.703'));
    }

    public function testChoicesBelongToOneVersionAndPartialEstimatesCannotEnterTheRanking(): void
    {
        $price = EnergyXml::component('Prezzo', ['01' => '0.1']);
        $discount = EnergyXml::discount('Bonus', '30', '99', requirement: 'Solo soci');
        $xml = EnergyXml::tariff('01', $price . $discount . EnergyXml::discount('Mail', '10', '03'));
        $terms = OfferSimulation::fromVersion($xml);
        $key = array_key_first($terms->options()->confirmations);
        $input = $this->input(['choices' => [10 => [$key => '1']], 'conditions' => ['email'], 'payment' => '01']);
        $profile = $input->profile();
        self::assertTrue(OfferQuote::calculate($terms, $profile, null, $input->choices[10])->estimate?->total->isEqualTo('260'));
        self::assertTrue(OfferQuote::calculate($terms, $profile, null, $input->choices[11] ?? [])->estimate?->total->isEqualTo('290'));
        $duplicate = OfferSimulation::fromVersion(EnergyXml::tariff('01', $price . $discount . $discount));
        self::assertNull(OfferQuote::calculate($duplicate, $profile, null, [])->estimate);
        $dispatch = '<Dispacciamento><TIPO_DISPACCIAMENTO>99</TIPO_DISPACCIAMENTO><VALORE_DISP>0.01</VALORE_DISP></Dispacciamento>'
            . '<Dispacciamento><TIPO_DISPACCIAMENTO>02</TIPO_DISPACCIAMENTO></Dispacciamento>';
        $xml = EnergyXml::tariff('01', $price . $dispatch);
        self::assertNull(OfferQuote::calculate(OfferSimulation::fromVersion($xml), $profile, null, [])->estimate);
        $terms = OfferSimulation::fromVersion($xml, new TariffRates('2026-12-25', ['pd' => BigDecimal::of('0.02')]));
        self::assertNull(OfferQuote::calculate($terms, $profile, null, [])->estimate);
        self::assertTrue(OfferQuote::calculate($terms, $profile, null, ['custom' => 'total'])->estimate?->total->isEqualTo(330));
        self::assertTrue(OfferQuote::calculate($terms, $profile, null, ['custom' => 'extra'])->estimate?->total->isEqualTo(390));
    }
}
