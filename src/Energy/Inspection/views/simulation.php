<?php

declare(strict_types=1);

use App\Energy\Inspection\ImpactLine;
use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactResult;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\SimulationInput;
use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var ImpactSimulation $simulation
 * @var SimulationInput $input
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var ImpactResult|null $impact
 * @var string $from
 * @var string $to
 */

$body = '';
$differenceOnly = $simulation->index !== null && !$input->usesHistory() && $impact?->indexPrice === null;
if ($simulation->canCalculate()) {
    require __DIR__ . '/simulation-form.php';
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

$indexLabel = $input->usesHistory() ? Translate::t('PUN storico') : Translate::t('Indice ipotizzato');
if ($impact !== null && $profile !== null) {
    $summary = ImpactPresenter::summary($impact, $from, $to, $differenceOnly);
    $heading = $differenceOnly ? Translate::t('Impatto a parità di indice') : Translate::t('Stima annua');
    if ($impact->indexPrice !== null) {
        if ($input->usesHistory()) {
            $heading .= ' · ' . Translate::t('Portale Offerte') . ' · ' . MarketPricePresenter::period($input->indexFrom, $input->indexTo);
        }
        $heading .= ' · ' . $indexLabel . ' ' . ImpactPresenter::indexPrice($impact->indexPrice);
    }
    $body .= Html::h4(
        $heading . ' · ' . ImpactPresenter::consumption($profile->kwh()),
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
    if (!$differenceOnly && $impact->energy !== null && $impact->annualCharges !== null) {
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
        tools: ImpactPresenter::badge($simulation, $differenceOnly),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: match (true) {
            !$simulation->canCalculate() => null,
            $differenceOnly => Translate::t('Il confronto isola le variazioni di spread e quote fisse. La spesa effettiva dipende anche dalle oscillazioni dell’indice.'),
            $simulation->index !== null => Translate::t('La stima riguarda le sole voci in tabella. Esclude oscillazioni di mercato, perdite e costi di rete, imposte e altri oneri di bolletta.'),
            default => Translate::t('La stima riguarda le sole componenti confrontabili in €/kWh e €/anno. Sono esclusi imposte, rete e altri oneri di bolletta.'),
        },
    ) ?>
    <?php if ($impact !== null && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($impact->lines);
        ?>
        <?= Grid::render(
            title: $differenceOnly ? Translate::t('Spread e quote fisse · Importi annui') : Translate::t('Costi annui per componente'),
            reader: $costs,
            queryParameters: [],
            pageSize: max(1, count($impact->lines)),
            columns: [
                new DataColumn(
                    header: Translate::t('Voce'),
                    content: static fn(ImpactLine $line): string => $line->component ?? $indexLabel,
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
                    visible: !$differenceOnly,
                    content: static fn(ImpactLine $line): string => ImpactPresenter::percent($line->amount),
                    withSorting: false,
                ),
            ],
        ) ?>
    <?php endif ?>
</section>
