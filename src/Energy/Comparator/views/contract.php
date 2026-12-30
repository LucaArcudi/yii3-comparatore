<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Comparator\ComparatorInput;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Html\Html;

/**
 * @var ComparatorInput $input
 * @var array<int,array> $versions
 * @var array<string,list<string>> $errors
 * @var Closure(string,string,string,array,array=,?string=):string $select
 * @var Closure(string,string=):string $column
 * @var bool $validated
 */

$current = $input->current;
$contracts = ['none' => Translate::t('Solo classifica')];
if ($input->canViewOffers) {
    $contracts['catalog'] = Translate::t('Codice offerta in bolletta');
}
$contracts += [
    'mono' => Translate::t('Fisso monorario'),
    'dual' => Translate::t('Fisso biorario F1 / F23'),
    'tri' => Translate::t('Fisso triorario'),
    'pun' => Translate::t('PUN + spread'),
];
$contractInputs = $column(
    $select('contract', Translate::t('Il tuo contratto attuale'), $current->contract, $contracts),
    'col-12 col-md-6 col-xl-4',
);

if ($input->canViewOffers) {
    $catalog = $column(TextInput::render(
        name: 'code',
        label: Translate::t('Codice offerta'),
        value: $current->code,
        inputAttributes: ['maxlength' => 64, 'autocomplete' => 'off'],
        validationErrors: $errors['code'] ?? [],
        validated: $validated,
    ), 'col-12 col-md-8');
    $catalog .= $column((string) Html::button(Translate::t('Cerca versioni'), [
        'type' => 'submit', 'name' => 'lookup', 'value' => '1', 'formnovalidate' => true,
        'formaction' => '/energy/comparator#contract-fields', 'class' => 'btn btn-outline-primary w-100 mb-3',
    ]), 'col-12 col-md-4');
    if ($versions !== []) {
        $labels = [];
        foreach ($versions as $id => $version) {
            $labels[$id] = (string) $version['name'] . ' · ' . Translate::t('Versione osservata dal') . ' '
                . CatalogPresenter::date((string) $version['observed_from']) . ' · #' . $id;
        }
        $catalog .= $column($select(
            'version',
            Translate::t('Condizioni del contratto'),
            $current->version,
            $labels,
            [],
            Translate::t('Seleziona la versione in vigore'),
        ), 'col-12');
        $catalog .= Html::div(Translate::t('Usa questa versione solo se i prezzi base corrispondono alla tua bolletta. Escludiamo bonus e costi di ingresso. Per sconti attivi o rinnovi inserisci i prezzi manualmente.'), ['class' => 'small text-muted']);
    }
    $contractInputs .= Html::tag(
        'fieldset',
        (string) Html::div($catalog, ['class' => 'row gx-3 align-items-end'])->encode(false),
        ['data-contract-fields' => 'catalog', 'class' => 'col-12 col-xl-8'],
    )->encode(false);
}

$manual = 'mono dual tri pun';
foreach ([
    'rate' => [$manual, Translate::t('Prezzo o spread (€/kWh)')],
    'rate2' => ['dual tri', Translate::t('F23 o F2 (€/kWh)')],
    'rate3' => ['tri', 'F3 (€/kWh)'],
    'monthly' => [$manual, Translate::t('Quota fissa (€/mese)')],
    'dispatch' => [$manual, Translate::t('Dispacciamento (€/kWh)')],
    'other' => [$manual, Translate::t('Altre voci nette (€/anno)')],
] as $name => [$modes, $label]) {
    $contractInputs .= Html::tag('fieldset', TextInput::render(
        name: $name,
        label: $label,
        value: (string) $current->{$name},
        inputAttributes: ['inputmode' => 'decimal', 'required' => true],
        validationErrors: $errors[$name] ?? [],
        validated: $validated,
    ), [
        'class' => 'col-6 col-md-4 col-xl-2', 'data-contract-fields' => $modes,
        'data-mono' => $name === 'rate' ? Translate::t('Prezzo (€/kWh)') : null,
        'data-pun' => $name === 'rate' ? Translate::t('Spread (€/kWh)') : null,
        'data-dual' => $name === 'rate' ? 'F1 (€/kWh)' : ($name === 'rate2' ? 'F23 (€/kWh)' : null),
        'data-tri' => $name === 'rate' ? 'F1 (€/kWh)' : ($name === 'rate2' ? 'F2 (€/kWh)' : null),
    ])->encode(false);
}
$contractInputs .= Html::tag(
    'fieldset',
    Translate::t('Inserisci solo prezzi di vendita al netto di rete, oneri, accisa e IVA. Se il prezzo comprende il dispacciamento, lascia zero. In altre voci includi quota potenza e costi annui mancanti, sottraendo gli sconti imponibili attivi. Per il PUN indica soltanto lo spread.'),
    ['class' => 'col-12 small text-muted', 'data-contract-fields' => $manual],
);
$contractFields = (string) Html::div($contractInputs, ['class' => 'row gx-3 align-items-end border-top pt-3', 'id' => 'contract-fields'])->encode(false);
