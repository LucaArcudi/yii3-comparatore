<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Offer\OfferPresenter;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;
use Brick\Math\RoundingMode;
use Yiisoft\Html\Html;

final class ComparatorPresenter
{
    /** @var array<int,array<string,string>> */
    private array $offPage;

    public function __construct(private readonly ComparatorInput $input, private readonly string $edition)
    {
        $this->offPage = $input->choices;
    }

    public function offer(ComparedOffer $offer): string
    {
        $name = $this->input->canViewOffers
            ? Html::a($offer->name, '/energy/offer/view/' . $offer->id . '?version=' . $offer->version . '&edition=' . $this->edition, [
                'target' => '_blank', 'rel' => 'noopener', 'class' => 'fw-semibold text-break',
            ])
            : Html::tag('strong', $offer->name);
        $type = (string) (OfferPresenter::offerTypes()[$offer->priceType] ?? $offer->priceType);
        $subtitle = $type . ' · ' . Translate::t('Scadenza') . ' ' . CatalogPresenter::date($offer->validTo);
        $info = Html::div($offer->channels) . Html::div($offer->payment)
            . Html::div(Translate::t('P. IVA venditore') . ' ' . $offer->seller)
            . SimulationPresenter::descriptions($offer->quote->descriptions);
        return $name . Html::div($offer->code, ['class' => 'small text-break text-muted'])
            . $this->details($subtitle, $info);
    }

    public function price(ComparedOffer $offer): string
    {
        $estimate = $offer->quote->estimate;
        if ($estimate === null) {
            return '–';
        }
        $items = '';
        foreach (SimulationPresenter::summary($estimate) as $label => $value) {
            $items .= Html::div($label . ' · ' . $value);
        }
        return Html::tag('strong', SimulationPresenter::money($estimate->total))
            . Html::div(SimulationPresenter::money($estimate->monthlyAverage()) . ' / ' . Translate::t('mese'), ['class' => 'text-muted small'])
            . $this->details(Translate::t('Voci incluse'), $items);
    }

    public function savings(ComparedOffer $offer): string
    {
        $saving = $offer->saving;
        if ($saving === null) {
            return '–';
        }
        $monthly = $saving->dividedBy(12, 2, RoundingMode::HalfUp);
        $tone = $saving->isPositive() ? 'text-success' : ($saving->isNegative() ? 'text-danger' : 'text-muted');
        return Html::tag('strong', SimulationPresenter::money($saving, signed: true), ['class' => $tone])
            . Html::div(SimulationPresenter::money($monthly, signed: true) . ' / ' . Translate::t('mese'), ['class' => 'small']);
    }

    public function conditions(ComparedOffer $offer): string
    {
        $text = '';
        foreach ($offer->quote->reasons as $reason) {
            $text .= Html::div($reason, ['class' => 'small mb-1 text-break']);
        }
        $text .= $this->warnings($offer);
        $text .= $this->choices($offer->version, $offer->quote);

        return $text === '' ? Badge::render(Translate::t('Compatibile con i filtri'), 'success') : $text;
    }

    public function warnings(ComparedOffer $offer): string
    {
        if ($offer->warnings === []) {
            return '';
        }
        $warnings = '';
        foreach ($offer->warnings as $warning) {
            $warnings .= Html::div($warning, ['class' => 'mb-2 text-break']);
        }
        return $this->details(Translate::t('Requisiti da verificare') . ' (' . count($offer->warnings) . ')', $warnings, 'text-warning-emphasis');
    }

    public function choices(int $version, OfferQuote $quote, bool $current = false): string
    {
        unset($this->offPage[$version]);
        $selected = $this->input->choices[$version] ?? [];
        $prefix = 'choices[' . $version . ']';
        $fields = '';
        $options = $quote->options;
        $preview = '';
        if ($quote->scenarios !== null) {
            foreach (SimulationPresenter::scenarios($quote->scenarios) as $label => $cost) {
                $preview .= Html::div($label . ' · ' . $cost . ' / ' . Translate::t('anno'), ['class' => 'small fw-semibold']);
            }
        }
        foreach (SimulationPresenter::decisionLabels($options, $this->input->profile(), $current) as $key => $label) {
            $fields .= Html::tag(
                'label',
                Html::encode($label)
                . Html::select($prefix . '[' . $key . ']')->addAttributes([
                    'form' => 'energy-comparator', 'class' => 'form-select form-select-sm',
                ])->prompt(Translate::t('Da verificare'))
                    ->optionsData(SimulationPresenter::decisionChoices(isset($options->discountsToCheck[$key])))->value($selected[$key] ?? ''),
                ['class' => 'd-block mb-2 text-break'],
            )->encode(false);
        }
        foreach ($options->tariffChoices as $field => $allowed) {
            $label = match ($field) {
                'custom' => Translate::t('Dispacciamento del venditore (99)'),
                'capacity' => Translate::t('Mercato della capacità'),
                'reintegration' => Translate::t('Servizio di riferimento'),
                'customer' => Translate::t('Profilo del cliente domestico'),
            };
            $fields .= Html::tag(
                'label',
                Html::encode($label)
                . Html::select($prefix . '[' . $field . ']')->addAttributes([
                    'form' => 'energy-comparator', 'class' => 'form-select form-select-sm',
                ])->prompt(Translate::t('Seleziona un elemento'))
                    ->optionsData(SimulationPresenter::tariffChoices($allowed))->value($selected[$field] ?? ''),
                ['class' => 'd-block mb-2'],
            )->encode(false);
        }
        $labels = SimulationPresenter::conditions($options);
        foreach ($options->optionalCharges + ($current ? [] : $options->confirmations) as $key => $_) {
            if ($key === 'green' && !$current) {
                continue;
            }
            $label = $labels[$key];
            if (isset($options->confirmations[$key])) {
                $label .= ' · ' . $options->confirmations[$key]->conditionDescription;
            }
            $fields .= Html::tag('label', Html::checkbox($prefix . '[' . $key . ']', '1', [
                'form' => 'energy-comparator', 'checked' => ($selected[$key] ?? '') === '1', 'class' => 'form-check-input me-2',
            ]) . Html::encode($label), ['class' => 'd-block mb-2 text-break'])->encode(false);
        }
        if ($fields === '') {
            return '';
        }
        $fields .= Html::button(Translate::t('Ricalcola'), [
            'type' => 'submit', 'form' => 'energy-comparator', 'name' => 'show', 'value' => 'ranked',
            'class' => 'btn btn-sm btn-outline-primary',
        ]);
        $label = Translate::t('Opzioni e condizioni per gli sconti');
        if ($selected !== []) {
            $label .= ' (' . count($selected) . ')';
        }
        return $preview . $this->details($label, $fields);
    }

    /** Le scelte delle altre pagine viaggiano solo nel POST, come i dati del profilo. */
    public function hiddenChoices(): string
    {
        $fields = '';
        foreach ($this->offPage as $id => $items) {
            foreach ($items as $key => $value) {
                $fields .= Html::hiddenInput('choices[' . $id . '][' . $key . ']', $value, ['form' => 'energy-comparator']);
            }
        }
        return $fields;
    }

    private function details(string $title, string $content, string $tone = 'text-primary'): string
    {
        return (string) Html::tag(
            'details',
            Html::tag('summary', $title, ['class' => $tone . ' fw-semibold'])
                . Html::div($content, ['class' => 'mt-2 text-wrap'])->encode(false),
            ['class' => 'small mt-1 text-wrap'],
        )->encode(false);
    }
}
