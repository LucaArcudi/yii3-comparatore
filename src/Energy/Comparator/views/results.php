<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Comparator\ComparatorInput;
use App\Energy\Comparator\ComparatorPresenter;
use App\Energy\Comparator\ComparatorResult;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use Brick\Math\RoundingMode;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var string $edition
 * @var string $today
 * @var ComparatorInput $input
 * @var ComparatorResult $result
 * @var array<int,array> $versions
 * @var callable $gridUrlCreator
 * @var array<string,string> $query
 */

$presenter = new ComparatorPresenter($input, $edition);
$simulation = $input->simulation;
$heading = SimulationPresenter::heading($simulation, $input->profile(), $simulation->toIndexPrice());
$reference = $result->reference;
$summary = '';
if ($edition < $today) {
    $summary .= Html::div(Translate::t('Ultimo catalogo del {date}. Verifica la disponibilità presso il venditore.', [
        'date' => CatalogPresenter::date($edition),
    ]), ['class' => 'alert alert-warning py-2']);
}
if ($result->current !== null) {
    $id = (int) $input->current->version;
    $summary .= Html::a(
        (string) $versions[$id]['name'] . ' · ' . $input->current->code . ' · #' . $id,
        '/energy/offer/view/' . (int) $versions[$id]['id'] . '?version=' . $id,
        [
            'target' => '_blank', 'rel' => 'noopener', 'class' => 'd-block text-break',
        ],
    );
    foreach ($result->current->reasons as $reason) {
        $summary .= Html::div($reason, ['class' => 'text-warning-emphasis']);
    }
    $summary .= SimulationPresenter::descriptions($result->current->descriptions);
    $summary .= $presenter->choices($id, $result->current, current: true);
}
if ($simulation->toIndexPrice() !== null) {
    $summary .= $result->lossRate === null
        ? Html::div(Translate::t('Manca il fattore di perdita di rete. Le offerte al PUN restano fuori classifica e un contratto attuale al PUN non genera risparmi.'), ['class' => 'alert alert-warning'])
        : Html::div(SimulationPresenter::punLosses($result->lossRate), ['class' => 'small text-muted mb-2']);
}
if ($result->missingDomesticRates) {
    $summary .= Html::div(Translate::t('Parametri domestici incompleti per questa edizione. Classifica e risparmi sospesi fino al prossimo aggiornamento.'), ['class' => 'alert alert-warning']);
} elseif ($result->checkManualPrices) {
    $summary .= Html::div(Translate::t('Risparmio non disponibile. Verifica gli importi e le unità di misura inseriti per il contratto attuale.'), ['class' => 'alert alert-warning']);
} elseif ($reference !== null) {
    $summary .= Html::div(Translate::t('Contratto attuale · {annual} all’anno · {monthly} al mese', [
        'annual' => SimulationPresenter::money($reference),
        'monthly' => SimulationPresenter::money($reference->dividedBy(12, 2, RoundingMode::HalfUp)),
    ]), ['class' => 'fs-5 fw-semibold']);
    if ($result->referenceBill !== null) {
        $items = '';
        foreach (SimulationPresenter::billSummary($result->referenceBill) as $label => $value) {
            $items .= Html::div($label . ' · ' . $value);
        }
        $summary .= Html::tag('details', Html::tag('summary', Translate::t('Voci incluse')) . $items, ['class' => 'small mb-2'])->encode(false);
    }
    $summary .= Html::div(Translate::t('{cheaper} offerte più convenienti su {ranked} in classifica.', [
        'cheaper' => $result->cheaper, 'ranked' => count($result->ranked),
    ]), ['class' => 'mb-2']);
} elseif ($input->current->contract !== 'none') {
    $summary .= Html::div(Translate::t('Risparmio non disponibile. Completa le scelte del contratto attuale oppure inserisci i prezzi manualmente.'), ['class' => 'alert alert-warning']);
}
$summary .= Html::div(SimulationPresenter::scope($input->customer === '01' && !$result->missingDomesticRates)
    . ' ' . Translate::t('Il PUN ipotizzato e i parametri pubblicati il {date} restano costanti per 12 mesi. Verifica i requisiti del venditore.', [
        'date' => CatalogPresenter::date($edition),
    ]), ['class' => 'small text-muted']);
if ($result->excluded !== []) {
    $reasons = '';
    foreach ($result->excluded as $label => $count) {
        $reasons .= Html::div($label . ' · ' . $count);
    }
    $summary .= Html::tag('details', Html::tag('summary', Translate::t('Escluse per i requisiti') . ' · ' . array_sum($result->excluded))
        . $reasons, ['class' => 'small mt-2'])->encode(false);
}
$sections = [
    'ranked' => [Translate::t('Classifica'), count($result->ranked)],
    'review' => [Translate::t('Da approfondire'), count($result->review)],
    'unavailable' => [Translate::t('Non calcolabili'), count($result->unavailable)],
];
$buttons = '';
foreach ($sections as $section => [$label, $count]) {
    $buttons .= Html::button($label . ' · ' . $count, [
        'type' => 'submit', 'form' => 'energy-comparator', 'name' => 'show', 'value' => $section,
        'class' => 'btn btn-sm ' . ($input->section === $section ? 'btn-primary' : 'btn-outline-secondary'),
        'aria-pressed' => $input->section === $section ? 'true' : 'false',
    ]);
}
echo Card::render(
    title: $heading,
    body: $summary,
    icon: 'fa-solid fa-calculator',
    variant: 'info',
    footer: (string) Html::div($buttons, ['class' => 'd-flex flex-wrap gap-2'])->encode(false),
);

$toolbar = '';
if ($reference !== null) {
    $toolbar .= Html::tag('label', Html::checkbox('cheaper', '1', [
        'form' => 'energy-comparator', 'checked' => $input->cheaper, 'class' => 'form-check-input me-2',
    ]) . Html::encode(Translate::t('Solo più convenienti')), ['class' => $input->section === 'ranked' ? 'small' : 'd-none'])->encode(false);
}
$toolbar .= Html::textInput('search', $input->search, [
    'form' => 'energy-comparator', 'class' => 'form-control form-control-sm w-auto',
    'maxlength' => 100, 'placeholder' => Translate::t('Nome, codice o P. IVA'), 'aria-label' => Translate::t('Cerca offerte'),
]);
$toolbar .= Html::button(Translate::t('Filtra'), [
    'type' => 'submit', 'form' => 'energy-comparator', 'class' => 'btn btn-sm btn-outline-primary',
]);
$ranked = $input->section === 'ranked';
/** @var IterableDataReader $reader */
$reader = new IterableDataReader($result->rows($input));
echo Grid::render(
    title: $sections[$input->section][0],
    reader: $reader,
    toolbar: (string) Html::div($toolbar, ['class' => 'd-flex flex-wrap align-items-center gap-2'])->encode(false),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $query,
    pageSize: 15,
    columns: [
        new DataColumn(
            header: Translate::t('Offerta'),
            bodyAttributes: ['class' => 'text-wrap'],
            content: $presenter->offer(...),
            encodeContent: false,
            withSorting: false,
        ),
        new DataColumn(
            header: Translate::t('Spesa annua stimata'),
            content: $presenter->price(...),
            visible: $ranked,
            encodeContent: false,
            withSorting: false,
        ),
        new DataColumn(
            header: Translate::t('Risparmio annuo'),
            content: $presenter->savings(...),
            visible: $ranked && $reference !== null,
            encodeContent: false,
            withSorting: false,
        ),
        new DataColumn(
            header: $ranked ? Translate::t('Condizioni') : Translate::t('Motivo'),
            bodyAttributes: ['class' => 'text-wrap'],
            content: $presenter->conditions(...),
            encodeContent: false,
            withSorting: false,
        ),
    ],
);
echo $presenter->hiddenChoices();
