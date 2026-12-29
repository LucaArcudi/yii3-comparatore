<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

final class EnergyXml
{
    public const PUN_DESCRIPTION = "<ALTRO>Il PUN Index GME e' il prezzo di riferimento per l'acquisto dell'energia in Italia.</ALTRO>";

    private const NS = 'http://www.acquirenteunico.it/schemas/SII_AU/OffertaRetail/01';

    public static function catalog(string ...$offers): string
    {
        return '<ListaOfferteMercatoLibero xmlns="' . self::NS . '">'
            . implode("\n", $offers)
            . '</ListaOfferteMercatoLibero>';
    }

    public static function offer(string $code, string $price = '0.175120', string $extra = ''): string
    {
        $component = <<<XML
                <ComponenteImpresa>
                    <NOME>Prezzo fisso</NOME>
                    <TIPOLOGIA>01</TIPOLOGIA>
                    <MACROAREA>04</MACROAREA>
                    <IntervalloPrezzi>
                        <FASCIA_COMPONENTE>01</FASCIA_COMPONENTE>
                        <CONSUMO_DA>0</CONSUMO_DA>
                        <CONSUMO_A>50000</CONSUMO_A>
                        <PREZZO>$price</PREZZO>
                        <UNITA_MISURA>03</UNITA_MISURA>
                    </IntervalloPrezzi>
                </ComponenteImpresa>
            XML;

        return self::withTerms($code, $component . $extra);
    }

    public static function tariff(string $bands, string $components, string $code = '0001-D1', string $offerType = '01'): string
    {
        $terms = "<TipoPrezzo><TIPOLOGIA_FASCE>$bands</TIPOLOGIA_FASCE></TipoPrezzo>" . $components;
        return str_replace('<offerta>', '<offerta xmlns="' . self::NS . '">', self::withTerms($code, $terms, $offerType));
    }

    public static function indexed(string $bands, string $components, string $index = '12', string $extra = ''): string
    {
        $reference = "<RiferimentiPrezzoEnergia><IDX_PREZZO_ENERGIA>$index</IDX_PREZZO_ENERGIA>"
            . $extra . '</RiferimentiPrezzoEnergia>';
        return self::tariff($bands, $reference . $components, offerType: '02');
    }

    public static function component(
        string $name,
        array $rates,
        string $unit = '03',
        string $extra = '',
        ?string $area = null,
        string $type = '01',
        string $description = '',
    ): string {
        $intervals = '';
        foreach ($rates as $band => $rate) {
            $label = $band === '' ? '' : "<FASCIA_COMPONENTE>$band</FASCIA_COMPONENTE>";
            $intervals .= "<IntervalloPrezzi>$label<PREZZO>$rate</PREZZO>"
                . "<UNITA_MISURA>$unit</UNITA_MISURA>$extra</IntervalloPrezzi>";
        }
        $area ??= $unit === '01' ? '01' : '04';
        $text = $description === '' ? '' : "<DESCRIZIONE>$description</DESCRIZIONE>";

        return "<ComponenteImpresa><NOME>$name</NOME>$text<TIPOLOGIA>$type</TIPOLOGIA>"
            . "<MACROAREA>$area</MACROAREA>$intervals</ComponenteImpresa>";
    }

    public static function discount(
        string $name,
        string $amount,
        string $condition = '00',
        string $unit = '01',
        string $extra = '',
        string $requirement = '',
    ): string {
        $text = $requirement === '' ? '' : "<DESCRIZIONE_CONDIZIONE>$requirement</DESCRIZIONE_CONDIZIONE>";
        $type = $unit === '03' ? '03' : '01';
        return "<Sconto><NOME>$name</NOME><VALIDITA>02</VALIDITA><IVA_SCONTO>01</IVA_SCONTO>$extra"
            . "<Condizione><CONDIZIONE_APPLICAZIONE>$condition</CONDIZIONE_APPLICAZIONE>$text</Condizione>"
            . "<PrezziSconto><TIPOLOGIA>$type</TIPOLOGIA><UNITA_MISURA>$unit</UNITA_MISURA>"
            . "<PREZZO>$amount</PREZZO></PrezziSconto></Sconto>";
    }

    private static function withTerms(string $code, string $terms, string $offerType = '01'): string
    {
        return <<<XML
            <offerta>
                <IdentificativiOfferta>
                    <PIVA_UTENTE>00123456789</PIVA_UTENTE>
                    <COD_OFFERTA>$code</COD_OFFERTA>
                </IdentificativiOfferta>
                <DettaglioOfferta>
                    <TIPO_MERCATO>01</TIPO_MERCATO>
                    <TIPO_CLIENTE>02</TIPO_CLIENTE>
                    <TIPO_OFFERTA>$offerType</TIPO_OFFERTA>
                    <NOME_OFFERTA>Luce &amp; Sole</NOME_OFFERTA>
                </DettaglioOfferta>
                <ValiditaOfferta>
                    <DATA_INIZIO>13/10/2026_17:57:02</DATA_INIZIO>
                    <DATA_FINE>10/01/2027_23:59:59</DATA_FINE>
                </ValiditaOfferta>
                $terms
            </offerta>
            XML;
    }
}
