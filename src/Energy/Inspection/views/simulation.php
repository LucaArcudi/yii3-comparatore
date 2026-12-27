<?php

declare(strict_types=1);

use App\Energy\Inspection\ImpactLine;
use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactResult;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\SimulationInput;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Forms\FormTheme;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\Yii\View\Renderer\Csrf;

/**
 * @var ImpactSimulation $simulation
 * @var SimulationInput $input
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var ImpactResult|null $impact
 * @var string $currentUrl
 * @var string $from
 * @var string $to
 * @var Csrf $csrf
 */

$body = '';
if ($simulation->canCalculate()) {
    FormTheme::boot();
    $rules = $input->getRules();
    $controls = '';
    foreach (SimulationInput::FIELDS as $field) {
        $label = strtoupper($field) . ' (kWh)';
        $controls .= Html::div(TextInput::render(
            name: $field,
            label: $label,
            value: (string) $input->{$field},
            inputAttributes: [
                'aria-label' => $label,
                'inputmode' => 'decimal',
                'pattern' => SimulationInput::PATTERN,
                'autocomplete' => 'off',
            ],
            validationRules: $rules[$field],
            validationErrors: $errors[$field] ?? [],
            validated: $profile !== null || $errors !== [],
        ), ['class' => 'col-12 col-sm-4 col-lg-3'])->encode(false);
    }
    $controls .= Html::div(
        (string) Html::button(Translate::t('Calcola impatto'), ['class' => 'btn btn-primary btn-lg w-100', 'type' => 'submit']),
        ['class' => 'col-12 col-lg-3 mb-3'],
    )->encode(false);

    $body .= Html::form($currentUrl . '#simulation', 'post', [
        'class' => 'app-validation-form',
        'data-validated' => $errors === [] ? '0' : '1',
    ])->content($csrf->hiddenInput() . Html::div($controls, ['class' => 'row gx-3 align-items-end'])->encode(false))->encode(false);
    $body .= Html::div(Translate::t('Inserisci i kWh annui per fascia senza separatori delle migliaia. Puoi usare fino a tre decimali.'), ['class' => 'small text-muted']);
}

if ($simulation->exclusions !== []) {
    $items = '';
    foreach ($simulation->exclusions as [$reason, $component]) {
        $items .= Html::li(ImpactPresenter::exclusion($reason, $component));
    }
    $body .= Html::div(
        (string) Html::strong($simulation->canCalculate()
            ? Translate::t('Stima parziale. Le voci seguenti restano escluse e possono cambiare il risultato.')
            : Translate::t('Voci escluse dal calcolo'))
        . Html::tag('ul', $items, ['class' => 'mb-0 mt-1 text-break'])->encode(false),
        ['class' => 'alert alert-warning mb-0' . ($simulation->canCalculate() ? ' mt-3' : '')],
    )->encode(false);
}

if ($impact !== null && $profile !== null) {
    $total = $impact->total;
    $summary = [
        $from => ImpactPresenter::money($total->before),
        $to => ImpactPresenter::money($total->after),
        Translate::t('Differenza annua') => ImpactPresenter::money($total->difference(), signed: true),
        Translate::t('Differenza media mensile') => ImpactPresenter::money($total->monthlyDifference(), signed: true),
        Translate::t('Variazione sulle voci incluse') => ImpactPresenter::percent($total),
    ];
    $body .= Html::h4(
        Translate::t('Stima annua') . ' · ' . ImpactPresenter::consumption($profile->kwh()),
        ['class' => 'h6 mt-3 pt-3 border-top'],
    );
    $metrics = '';
    foreach ($summary as $label => $value) {
        $metrics .= Html::div(
            (string) Html::tag('dt', $label, ['class' => 'small text-muted fw-normal'])
            . Html::tag('dd', $value, ['class' => 'fs-5 fw-semibold text-break mb-0']),
            ['class' => 'col-6 col-md-4 col-xl'],
        )->encode(false);
    }
    $body .= Html::tag('dl', $metrics, ['class' => 'row g-2 mb-0', 'aria-live' => 'polite'])->encode(false);
    if ($impact->energy !== null && $impact->hasAnnualCharge) {
        $body .= Html::div(
            Translate::t('Sole voci a consumo') . ' · '
            . ImpactPresenter::money($impact->energy->before) . ' → ' . ImpactPresenter::money($impact->energy->after)
            . ' (' . ImpactPresenter::percent($impact->energy) . ')',
            ['class' => 'mt-3'],
        );
    }
}

?>
<section id="simulation">
    <?= Card::render(
        title: Translate::t('Simulazione economica'),
        body: $body,
        subtitle: $impact === null && $errors === [] && $simulation->canCalculate() ? Translate::t('Profilo di consumo annuale di esempio, modificabile.') : null,
        tools: ImpactPresenter::badge($simulation),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: $simulation->canCalculate() ? Translate::t('La stima riguarda le sole componenti confrontabili in €/kWh e €/anno. Sono esclusi imposte, rete e altri oneri di bolletta.') : null,
    ) ?>
    <?php if ($impact !== null && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($impact->lines);
        ?>
        <?= Grid::render(
            title: Translate::t('Costi annui per componente'),
            reader: $costs,
            queryParameters: [],
            pageSize: max(1, count($impact->lines)),
            columns: [
                new DataColumn(
                    property: 'component',
                    header: Translate::t('Voce'),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-wrap'],
                ),
                new DataColumn(
                    header: Translate::t('Fascia'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => ImpactPresenter::band($line->band),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Consumo'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => $line->band === OfferComponent::ANNUAL
                        ? '–' : ImpactPresenter::consumption($profile->kwh($line->band)),
                    withSorting: false,
                ),
                new DataColumn(
                    header: $from,
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => ImpactPresenter::money($line->amount->before, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: $to,
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => ImpactPresenter::money($line->amount->after, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Differenza'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => ImpactPresenter::money($line->amount->difference(), signed: true, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Variazione'),
                    content: static fn(ImpactLine $line): string => ImpactPresenter::percent($line->amount),
                    withSorting: false,
                ),
            ],
        ) ?>
    <?php endif ?>
</section>
