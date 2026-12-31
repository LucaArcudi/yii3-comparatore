<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\MarketPrice\PunHistory;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Forms\FormTheme;
use App\Shared\Widgets\Inputs\MultiSelectInput;
use App\Shared\Widgets\Inputs\SelectInput;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Html\Html;
use Yiisoft\Yii\View\Renderer\Csrf;

/**
 * @var string $body
 * @var OfferIndex|null $index
 * @var OfferSimulation|ImpactSimulation $simulation
 * @var bool $comparison
 * @var list<string> $editions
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
        !$comparison && $latest !== null => Translate::t('Scegli il PUN storico del Portale Offerte o inserisci un valore. La stima applica lo stesso prezzo a tutte le fasce.'),
        !$comparison => Translate::t('Inserisci la media annua dell’indice dell’offerta (codice {code}). La stima applica lo stesso prezzo a tutte le fasce.', $params),
        !$manual => Translate::t('Con un coefficiente diverso da 1 puoi confrontare le variazioni delle voci del venditore a parità di indice (codice {code}).', $params),
        $latest !== null => Translate::t('Puoi usare il PUN storico del Portale Offerte. La simulazione applica lo stesso valore a tutte le fasce di entrambe le versioni.'),
        default => Translate::t('Per stimare la spesa, inserisci la media annua dell’indice dell’offerta (codice {code}), ad esempio il PUN. La stessa media si applica a tutte le fasce di entrambe le versioni.', $params),
    };
    if ($index->allowsPunHistory() && isset($simulation->tariffs->values['lambda'])) {
        $hint .= ' ' . SimulationPresenter::punLosses($simulation->tariffs->values['lambda']);
    }
    $body .= Html::div($hint, ['class' => 'mb-3']);
}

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
    ), ['class' => 'col-6 col-lg-3'])->encode(false);
}
$options = $input->options;
if ($options->tariffDate !== null) {
    $date = ['date' => CatalogPresenter::date($options->tariffDate)];
    $note = $comparison
        ? Translate::t('Entrambe le versioni usano i parametri del {date} per isolare le variazioni dell’offerta.', $date)
        : Translate::t('Parametri di riferimento del {date}, mantenuti costanti per dodici mesi.', $date);
    if ($options->tariffSupplements !== []) {
        $note .= ' ' . Translate::t('Maggior tutela · {codes}.', ['codes' => implode(', ', $options->tariffSupplements)]);
    }
    $body .= Html::div($note, ['class' => 'small text-muted mb-3']);
}
if ($options->onlyCommercialEnergy) {
    $body .= Html::div(Translate::t('Il venditore ha classificato le sole voci a consumo utilizzabili come commercializzazione (02). Verifica nelle sue descrizioni se coprono il prezzo dell’energia.'), ['class' => 'alert alert-warning']);
}
if ($options->optionalEnergyPrices !== [] && $options->energyChoices === []) {
    $body .= Html::div(Translate::t('Il prezzo energia (04) è opzionale. Verifica quali voci coprono il consumo prima di confrontare la stima.'), ['class' => 'alert alert-warning']);
}
$controls .= Html::div(TextInput::render(
    name: 'power',
    label: Translate::t('Potenza impegnata (kW)'),
    value: $input->power,
    placeholder: $options->needsPower() ? Translate::t('Es. 4,5') : Translate::t('Facoltativa'),
    inputAttributes: [
        'inputmode' => 'decimal',
        'pattern' => SimulationInput::POWER_PATTERN,
        'autocomplete' => 'off',
    ],
    validationRules: $rules['power'],
    validationErrors: $errors['power'] ?? [],
    validated: $validated,
), ['class' => 'col-6 col-lg-3'])->encode(false);

if ($options->domestic) {
    $controls .= Html::div(SelectInput::render(
        name: 'residence',
        label: Translate::t('Residenza'),
        value: $input->residence,
        options: ['01' => Translate::t('Residente'), '02' => Translate::t('Non residente')],
        prompt: Translate::t('Seleziona un elemento'),
        validationErrors: $errors['residence'] ?? [],
        validated: $validated && $input->residence !== '',
    ), ['class' => 'col-12 col-lg-4'])->encode(false);
    if ($options->inclusive) {
        $body .= Html::div(Translate::t('Rete e oneri sono inclusi nel prezzo. Per il canone si valorizza solo lo scostamento dai kWh inclusi.'), ['class' => 'small mb-3']);
    }
}
if ($options->needsStartMonth) {
    $controls .= Html::div(TextInput::render(
        name: 'startMonth',
        label: Translate::t('Mese di attivazione'),
        value: $input->startMonth,
        placeholder: Translate::t('AAAA-MM'),
        inputAttributes: ['type' => 'month', 'required' => true],
        validationRules: $rules['startMonth'],
        validationErrors: $errors['startMonth'] ?? [],
        validated: $validated,
    ), ['class' => 'col-12 col-lg-4'])->encode(false);
}
$labels = SimulationPresenter::decisionLabels($options, $profile, editions: $editions);
if ($labels !== []) {
    $hint = Translate::t('Controlla le condizioni del venditore. Con «Da verificare» vedrai due ipotesi se il prezzo base è disponibile.');
    if ($options->discountsToCheck !== []) {
        $hint .= ' ' . Translate::t('Verifica se lo sconto si aggiunge al prezzo o è già compreso.');
    }
    if ($options->energyChoices !== []) {
        $hint .= ' ' . Translate::t('Seleziona almeno una voce a consumo.');
    }
    if ($comparison) {
        $hint .= ' ' . Translate::t('Le scelte senza data valgono per entrambe le edizioni.');
    }
    $controls .= Html::div($hint, ['class' => 'col-12 mb-2']);
    foreach ($labels as $key => $label) {
        $controls .= Html::div(SelectInput::render(
            name: 'decisions[' . $key . ']',
            label: $label,
            value: $input->decisions[$key] ?? '',
            options: SimulationPresenter::decisionChoices(isset($options->discountsToCheck[$key])),
            prompt: Translate::t('Da verificare'),
            validated: $validated && isset($input->decisions[$key]),
        ), ['class' => 'col-12 col-lg-6 text-break'])->encode(false);
    }
}
if (isset($errors['decisions'])) {
    $body .= Html::div($errors['decisions'][0], ['class' => 'alert alert-danger']);
}
if ($options->conditions !== []) {
    $labels = SimulationPresenter::conditions($options);
    foreach ($options->confirmations as $key => $discount) {
        $controls .= Html::div(
            Html::tag('strong', $labels[$key]) . ' · ' . Html::encode($discount->conditionDescription),
            ['class' => 'col-12 text-break mb-2'],
        )->encode(false);
    }
    $controls .= Html::div(MultiSelectInput::render(
        name: 'conditions',
        label: Translate::t('Opzioni e condizioni per gli sconti'),
        values: $input->conditions,
        options: $labels,
        placeholder: Translate::t('Nessuna condizione selezionata'),
        validationErrors: $errors['conditions'] ?? [],
        validated: $validated,
    ), ['class' => 'col-12 col-lg-8'])->encode(false);
} elseif (isset($errors['conditions'])) {
    $body .= Html::div($errors['conditions'][0], ['class' => 'alert alert-danger']);
}

foreach ($options->tariffChoices as $field => $allowed) {
    $label = match ($field) {
        'custom' => Translate::t('Dispacciamento del venditore (99)'),
        'capacity' => Translate::t('Mercato della capacità'),
        'reintegration' => Translate::t('Servizio di riferimento'),
        'customer' => Translate::t('Profilo del cliente domestico'),
    };
    $controls .= Html::div(SelectInput::render(
        name: 'tariffs[' . $field . ']',
        label: $label,
        value: $input->tariffChoices[$field] ?? '',
        options: SimulationPresenter::tariffChoices($allowed),
        prompt: $field === 'custom' ? null : Translate::t('Seleziona un elemento'),
        hint: $field === 'custom' ? Translate::t('Verifica nel contratto se il codice 99 comprende già le altre voci a consumo del dispacciamento.') : null,
        inputAttributes: ['required' => true],
        validated: $validated && !isset($errors['tariffs']),
    ), ['class' => 'col-12 col-lg-6'])->encode(false);
}
if (isset($errors['tariffs'])) {
    $body .= Html::div($errors['tariffs'][0], ['class' => 'alert alert-danger']);
}

if ($punHistory !== null && $latest !== null) {
    $controls .= Html::div('', ['class' => 'w-100']);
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
        hint: $index?->allowsPunHistory() ? Translate::t('Inserisci il PUN di mercato senza perdite.') : null,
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
$powerHint = match (true) {
    $options->domestic => Translate::t('Indica residenza e potenza impegnata per includere rete, oneri di sistema e imposte.'),
    $options->powerCharge => Translate::t('Usa i kW impegnati indicati in bolletta. La quota potenza del venditore si applica anche a consumi zero.'),
    $options->powerChoices !== [] => Translate::t('Indica i kW impegnati per includere o verificare una quota potenza.'),
    $options->needsPower() => Translate::t('La potenza serve a verificare i limiti dell’offerta. Le voci incluse non prevedono costi per kW.'),
    default => Translate::t('La potenza non incide sulle voci incluse in questa stima.'),
};
$body .= Html::div($powerHint, ['class' => 'small text-muted']);
if ($options->conditions !== []) {
    $body .= Html::div(Translate::t('Seleziona le opzioni da includere e conferma solo i requisiti che soddisfi.'), ['class' => 'small text-muted']);
}
if ($latest !== null) {
    $body .= Html::div(Translate::t('Lo storico arriva a {month}. La media dà lo stesso peso a ciascun mese. I valori futuri possono cambiare.', [
        'month' => MarketPricePresenter::month($latest),
    ]), ['class' => 'small text-muted']);
} elseif ($manual) {
    if ($punHistory !== null) {
        $body .= Html::div(Translate::t('Lo storico mensile del PUN non è ancora disponibile.'), ['class' => 'small text-muted']);
    }
    $body .= Html::div($comparison
        ? Translate::t('Inserisci l’indice in €/kWh (100 €/MWh = 0,100 €/kWh) o lascia il campo vuoto per confrontare le voci del venditore a parità di indice.')
        : Translate::t('Usa un valore in €/kWh (100 €/MWh = 0,100 €/kWh).'), ['class' => 'small text-muted']);
}
