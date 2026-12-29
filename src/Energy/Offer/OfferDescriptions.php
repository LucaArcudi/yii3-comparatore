<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use SimpleXMLElement;

/** Testi del venditore disponibili anche per voci escluse e offerte non simulabili. */
final readonly class OfferDescriptions
{
    /** @var list<array{string, string}> */
    public array $indices;
    /** @var list<array{string, string}> */
    public array $components;
    /** @var list<array{string, string, string}> */
    public array $discounts;

    public function __construct(SimpleXMLElement $offer)
    {
        $indices = $components = $discounts = [];
        /** @var SimpleXMLElement $reference */
        foreach ($offer->RiferimentiPrezzoEnergia ?? [] as $reference) {
            $indices[] = [trim((string) $reference->IDX_PREZZO_ENERGIA), trim((string) $reference->ALTRO)];
        }
        /** @var SimpleXMLElement $charge */
        foreach ($offer->ComponenteImpresa ?? [] as $charge) {
            $text = trim((string) $charge->DESCRIZIONE);
            if ($text !== '') {
                $components[] = [trim((string) $charge->NOME), $text];
            }
        }
        /** @var SimpleXMLElement $dispatch */
        foreach ($offer->Dispacciamento ?? [] as $dispatch) {
            $text = trim((string) $dispatch->DESCRIZIONE);
            $name = trim((string) $dispatch->NOME);
            if ($name !== '' || $text !== '') {
                $components[] = [trim('D' . (string) $dispatch->TIPO_DISPACCIAMENTO . ' ' . $name), $text];
            }
        }
        /** @var SimpleXMLElement $discount */
        foreach ($offer->Sconto ?? [] as $discount) {
            $text = trim((string) $discount->DESCRIZIONE);
            $requirement = trim((string) $discount->Condizione?->DESCRIZIONE_CONDIZIONE);
            if ($text !== '' || $requirement !== '') {
                $discounts[] = [trim((string) $discount->NOME), $text, $requirement];
            }
        }
        $this->indices = $indices;
        $this->components = $components;
        $this->discounts = $discounts;
    }
}
