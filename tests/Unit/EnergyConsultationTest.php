<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Catalog\CatalogFilter;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\ImportLog\ImportLogFilter;
use App\Energy\Offer\OfferFilter;
use App\Energy\Offer\OfferPresenter;
use App\Energy\Offer\OfferPricePresenter;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;

final class EnergyConsultationTest extends Unit
{
    public function testFiltersPreserveLeadingZerosAndOnlyAcceptKnownValues(): void
    {
        $filter = new OfferFilter(new Validator());
        $valid = [
            'code' => '00001',
            'seller_vat' => '00123456789',
            'customer_type' => '02',
            'offer_type' => '01',
            'valid_on' => '2026-12-20',
            'edition' => '2026-12-19',
            'sort' => '-name',
            'page' => '2',
        ];
        self::assertSame($valid, $filter->validate($valid));
        foreach (['all', 'removed'] as $edition) {
            self::assertSame(['edition' => $edition], $filter->validate(['edition' => $edition]));
        }
        self::assertSame(['name' => 'Luce'], $filter->validate([
            'name' => ' Luce ',
            'code' => ['a'],
            'customer_type' => '1',
            'offer_type' => '99',
            'edition' => 'latest',
            'valid_on' => '2026-02-31',
            'page' => '-1',
            'sort' => 'name,other',
            'display' => 'cards',
        ]));
        self::assertSame([], (new CatalogFilter(new Validator()))->validate(['edition_date' => '26/12/2026']));
        self::assertSame(['status' => 'failed'], (new ImportLogFilter(new Validator()))->validate(['status' => 'failed']));
        self::assertSame([], (new ImportLogFilter(new Validator()))->validate(['status' => 'ok']));
    }

    public function testDetailsReadTheCommercialTermsFromTheStoredVersion(): void
    {
        $ns = CatalogXmlReader::XML_NAMESPACE;
        $data = (new OfferPresenter([
            'source_xml' => <<<XML
                <offerta xmlns="$ns">
                    <DettaglioOfferta>
                        <DESCRIZIONE>Luce &amp; Sole</DESCRIZIONE>
                        <ModalitaAttivazione><MODALITA>01</MODALITA><MODALITA>03</MODALITA></ModalitaAttivazione>
                    </DettaglioOfferta>
                    <MetodoPagamento><MODALITA_PAGAMENTO>01</MODALITA_PAGAMENTO></MetodoPagamento>
                    <MetodoPagamento><MODALITA_PAGAMENTO>99</MODALITA_PAGAMENTO><DESCRIZIONE>App</DESCRIZIONE></MetodoPagamento>
                    <TipoPrezzo><TIPOLOGIA_FASCE>01</TIPOLOGIA_FASCE></TipoPrezzo>
                </offerta>
                XML,
            'code' => '00001',
            'seller_vat' => '00123456789',
            'customer_type' => '02',
            'offer_type' => '01',
            'valid_from' => '2026-10-13 17:57:02',
            'valid_to' => '2027-01-10 23:59:59',
            'observed_from' => '2026-12-18',
            'observed_until' => '2026-12-21',
        ]))->toDetailArray();

        self::assertSame('Luce & Sole', $data['description']);
        self::assertSame('Solo online · Punto vendita', $data['activation']);
        self::assertSame('Domiciliazione bancaria · App', $data['payment']);
        self::assertTrue($data['single_band']);
        self::assertSame('13/10/2026 17:57:02', $data['valid_from']);
        self::assertSame('10/01/2027 23:59:59', $data['valid_to']);
        self::assertSame('21/12/2026', $data['observed_until']);
    }

    public function testDecimalsAndBandsAreDisplayedWithoutRounding(): void
    {
        $price = new OfferPricePresenter([
            'kind' => 'component',
            'price_type' => '02',
            'unit' => '03',
            'amount' => '0.175120000000',
            'band' => '01',
            'consumption_from' => '0.000000000000',
            'consumption_to' => '50000.000000000000',
        ]);
        self::assertSame('Componente variabile', $price->kind());
        self::assertSame('0,175120 €/kWh', $price->amount());
        self::assertSame('Monoraria', $price->band(true));
        self::assertSame('F1', $price->band(false));
        self::assertSame('0 – 50000 kWh', $price->tier());
        $discount = new OfferPricePresenter(['unit' => '06', 'amount' => '10.123456789012']);
        self::assertSame('10,123456789012 %', $discount->amount());
    }
}
