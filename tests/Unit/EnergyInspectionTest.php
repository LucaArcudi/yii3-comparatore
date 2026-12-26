<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Inspection\InspectionChange;
use App\Energy\Inspection\InspectionComparator;
use App\Energy\Inspection\InspectionFilter;
use App\Energy\Inspection\InspectionResult;
use App\Tests\Support\Data\EnergyXml;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;

final class EnergyInspectionTest extends Unit
{
    public function testTheDefaultPairIsUsedOnlyWhenBothDatesAreOmitted(): void
    {
        $filter = new InspectionFilter(new Validator());
        $dates = ['2026-12-25', '2026-12-24', '2026-12-18'];
        self::assertSame(
            ['from' => '2026-12-24', 'to' => '2026-12-25', 'status' => 'review'],
            $filter->forIndex([], $dates),
        );
        foreach ([
            ['from' => '2026-12-24'],
            ['to' => '2026-12-24'],
            ['from' => [], 'to' => 'invalid'],
            ['from' => '2026-12-25', 'to' => '2026-12-25'],
            ['from' => '2026-12-23', 'to' => '2026-12-25'],
        ] as $query) {
            self::assertFalse($filter->validPair($filter->forIndex($query, $dates), $dates));
        }
    }

    public function testDatesAreSeparateFromPriceAndCommercialChanges(): void
    {
        $before = $this->offer();
        $later = str_replace(['13/10/2026', '10/01/2027'], ['18/10/2026', '15/01/2027'], $before);
        $changes = (new InspectionComparator())->changes($before, $later);
        $result = InspectionResult::modified($changes);
        self::assertSame('dates', $result->status);
        self::assertSame(['ValiditaOfferta/DATA_FINE', 'ValiditaOfferta/DATA_INIZIO'], $result->paths());

        $more = str_replace(['0.175120', 'Luce'], ['0.192632', 'Energia'], $later);
        $mixed = InspectionResult::modified((new InspectionComparator())->changes($before, $more));
        self::assertSame('mixed', $mixed->status);
        self::assertCount(4, $mixed->changes);
    }

    public function testAddedActivationAndPaymentPreserveTheUnchangedCodes(): void
    {
        $one = '<MetodoPagamento><MODALITA_PAGAMENTO>01</MODALITA_PAGAMENTO></MetodoPagamento>';
        $two = str_replace('01', '02', $one);
        $added = '<MetodoPagamento><MODALITA_PAGAMENTO>99</MODALITA_PAGAMENTO><DESCRIZIONE>PagoPa</DESCRIZIONE></MetodoPagamento>';
        $channel = '<ModalitaAttivazione><MODALITA>01</MODALITA></ModalitaAttivazione>';
        $before = str_replace('</DettaglioOfferta>', $channel . '</DettaglioOfferta>', $this->offer($one . $two));
        $reordered = str_replace([$one . $two, 'Luce &amp; Sole'], [$two . $one, ' Luce &amp; Sole '], $before);
        $comparator = new InspectionComparator();
        self::assertSame([], $comparator->changes($before, $before));
        self::assertSame([], $comparator->changes($before, $reordered));
        $after = str_replace(
            [$two, '</ModalitaAttivazione>'],
            [$added . $two, '<MODALITA>99</MODALITA><DESCRIZIONE>Call center inbound</DESCRIZIONE></ModalitaAttivazione>'],
            $reordered,
        );
        $changes = $comparator->changes($before, $after);
        self::assertSame('commercial', InspectionResult::modified($changes)->status);
        self::assertSame([null, null, null, null], array_column($changes, 'before'));
        self::assertSame(['Call center inbound', '99', 'PagoPa', '99'], array_column($changes, 'after'));
        self::assertCount(1, $comparator->changes($before, str_replace($one, $one . $one, $before)));
    }

    public function testTheCorrectBandAndTierAreMatchedEvenWhenReordered(): void
    {
        $second = '<IntervalloPrezzi><FASCIA_COMPONENTE>02</FASCIA_COMPONENTE><UNITA_MISURA>03</UNITA_MISURA>'
            . '<CONSUMO_DA>0</CONSUMO_DA><CONSUMO_A>50000</CONSUMO_A><PREZZO>0.188120</PREZZO></IntervalloPrezzi>';
        $third = str_replace(['>0<', '>50000<'], ['>50000<', '>90000<'], $second);
        $before = str_replace('</ComponenteImpresa>', $second . $third . '</ComponenteImpresa>', $this->offer());
        $after = str_replace($second . $third, $third . str_replace('0.188120', '0.206932', $second), $before);
        $changes = (new InspectionComparator())->changes($before, $after);
        self::assertCount(1, $changes);
        self::assertSame('price', $changes[0]->category());
        self::assertSame('02', $changes[0]->price['band']);
        self::assertSame('50000', $changes[0]->price['consumption_to']);
        self::assertSame('+0.018812000000', $changes[0]->priceDifference());

        $duplicate = str_replace($third, $second, $before);
        $ambiguous = (new InspectionComparator())->changes($duplicate, str_replace('0.188120', '0.21', $duplicate));
        self::assertTrue($ambiguous[0]->ambiguous);
        self::assertNull($ambiguous[0]->priceDifference());

        $unitChange = (new InspectionComparator())->changes($before, str_replace('>03<', '>01<', $before));
        self::assertNotEmpty($unitChange);
        foreach ($unitChange as $change) {
            self::assertNull($change->priceDifference());
        }
    }

    public function testMonoAndMultiRatePricesWithBandCodeOneAreNotSubtracted(): void
    {
        $before = $this->offer('<TipoPrezzo><TIPOLOGIA_FASCE>01</TIPOLOGIA_FASCE></TipoPrezzo>');
        $after = str_replace(['FASCE>01', '0.175120'], ['FASCE>03', '0.19'], $before);
        $changes = (new InspectionComparator())->changes($before, $after);
        self::assertTrue($changes[0]->ambiguous);
        self::assertNull($changes[0]->priceDifference());
    }

    public function testAnEquivalentDecimalHasItsOwnStatus(): void
    {
        $before = $this->offer();
        $changes = (new InspectionComparator())->changes($before, str_replace('0.175120', '00.17512', $before));
        self::assertSame('format', InspectionResult::modified($changes)->status);
        self::assertSame('0.175120', $changes[0]->before);
        self::assertSame('00.17512', $changes[0]->after);
    }

    public static function amounts(): iterable
    {
        yield ['0.175120', '0.192632', '+0.017512000000'];
        yield ['0.95', '1.05', '+0.100000000000'];
        yield ['1.001', '0.99', '-0.011000000000'];
        yield ['-0.8', '0.9', '+1.700000000000'];
        yield ['999999999999.999999999999', '-999999999999.999999999999', '-1999999999999.999999999998'];
    }

    #[DataProvider('amounts')]
    public function testSignedPriceDifferencesKeepAllTwelveDecimalPlaces(string $before, string $after, string $expected): void
    {
        $change = new InspectionChange('ComponenteImpresa/IntervalloPrezzi/PREZZO', $before, $after, ['unit' => '03']);
        self::assertSame($expected, $change->priceDifference());
    }

    private function offer(string $extra = ''): string
    {
        return str_replace(
            '<offerta>',
            '<offerta xmlns="' . CatalogXmlReader::XML_NAMESPACE . '">',
            EnergyXml::offer('000001-FITTIZIA', extra: $extra),
        );
    }
}
