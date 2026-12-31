<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Comparator\ComparatorInput;
use App\Energy\Comparator\ComparatorPresenter;
use App\Energy\Comparator\ComparatorResult;
use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\Offer\OfferPresenter;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\Forms\FormTheme;
use App\Shared\Widgets\Inputs\MultiSelectInput;
use App\Shared\Widgets\Inputs\SelectInput;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Html\Html;
use Yiisoft\View\WebView;
use Yiisoft\Yii\View\Renderer\Csrf;

/**
 * @var WebView $this
 * @var Csrf $csrf
 * @var ComparatorInput $input
 * @var ComparatorResult|null $result
 * @var string|null $edition
 * @var string|null $checked
 * @var string $today
 * @var array<string,list<string>> $errors
 * @var array<int,array> $versions
 * @var callable $gridUrlCreator
 * @var array<string,string> $query
 */

$this->setTitle(Translate::t('Comparatore'));
$this->setParameter('pageIcon', 'fa-solid fa-ranking-star');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Analisi')],
    ['label' => $this->getTitle()],
]);

if ($edition === null || $checked === null) {
    echo Html::div(Translate::t('Per confrontare le offerte servono un catalogo e i comuni ISTAT. Esegui energy:import.'), ['class' => 'alert alert-info']);
    return;
}

FormTheme::boot();
$simulation = $input->simulation;
$history = $input->history;
$latest = $history?->latestMonth();
$rules = $simulation->getRules();
$validated = $errors !== [];
$column = static fn(string $html, string $class = 'col-12 col-md-6 col-xl-3'): string =>
    (string) Html::div($html, ['class' => $class])->encode(false);
$select = static function (string $name, string $label, string $value, array $options, array $attributes = [], ?string $prompt = null) use ($errors, $validated): string {
    /** @var array<array-key,string> $options */
    return SelectInput::render(
        name: $name,
        label: $label,
        value: $value,
        options: $options,
        prompt: $prompt,
        inputAttributes: $attributes,
        validationErrors: $errors[$name] ?? [],
        validated: $validated,
    );
};

$fields = $column($select('customer', Translate::t('Cliente'), $input->customer, OfferPresenter::customerTypes()));
$fields .= Html::tag('fieldset', $select('residence', Translate::t('Residenza'), $input->residence, [
    '01' => Translate::t('Residente'), '02' => Translate::t('Non residente'),
]), ['class' => 'col-12 col-md-6 col-xl-3', 'data-residence' => ''])->encode(false);
$fields .= $column(TextInput::render(
    name: 'municipality',
    label: Translate::t('Comune di fornitura'),
    value: $input->municipality,
    placeholder: Translate::t('Cerca per nome o codice ISTAT'),
    inputAttributes: ['list' => 'energy-towns', 'autocomplete' => 'off', 'maxlength' => 180, 'required' => true],
    validationErrors: $errors['municipality'] ?? [],
    validated: $validated,
) . Html::tag('datalist', '', ['id' => 'energy-towns']), 'col-12 col-md-6 col-xl-3 flex-grow-1');
$fields .= $column($select('operation', Translate::t('Operazione'), $input->operation, [
    '01' => Translate::t('Cambio fornitore'), '02' => Translate::t('Prima attivazione'),
    '03' => Translate::t('Riattivazione / subentro'), '04' => Translate::t('Voltura'),
]));

foreach (SimulationInput::FIELDS as $name) {
    $fields .= $column(TextInput::render(
        name: $name,
        label: strtoupper($name) . ' (kWh)',
        value: (string) $simulation->{$name},
        inputAttributes: ['inputmode' => 'decimal', 'pattern' => SimulationInput::PATTERN],
        validationRules: $rules[$name],
        validationErrors: $errors[$name] ?? [],
        validated: $validated,
    ), 'col-6 col-xl-3');
}
$fields .= $column(TextInput::render(
    name: 'power',
    label: Translate::t('Potenza impegnata (kW)'),
    value: $simulation->power,
    inputAttributes: ['inputmode' => 'decimal', 'pattern' => SimulationInput::POWER_PATTERN],
    validationRules: $rules['power'],
    validationErrors: $errors['power'] ?? [],
    validated: $validated,
), 'col-6 col-xl-3');
$fields .= $column($select('priceType', Translate::t('Tipo di prezzo'), $input->priceType, [
    '01' => Translate::t('Fisso'), '02' => Translate::t('Variabile'),
], prompt: Translate::t('Tutti i prezzi')));
$fields .= $column(TextInput::render(
    name: 'startMonth',
    label: Translate::t('Mese di attivazione'),
    value: $simulation->startMonth,
    inputAttributes: ['type' => 'month', 'required' => true],
    validationRules: $rules['startMonth'],
    validationErrors: $errors['startMonth'] ?? [],
    validated: $validated,
));
$modes = [];
if ($history !== null && $latest !== null) {
    $first = $history->lastYearStart();
    if ($first !== null) {
        $modes['year'] = Translate::t('Ultimi 12 mesi');
    }
    $modes['latest'] = Translate::t('Ultimo mese') . ' · ' . MarketPricePresenter::month($latest);
    $modes['period'] = Translate::t('Periodo personalizzato');
}
$modes['manual'] = Translate::t('Valore manuale');
$modes['difference'] = Translate::t('Senza PUN');
$fields .= $column($select(
    'indexMode',
    Translate::t('PUN per tutte le fasce'),
    $simulation->indexMode,
    $modes,
    ['data-index-mode' => 'true'],
), 'col-12 col-md-6 col-xl-3');

if ($history !== null && $latest !== null) {
    foreach (['year' => $history->lastYearStart(), 'latest' => $latest] as $mode => $firstMonth) {
        if ($firstMonth === null) {
            continue;
        }
        $average = $history->average($firstMonth, $latest);
        if ($average !== null) {
            $fields .= Html::tag(
                'fieldset',
                Html::div(Translate::t('PUN storico') . ' · ' . MarketPricePresenter::period($firstMonth, $latest), ['class' => 'app-form-field__label'])
                . Html::div(SimulationPresenter::indexPrice($average), ['class' => 'fw-semibold fs-5']),
                ['class' => 'col-12 col-md-6 col-xl-3 mb-3', 'data-index-fields' => $mode],
            )->encode(false);
        }
    }
    $months = MarketPricePresenter::options(array_reverse(array_keys($history->prices)));
    foreach (['indexFrom' => Translate::t('Dal mese'), 'indexTo' => Translate::t('Al mese')] as $name => $label) {
        $fields .= Html::tag(
            'fieldset',
            $select($name, $label, (string) $simulation->{$name}, $months),
            ['class' => 'col-6 col-xl', 'data-index-fields' => 'period'],
        )->encode(false);
    }
}
$fields .= Html::tag('fieldset', TextInput::render(
    name: 'indexPrice',
    label: Translate::t('PUN / indice (€/kWh)'),
    value: $simulation->indexPrice,
    hint: Translate::t('Inserisci il PUN di mercato senza perdite.'),
    inputAttributes: ['inputmode' => 'decimal', 'pattern' => SimulationInput::INDEX_PATTERN, 'required' => true],
    validationErrors: $errors['indexPrice'] ?? [],
    validated: $validated,
), ['class' => 'col-12 col-md-6 col-xl-3', 'data-index-fields' => 'manual'])->encode(false);

$fields .= $column($select('payment', Translate::t('Metodo di pagamento'), $input->payment, [
    '01' => Translate::t('Domiciliazione bancaria'), '02' => Translate::t('Domiciliazione postale'),
    '03' => Translate::t('Addebito su carta di credito'), '04' => Translate::t('Bollettino precompilato'),
], prompt: Translate::t('Indifferente')));
$fields .= $column($select('channel', Translate::t('Canale di attivazione'), $input->channel, [
    '01' => Translate::t('Online'), '03' => Translate::t('Punto vendita'),
    '04' => Translate::t('Teleselling'), '05' => Translate::t('Agenzia'),
], prompt: Translate::t('Indifferente')));
$fields .= $column(MultiSelectInput::render(
    name: 'conditions',
    label: Translate::t('Opzioni e condizioni per gli sconti'),
    values: $simulation->conditions,
    options: SimulationPresenter::conditions($simulation->options),
    placeholder: Translate::t('Nessuna condizione selezionata'),
    validationErrors: $errors['conditions'] ?? [],
    validated: $validated,
), 'col-12 col-xl-6');

require __DIR__ . '/contract.php';

$body = Html::div(Translate::t('Usa i consumi annui della bolletta. Per le utenze domestiche la stima include rete, oneri di sistema, accisa e IVA. Per gli altri usi confrontiamo le sole voci di vendita.'), ['class' => 'mb-3']);
$controls = $csrf->hiddenInput() . Html::hiddenInput('edition', $edition) . Html::hiddenInput('section', $input->section)
    . Html::div($fields, ['class' => 'row gx-3'])->encode(false)
    . $contractFields
    . Html::div(
        Html::a(Translate::t('Azzera'), '/energy/comparator', ['class' => 'btn btn-outline-secondary'])
        . Html::button(Translate::t('Confronta offerte'), ['class' => 'btn btn-primary', 'type' => 'submit', 'name' => 'show', 'value' => 'ranked']),
        ['class' => 'd-flex justify-content-end gap-2 mt-3'],
    )->encode(false);
echo Card::render(
    title: Translate::t('La tua fornitura'),
    subtitle: Translate::t('Catalogo del {date} · Comuni ISTAT verificati il {checked}', [
        'date' => CatalogPresenter::date($edition), 'checked' => AppTime::formatLocal($checked),
    ]),
    icon: 'fa-solid fa-bolt',
    body: $body . Html::form('/energy/comparator#results', 'post', [
        'id' => 'energy-comparator', 'class' => 'app-validation-form', 'data-validated' => $validated ? '1' : '0',
        'data-disable-submit-lock' => '1',
    ])->content($controls)->encode(false),
    variant: 'info',
);

echo Html::openTag('div', ['id' => 'results']);
if ($errors !== []) {
    foreach (array_unique(array_merge(...array_values($errors))) as $error) {
        echo Html::div($error, ['class' => 'alert alert-danger', 'role' => 'alert']);
    }
} elseif ($result !== null) {
    require __DIR__ . '/results.php';
}
if ($result === null && $input->choices !== []) {
    echo (new ComparatorPresenter($input, $edition))->hiddenChoices();
}
echo Html::closeTag('div');
