<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Catalog\CatalogXmlReader;
use App\Shared\Helpers\Translate;
use SimpleXMLElement;

final readonly class OfferPresenter
{
    public function __construct(private array $data) {}

    public static function customerTypes(): array
    {
        return ['01' => Translate::t('Domestico'), '02' => Translate::t('Altri usi')];
    }

    public static function offerTypes(): array
    {
        return [
            '01' => Translate::t('Fisso'),
            '02' => Translate::t('Variabile'),
            '03' => Translate::t('Flat'),
            '04' => Translate::t('Misto'),
        ];
    }

    public function customerType(): string
    {
        $type = (string) $this->data['customer_type'];
        return (string) (self::customerTypes()[$type] ?? $type);
    }

    public function offerType(): string
    {
        $type = (string) $this->data['offer_type'];
        return (string) (self::offerTypes()[$type] ?? $type);
    }

    public function toDetailArray(): array
    {
        // Si legge solo il frammento conservato con la versione selezionata.
        $xml = new SimpleXMLElement((string) $this->data['source_xml'], LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);

        return [
            'code' => $this->data['code'],
            'seller_vat' => $this->data['seller_vat'],
            'customer_type' => $this->customerType(),
            'offer_type' => $this->offerType(),
            'single_band' => (string) $xml->TipoPrezzo?->TIPOLOGIA_FASCE === '01',
            'description' => trim((string) $xml->DettaglioOfferta?->DESCRIZIONE) ?: '–',
            'activation' => self::activation($xml),
            'payment' => self::payment($xml),
            'valid_from' => CatalogPresenter::date((string) $this->data['valid_from'], true),
            'valid_to' => CatalogPresenter::date((string) $this->data['valid_to'], true),
            'observed_from' => CatalogPresenter::date((string) $this->data['observed_from']),
            'observed_until' => $this->data['observed_until'] === null
                ? Translate::t('Versione attuale')
                : CatalogPresenter::date((string) $this->data['observed_until']),
        ];
    }

    public static function activation(SimpleXMLElement $xml): string
    {
        $channels = [];
        /** @var SimpleXMLElement $group */
        foreach ($xml->DettaglioOfferta?->ModalitaAttivazione ?? [] as $group) {
            foreach ($group->MODALITA ?? [] as $item) {
                $code = trim((string) $item);
                $channels[] = match ($code) {
                    '01' => Translate::t('Solo online'),
                    '02' => Translate::t('Tutti i canali'),
                    '03' => Translate::t('Punto vendita'),
                    '04' => Translate::t('Teleselling'),
                    '05' => Translate::t('Agenzia'),
                    '99' => trim((string) $group->DESCRIZIONE) ?: Translate::t('Altro'),
                    default => $code,
                };
            }
        }

        return $channels === [] ? '–' : implode(' · ', $channels);
    }

    public static function payment(SimpleXMLElement $xml): string
    {
        $methods = [];
        /** @var SimpleXMLElement $method */
        foreach ($xml->MetodoPagamento ?? [] as $method) {
            $code = trim((string) $method->MODALITA_PAGAMENTO);
            $methods[] = match ($code) {
                '01' => Translate::t('Domiciliazione bancaria'),
                '02' => Translate::t('Domiciliazione postale'),
                '03' => Translate::t('Addebito su carta di credito'),
                '04' => Translate::t('Bollettino precompilato'),
                '99' => trim((string) $method->DESCRIZIONE) ?: Translate::t('Altro'),
                default => $code,
            };
        }

        return $methods === [] ? '–' : implode(' · ', $methods);
    }
}
