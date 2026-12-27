<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\OfferInput;
use SimpleXMLElement;

final class InspectionComparator
{
    // L'import conserva l'ordine originale, che può variare tra due edizioni.
    private const KEYS = [
        'ComponenteImpresa' => OfferComponent::IDENTITY,
        'IntervalloPrezzi' => ['FASCIA_COMPONENTE', 'UNITA_MISURA', 'TIPO_PREZZO', 'CONSUMO_DA', 'CONSUMO_A'],
        'Sconto' => ['NOME'],
        'PrezziSconto' => ['TIPOLOGIA', 'UNITA_MISURA'],
        'MetodoPagamento' => ['MODALITA_PAGAMENTO'],
    ];

    /** @return list<InspectionChange> */
    public function changes(string $before, string $after): array
    {
        $old = new SimpleXMLElement($before, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $new = new SimpleXMLElement($after, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);

        $bands = [
            'before' => trim((string) $old->TipoPrezzo?->TIPOLOGIA_FASCE),
            'after' => trim((string) $new->TipoPrezzo?->TIPOLOGIA_FASCE),
        ];

        return $this->compare($old, $new, '', $bands);
    }

    /** @return list<InspectionChange> */
    private function compare(?SimpleXMLElement $old, ?SimpleXMLElement $new, string $path, array $price): array
    {
        $left = $this->groups($old);
        $right = $this->groups($new);
        $before = $old === null ? null : trim((string) $old);
        $after = $new === null ? null : trim((string) $new);
        $changes = [];
        $leaf = $left === [] && $right === [];
        if ($before !== $after && ($leaf || ($before ?? '') !== '' || ($after ?? '') !== '')) {
            $amount = in_array($path, ['ComponenteImpresa/IntervalloPrezzi/PREZZO', 'Sconto/PrezziSconto/PREZZO'], true);
            $changes[] = new InspectionChange($path, $before, $after, $amount ? $price : []);
        }

        $keys = array_keys($left + $right);
        sort($keys, SORT_STRING);
        foreach ($keys as $key) {
            $previous = $left[$key] ?? [];
            $current = $right[$key] ?? [];
            $sample = $previous[0] ?? $current[0];
            $name = $sample->getName();
            $childPath = $path === '' ? $name : $path . '/' . $name;
            $context = $this->priceContext($sample, $price);
            array_push($changes, ...$this->compareGroup($previous, $current, $childPath, $context));
        }

        return $changes;
    }

    /**
     * @param list<SimpleXMLElement> $previous
     * @param list<SimpleXMLElement> $current
     * @return list<InspectionChange>
     */
    private function compareGroup(array $previous, array $current, string $path, array $context): array
    {
        $sample = $previous[0] ?? $current[0];
        $name = $sample->getName();
        $repeated = count($previous) > 1 || count($current) > 1;
        // Una fascia 01 può indicare sia F1 sia il prezzo monorario.
        $differentBands = $name === 'IntervalloPrezzi' && $context['band'] !== ''
            && $context['before'] !== $context['after'] && $previous !== [] && $current !== [];
        if (!$repeated && !$differentBands) {
            return $this->compare($previous[0] ?? null, $current[0] ?? null, $path, $context);
        }

        // Annulla le occorrenze identiche una per volta, anche per le liste di codici.
        [$previous, $current] = $this->unmatched($previous, $current);
        if ($previous === [] && $current === []) {
            return [];
        }
        // Non attribuire un prezzo o una descrizione a un blocco scelto per posizione.
        $multiple = count($previous) > 1 || count($current) > 1;
        if (isset(self::KEYS[$name]) || ($multiple && count($sample->children(CatalogXmlReader::XML_NAMESPACE) ?? []) > 0)) {
            return [new InspectionChange($path, $this->blocks($previous), $this->blocks($current), ambiguous: true)];
        }
        if (!$multiple) {
            return $this->compare($previous[0] ?? null, $current[0] ?? null, $path, $context);
        }

        $changes = [];
        foreach ($previous as $item) {
            array_push($changes, ...$this->compare($item, null, $path, $context));
        }
        foreach ($current as $item) {
            array_push($changes, ...$this->compare(null, $item, $path, $context));
        }

        return $changes;
    }

    /** @return array<string, list<SimpleXMLElement>> */
    private function groups(?SimpleXMLElement $parent): array
    {
        $groups = [];
        foreach ($parent ?? [] as $child) {
            $name = $child->getName();
            $values = [];
            foreach (self::KEYS[$name] ?? [] as $field) {
                $values[] = trim((string) $child->{$field});
            }
            $groups[$name . serialize($values)][] = $child;
        }

        return $groups;
    }

    /**
     * @param list<SimpleXMLElement> $previous
     * @param list<SimpleXMLElement> $current
     * @return array{list<SimpleXMLElement>, list<SimpleXMLElement>}
     */
    private function unmatched(array $previous, array $current): array
    {
        $hashes = array_map(OfferInput::fingerprint(...), $current);
        foreach ($previous as $index => $node) {
            $match = array_search(OfferInput::fingerprint($node), $hashes, true);
            if ($match !== false) {
                unset($previous[$index], $current[$match], $hashes[$match]);
            }
        }

        return [array_values($previous), array_values($current)];
    }

    /** @param list<SimpleXMLElement> $nodes */
    private function blocks(array $nodes): ?string
    {
        return $nodes === [] ? null : implode("\n", array_map(static fn(SimpleXMLElement $node): string => (string) $node->asXML(), $nodes));
    }

    private function priceContext(SimpleXMLElement $node, array $parent): array
    {
        return match ($node->getName()) {
            'ComponenteImpresa', 'Sconto' => $parent + ['component' => trim((string) $node->NOME)],
            'IntervalloPrezzi', 'PrezziSconto' => $parent + [
                'band' => trim((string) $node->FASCIA_COMPONENTE),
                'unit' => trim((string) $node->UNITA_MISURA),
                'consumption_from' => isset($node->CONSUMO_DA) ? trim((string) $node->CONSUMO_DA) : null,
                'consumption_to' => isset($node->CONSUMO_A) ? trim((string) $node->CONSUMO_A) : null,
            ],
            default => $parent,
        };
    }
}
