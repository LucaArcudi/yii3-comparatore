<?php

declare(strict_types=1);

use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\MarketPrice\PunHistory;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Forms\FormTheme;
use App\Shared\Widgets\Inputs\SelectInput;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Html\Html;
use Yiisoft\Yii\View\Renderer\Csrf;

/**
 * @var string $body
 * @var OfferIndex|null $index
 * @var bool $comparison
 * @var SimulationInput $input
 * @var PunHistory|null $punHistory
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var string $currentUrl
 * @var Csrf $csrf
 */

FormTheme::boot();
$manual = $index?->allowsManualPrice() ?? false;
$latest = $punHistory?->latestMonth();
$rules = $input->getRules();
$validated = $profile !== null || $errors !== [];
$controls = '';

if ($index !== null) {
    $params = ['code' => $index->code];
    $hint = match (true) {
        !$comparison && $latest !== null => Translate::t('Scegli il PUN mensile del Portale Offerte o inserisci un valore. La stima applica lo stesso prezzo a tutte le fasce (indice {code}).', $params),
        !$comparison => Translate::t('Inserisci la media annua dell’indice dell’offerta (codice {code}). La stima applica lo stesso prezzo a tutte le fasce.', $params),
        !$manual => Translate::t('Con un coefficiente diverso da 1 puoi confrontare solo le variazioni di spread e quote fisse a parità di indice (codice {code}).', $params),
        $latest !== null => Translate::t('Puoi usare il PUN mensile del Portale Offerte. La simulazione applica lo stesso valore a tutte le fasce di entrambe le versioni (indice {code}).', $params),
        default => Translate::t('Per stimare la spesa, inserisci la media annua dell’indice dell’offerta (codice {code}), ad esempio il PUN. La stessa media si applica a tutte le fasce di entrambe le versioni.', $params),
    };
    $body .= Html::div($hint, ['class' => 'mb-3']);
}

$bandSize = match (true) {
    $latest !== null => '',
    $manual => 'col-lg-2',
    default => 'col-lg-3',
};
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
        validated: $validated,
    ), ['class' => 'col-12 col-sm-4 ' . $bandSize])->encode(false);
}

if ($punHistory !== null && $latest !== null) {
    $modes = [];
    $start = $punHistory->lastYearStart();
    if ($start !== null) {
        $modes['year'] = Translate::t('Ultimi 12 mesi') . ' · ' . MarketPricePresenter::period($start, $latest);
    }
    $modes['latest'] = Translate::t('Ultimo mese') . ' · ' . MarketPricePresenter::month($latest);
    $modes['period'] = Translate::t('Periodo personalizzato');
    $modes['manual'] = Translate::t('Valore manuale');
    if ($comparison) {
        $modes['difference'] = Translate::t('Solo variazioni');
    }
    $controls .= Html::div(SelectInput::render(
        name: 'indexMode',
        label: Translate::t('Modalità di calcolo'),
        value: $input->indexMode,
        options: $modes,
        inputAttributes: ['data-index-mode' => 'true', 'required' => true],
        validationErrors: $errors['indexMode'] ?? [],
        validated: $validated,
    ), ['class' => 'col-12 col-lg-5'])->encode(false);

    foreach (['year' => $start, 'latest' => $latest] as $mode => $first) {
        $average = $first === null ? null : $punHistory->average($first, $latest);
        if ($average === null) {
            continue;
        }
        $controls .= Html::tag(
            'fieldset',
            (string) Html::div(Translate::t('PUN storico'), ['class' => 'app-form-field__label'])
            . Html::div(SimulationPresenter::indexPrice($average), ['class' => 'fs-5 fw-semibold']),
            ['class' => 'col-12 col-lg-4 mb-3 py-1', 'data-index-fields' => $mode],
        )->encode(false);
    }

    $months = MarketPricePresenter::options(array_reverse(array_keys($punHistory->prices)));
    foreach (['indexFrom' => Translate::t('Dal mese'), 'indexTo' => Translate::t('Al mese')] as $name => $label) {
        $controls .= Html::tag('fieldset', SelectInput::render(
            name: $name,
            label: $label,
            value: $input->{$name},
            options: $months,
            inputAttributes: ['required' => true],
            validationErrors: $errors[$name] ?? [],
            validated: $validated && $input->indexMode === 'period',
        ), ['class' => 'col-12 col-sm-6 col-lg', 'data-index-fields' => 'period'])->encode(false);
    }
} elseif (isset($errors['indexMode'])) {
    $body .= Html::div($errors['indexMode'][0], ['class' => 'alert alert-danger']);
}

if ($manual) {
    $label = Translate::t('PUN / indice (€/kWh)');
    $controls .= Html::tag('fieldset', TextInput::render(
        name: 'indexPrice',
        label: $label,
        value: $input->indexPrice,
        placeholder: $latest === null && $comparison ? Translate::t('Facoltativo') : null,
        inputAttributes: [
            'aria-label' => $label,
            'inputmode' => 'decimal',
            'pattern' => SimulationInput::INDEX_PATTERN,
            'autocomplete' => 'off',
        ],
        validationRules: $rules['indexPrice'],
        validationErrors: $errors['indexPrice'] ?? [],
        validated: $validated,
    ), [
        'class' => $latest === null ? 'col-12 col-sm-6 col-lg-3' : 'col-12 col-lg-4',
        'data-index-fields' => 'manual',
    ])->encode(false);
}
$button = $comparison ? Translate::t('Calcola impatto') : Translate::t('Stima spesa');
$controls .= Html::div(
    (string) Html::button($button, ['class' => 'btn btn-primary btn-lg w-100', 'type' => 'submit']),
    ['class' => 'col-12 col-lg-3 ms-lg-auto mb-3' . ($manual && $latest === null ? ' col-sm-6' : '')],
)->encode(false);

$body .= Html::form($currentUrl . '#simulation', 'post', [
    'class' => 'app-validation-form',
    'data-validated' => $errors === [] ? '0' : '1',
])->content($csrf->hiddenInput() . Html::div($controls, ['class' => 'row gx-3 align-items-end'])->encode(false))->encode(false);

$body .= Html::div(Translate::t('Inserisci i kWh annui per fascia senza separatori delle migliaia. Puoi usare fino a tre decimali.'), ['class' => 'small text-muted']);
if ($latest !== null) {
    $body .= Html::div(Translate::t('Lo storico arriva a {month}. La media dà lo stesso peso a ciascun mese. I valori futuri possono cambiare.', [
        'month' => MarketPricePresenter::month($latest),
    ]), ['class' => 'small text-muted']);
} elseif ($manual) {
    if ($punHistory !== null) {
        $body .= Html::div(Translate::t('Lo storico mensile del PUN non è ancora disponibile.'), ['class' => 'small text-muted']);
    }
    $body .= Html::div($comparison
        ? Translate::t('Inserisci l’indice in €/kWh (100 €/MWh = 0,100 €/kWh) o lascia il campo vuoto per confrontare solo spread e quote fisse.')
        : Translate::t('Usa un valore in €/kWh (100 €/MWh = 0,100 €/kWh).'), ['class' => 'small text-muted']);
}
