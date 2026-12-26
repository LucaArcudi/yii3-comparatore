<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Inspection\InspectionPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\Crud\CrudActions;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Filters\FilterField;
use App\Shared\Widgets\Filters\FilterModal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var list<string> $editions
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var array{reader: QueryDataReader, counts: array<string, int>, statuses: array<int, string>, paths: array<int, list<string>>}|null $comparison
 * @var callable $gridUrlCreator
 * @var string $currentUrl
 * @var bool $canView
 */

$this->setTitle(Translate::t('Confronto offerte'));
$this->setParameter('pageIcon', 'fa-solid fa-code-compare');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => Translate::t('Confronto offerte')],
]);

if (count($editions) < 2) {
    echo Html::div(Translate::t('Per confrontare le offerte servono almeno due edizioni importate.'), ['class' => 'alert alert-info']);
    return;
}

$dates = [];
foreach ($editions as $date) {
    $dates[$date] = CatalogPresenter::date($date);
}
$statuses = InspectionPresenter::statuses();
$formId = 'energy-inspection';
$fields = [
    ['name' => 'from', 'label' => Translate::t('Prima edizione'), 'options' => $dates, 'columnClass' => 'col-12 col-sm-6 col-lg-3'],
    ['name' => 'to', 'label' => Translate::t('Seconda edizione'), 'options' => $dates, 'columnClass' => 'col-12 col-sm-6 col-lg-3'],
    ['name' => 'status', 'label' => Translate::t('Esito'), 'options' => $statuses, 'columnClass' => 'col-12 col-sm-8 col-lg-4'],
];
$controls = '';
foreach ($fields as $field) {
    $controls .= FilterField::render($field + ['widget' => 'selectFilter', 'autoSubmit' => false], $filters, $formId);
}
foreach (['code', 'name'] as $name) {
    if (isset($filters[$name])) {
        $controls .= Html::hiddenInput($name, $filters[$name]);
    }
}
$controls .= Html::div(
    (string) Html::button(Translate::t('Confronta'), ['class' => 'btn btn-primary w-100', 'type' => 'submit']),
    ['class' => 'col-12 col-sm-4 col-lg-2'],
)->encode(false);
$form = Html::form('/energy/inspection', 'get', [
    'id' => $formId,
    'class' => 'app-admin-filter__form app-validation-form',
    'data-validated' => '0',
])->content((string) Html::div($controls, ['class' => 'row g-3 align-items-end'])->encode(false))->encode(false);

$links = [];
$summary = null;
if ($comparison !== null) {
    $summary = Translate::t('{before} offerte il {from} · {after} il {to} · {common} codici in comune', [
        'before' => $comparison['counts']['before'],
        'after' => $comparison['counts']['after'],
        'common' => $comparison['counts']['common'],
        'from' => $dates[$filters['from']],
        'to' => $dates[$filters['to']],
    ]);
    $query = $filters;
    unset($query['page'], $query['previous-page']);
    foreach (['review', 'dates', 'changed', 'new', 'returned', 'removed', 'unchanged', 'all'] as $status) {
        $active = $status === $filters['status'];
        $query['status'] = $status;
        $links[] = (string) Html::a(
            $statuses[$status] . ' · ' . $comparison['counts'][$status],
            '/energy/inspection?' . http_build_query($query),
            ['class' => 'btn btn-sm ' . ($active ? 'btn-primary' : 'btn-outline-secondary'), 'aria-current' => $active ? 'true' : null],
        );
    }
}

echo Card::render(
    title: Translate::t('Portale Offerte') . ' · ' . Translate::t('Mercato libero · Energia elettrica'),
    subtitle: $summary,
    icon: 'fa-solid fa-calendar-days',
    body: (string) $form,
    footer: $links === [] ? null : (string) Html::div(implode('', $links), ['class' => 'd-flex flex-wrap gap-2'])->encode(false),
    variant: 'info',
);
if ($comparison === null) {
    echo Html::div(Translate::t('Seleziona due edizioni importate, dalla più vecchia alla più recente.'), ['class' => 'alert alert-warning', 'role' => 'alert']);
    return;
}

$modalId = 'energy-inspection-filters';
$search = [
    [
        'name' => 'name',
        'label' => Translate::t('Nome offerta'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['name'],
        'columnClass' => 'col-12 col-md-6',
    ],
    [
        'name' => 'code',
        'label' => Translate::t('Codice offerta'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['code'],
        'columnClass' => 'col-12 col-md-6',
    ],
];
$selection = ['from' => $filters['from'], 'to' => $filters['to'], 'status' => $filters['status']];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri offerte'),
    action: '/energy/inspection?' . http_build_query($selection),
    filters: $filters,
    fields: $search,
    variant: 'info',
));

if ($filters['status'] === 'review' && $comparison['counts']['review'] === 0) {
    echo Html::div(Translate::t('Tra le offerte in comune, nessuna variazione oltre le date di validità con i filtri correnti.'), ['class' => 'alert alert-info']);
}

echo Grid::render(
    title: $statuses[$filters['status']] . ' · ' . $dates[$filters['from']] . ' → ' . $dates[$filters['to']],
    reader: $comparison['reader'],
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $search)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    columns: [
        new DataColumn(
            property: 'name',
            header: Translate::t('Offerta'),
            bodyAttributes: ['class' => 'text-wrap'],
            content: static fn(array $row): string => (string) Html::div(
                (string) Html::div((string) $row['name'], ['class' => 'app-task-cell__title text-break'])
                . (string) Html::div((string) $row['code'], ['class' => 'app-task-cell__meta small text-muted text-nowrap']),
                ['class' => 'app-task-cell'],
            )->encode(false),
            encodeContent: false,
        ),
        new DataColumn(
            header: Translate::t('Esito'),
            withSorting: false,
            content: static fn(array $row): string => InspectionPresenter::badge($comparison['statuses'][(int) $row['id']])
                . Html::div(InspectionPresenter::reason($comparison['paths'][(int) $row['id']] ?? []), ['class' => 'app-task-cell__meta text-wrap small text-muted']),
            encodeContent: false,
        ),
        new DataColumn(
            header: Translate::t('Scadenza precedente'),
            withSorting: false,
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['before_end']),
        ),
        new DataColumn(
            header: Translate::t('Nuova scadenza'),
            withSorting: false,
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['after_end']),
        ),
        new DataColumn(
            header: Translate::t('Azioni'),
            withSorting: false,
            visible: $canView,
            content: static fn(array $row): string => CrudActions::viewLink(
                '/energy/inspection/view/' . (int) $row['id'] . '?' . http_build_query([
                    'from' => $filters['from'], 'to' => $filters['to'], '_return' => $currentUrl,
                ]),
                label: Translate::t('Apri confronto'),
            ),
            encodeContent: false,
        ),
    ],
);
