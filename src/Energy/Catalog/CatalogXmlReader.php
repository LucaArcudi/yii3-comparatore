<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Energy\Offer\OfferEntity;
use App\Energy\Offer\OfferInput;
use DomainException;
use Generator;
use SimpleXMLElement;
use XMLReader;

final class CatalogXmlReader
{
    public const XML_NAMESPACE = 'http://www.acquirenteunico.it/schemas/SII_AU/OffertaRetail/01';

    /** @return Generator<int, OfferInput> */
    public function offers(string $path): Generator
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();
        try {
            if (!$reader->open($path, null, LIBXML_NONET)) {
                throw new DomainException('Impossibile aprire il catalogo XML.');
            }

            $seen = [];
            $closed = false;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new DomainException('DTD non consentita nel catalogo.');
                }
                if ($reader->depth === 0 && $reader->nodeType === XMLReader::END_ELEMENT) {
                    $closed = true;
                }
                if ($reader->depth === 1 && in_array($reader->nodeType, [XMLReader::TEXT, XMLReader::CDATA], true)) {
                    throw new DomainException('Testo inatteso tra le offerte.');
                }
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->depth > 1) {
                    continue;
                }

                $expected = $reader->depth === 0 ? 'ListaOfferteMercatoLibero' : 'offerta';
                if ($reader->namespaceURI !== self::XML_NAMESPACE || $reader->localName !== $expected) {
                    throw new DomainException('Elemento o namespace inatteso nel catalogo.');
                }
                if ($reader->depth === 0) {
                    continue;
                }

                $xml = $reader->readOuterXml();
                if ($xml === '' || libxml_get_last_error() !== false) {
                    throw new DomainException('XML non valido o incompleto.');
                }
                $node = new SimpleXMLElement($xml, LIBXML_NONET, false, self::XML_NAMESPACE);
                if ($node->xpath('descendant::*[namespace-uri() != "' . self::XML_NAMESPACE . '"]') !== []) {
                    throw new DomainException('Namespace inatteso nella singola offerta.');
                }

                $offer = new OfferInput($node, $xml);
                $key = OfferEntity::key($offer->code, $offer->sellerVat);
                if (isset($seen[$key])) {
                    throw new DomainException("COD_OFFERTA duplicato: $offer->code.");
                }
                $seen[$key] = true;
                yield $offer;
            }

            if (!$closed || libxml_get_last_error() !== false) {
                throw new DomainException('XML non valido o incompleto.');
            }
            if ($seen === []) {
                throw new DomainException('Catalogo privo di offerte.');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
