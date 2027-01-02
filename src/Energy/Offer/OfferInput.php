<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use DateTimeImmutable;
use DomainException;
use SimpleXMLElement;

final readonly class OfferInput
{
    public string $code;
    public string $contentHash;
    public string $sellerVat;

    public function __construct(
        private SimpleXMLElement $offer,
        private string $xml,
    ) {
        $identifiers = self::single($offer->IdentificativiOfferta, 'IdentificativiOfferta');
        $this->code = self::required($identifiers->COD_OFFERTA, 'COD_OFFERTA', 64);
        $this->sellerVat = self::required($identifiers->PIVA_UTENTE, 'PIVA_UTENTE', 16);
        $this->contentHash = self::fingerprint($offer);
    }

    public function toVersion(int $offerId, int $catalogId, ?int $untilCatalogId = null): OfferVersionEntity
    {
        $details = self::single($this->offer->DettaglioOfferta, 'DettaglioOfferta');
        $validity = self::single($this->offer->ValiditaOfferta, 'ValiditaOfferta');
        if (self::required($details->TIPO_MERCATO, 'TIPO_MERCATO') !== '01') {
            throw new DomainException('Tipologia di mercato diversa dall’elettrico.');
        }
        $validFrom = self::date(self::required($validity->DATA_INIZIO, 'DATA_INIZIO', 19));
        $validTo = self::date(self::required($validity->DATA_FINE, 'DATA_FINE', 19));
        if ($validFrom > $validTo) {
            throw new DomainException('Intervallo di validità commerciale invertito.');
        }

        return new OfferVersionEntity(
            offerId: $offerId,
            fromCatalogId: $catalogId,
            contentHash: $this->contentHash,
            sellerVat: $this->sellerVat,
            name: self::required($details->NOME_OFFERTA, 'NOME_OFFERTA', 255),
            customerType: self::required($details->TIPO_CLIENTE, 'TIPO_CLIENTE'),
            offerType: self::required($details->TIPO_OFFERTA, 'TIPO_OFFERTA'),
            validFrom: $validFrom,
            validTo: $validTo,
            sourceXml: $this->xml,
            prices: $this->prices($untilCatalogId !== null),
            untilCatalogId: $untilCatalogId,
        );
    }

    /** @return list<OfferPriceEntity> */
    private function prices(bool $historical): array
    {
        $prices = [];
        /** @var SimpleXMLElement $component */
        foreach ($this->offer->ComponenteImpresa ?? [] as $component) {
            array_push($prices, ...self::componentPrices($component));
        }
        // Le prime edizioni XML includono anche schede senza ComponenteImpresa.
        if ($prices === [] && !$historical) {
            throw new DomainException('Offerta priva di componenti di prezzo.');
        }
        /** @var SimpleXMLElement $discount */
        foreach ($this->offer->Sconto ?? [] as $discount) {
            /** @var SimpleXMLElement $price */
            foreach ($discount->PrezziSconto ?? [] as $price) {
                $prices[] = new OfferPriceEntity(
                    kind: 'discount',
                    component: self::required($discount->NOME, 'NOME', 512),
                    componentType: self::required($price->TIPOLOGIA, 'TIPOLOGIA'),
                    unit: self::required($price->UNITA_MISURA, 'UNITA_MISURA'),
                    amount: self::decimal(self::required($price->PREZZO, 'PREZZO', 26)),
                );
            }
        }

        return $prices;
    }

    /** @return list<OfferPriceEntity> */
    public static function componentPrices(SimpleXMLElement $component): array
    {
        $prices = [];
        if (!isset($component->IntervalloPrezzi)) {
            throw new DomainException('Componente senza intervalli di prezzo.');
        }
        /** @var SimpleXMLElement $interval */
        foreach ($component->IntervalloPrezzi as $interval) {
            $prices[] = new OfferPriceEntity(
                kind: 'component',
                component: self::required($component->NOME, 'NOME', 512),
                componentType: self::required($component->TIPOLOGIA, 'TIPOLOGIA'),
                unit: self::required($interval->UNITA_MISURA, 'UNITA_MISURA'),
                amount: self::decimal(self::required($interval->PREZZO, 'PREZZO', 26)),
                macroArea: self::optional((string) $component->MACROAREA),
                priceType: self::optional((string) $interval->TIPO_PREZZO),
                band: self::optional((string) $interval->FASCIA_COMPONENTE),
                consumptionFrom: isset($interval->CONSUMO_DA) ? self::decimal((string) $interval->CONSUMO_DA) : null,
                consumptionTo: isset($interval->CONSUMO_A) ? self::decimal((string) $interval->CONSUMO_A) : null,
            );
        }

        return $prices;
    }

    // Il percorso e le ripetizioni contano, l'ordine dei fratelli no.
    public static function fingerprint(SimpleXMLElement $element): string
    {
        $children = [];
        foreach ($element as $child) {
            $children[] = self::fingerprint($child);
        }
        sort($children, SORT_STRING);

        return hash('sha256', serialize([$element->getName(), trim((string) $element), $children]));
    }

    private static function single(?SimpleXMLElement $node, string $name): SimpleXMLElement
    {
        if ($node === null || count($node) !== 1) {
            throw new DomainException("Campo $name mancante o ripetuto.");
        }

        return $node;
    }

    private static function required(?SimpleXMLElement $node, string $field, int $maxLength = 8): string
    {
        $text = trim((string) self::single($node, $field));
        if ($text === '' || mb_strlen($text) > $maxLength) {
            throw new DomainException("Campo $field assente o troppo lungo.");
        }

        return $text;
    }

    private static function optional(string $text): ?string
    {
        $text = trim($text);
        if (mb_strlen($text) > 8) {
            throw new DomainException('Codice della componente di prezzo troppo lungo.');
        }

        return $text === '' ? null : $text;
    }

    private static function decimal(string $text): string
    {
        $text = trim($text);
        if (!preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,12})?$/D', $text)) {
            throw new DomainException('Prezzo o scaglione non rappresentabile in DECIMAL(24,12).');
        }

        return $text;
    }

    private static function date(string $text): string
    {
        $text = trim($text);
        $date = DateTimeImmutable::createFromFormat('!d/m/Y_H:i:s', $text);
        if ($date === false || $date->format('d/m/Y_H:i:s') !== $text) {
            throw new DomainException('Data di validità commerciale non valida.');
        }

        return $date->format('Y-m-d H:i:s');
    }
}
