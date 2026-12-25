<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

final class EnergyXml
{
    private const NS = 'http://www.acquirenteunico.it/schemas/SII_AU/OffertaRetail/01';

    public static function catalog(string ...$offers): string
    {
        return '<ListaOfferteMercatoLibero xmlns="' . self::NS . '">'
            . implode("\n", $offers)
            . '</ListaOfferteMercatoLibero>';
    }

    public static function offer(string $code, string $price = '0.175120', string $extra = ''): string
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
                    <TIPO_OFFERTA>01</TIPO_OFFERTA>
                    <NOME_OFFERTA>Luce &amp; Sole</NOME_OFFERTA>
                </DettaglioOfferta>
                <ValiditaOfferta>
                    <DATA_INIZIO>13/10/2026_17:57:02</DATA_INIZIO>
                    <DATA_FINE>10/01/2027_23:59:59</DATA_FINE>
                </ValiditaOfferta>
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
                $extra
            </offerta>
            XML;
    }
}
