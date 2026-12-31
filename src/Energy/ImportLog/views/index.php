<?php

declare(strict_types=1);

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Crud\CrudActions;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Filters\FilterModal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var QueryDataReader $reader
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var callable $gridUrlCreator
 * @var string $currentUrl
 * @var bool $canView
 * @var string|null $type
 */

$this->setTitle(ImportLogPresenter::title($type));
$this->setParameter('pageIcon', 'fa-solid fa-clock-rotate-left');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Importazioni Energy')],
    ['label' => $type === null ? Translate::t('Log importazioni') : ImportLogPresenter::types()[$type]],
]);

$baseUrl = '/energy/import-log' . ($type === null ? '' : '/' . $type);
$labels = ImportLogPresenter::counters($type);
$tracksRemovals = !in_array($type, [ImportLogEntity::PUN, ImportLogEntity::TARIFF], true);

$modalId = 'energy-import-log-filters';
$fields = [];
if ($type === null) {
    $fields[] = [
        'name' => 'import_type',
        'label' => Translate::t('Tipo importazione'),
        'widget' => 'selectFilter',
        'validationRules' => $filterRules['import_type'],
        'options' => ImportLogPresenter::types(),
        'prompt' => Translate::t('Tutti i tipi'),
    ];
}
$fields = [
    ...$fields,
    [
        'name' => 'started_at',
        'label' => Translate::t('Data esecuzione'),
        'widget' => 'dateFilter',
        'validationRules' => $filterRules['started_at'],
    ],
    [
        'name' => 'file_name',
        'label' => Translate::t('Nome file'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['file_name'],
    ],
    [
        'name' => 'status',
        'label' => Translate::t('Esito'),
        'widget' => 'selectFilter',
        'validationRules' => $filterRules['status'],
        'options' => ImportLogPresenter::statuses(),
        'prompt' => Translate::t('Tutti gli esiti'),
    ],
];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri log importazioni'),
    action: $baseUrl,
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('Esecuzioni importazione'),
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: static fn(array $arguments, array $query): string => (string) $gridUrlCreator($type === null ? [] : ['type' => $type], $query),
    queryParameters: $filters,
    columns: [
        new DataColumn(
            property: 'started_at',
            header: Translate::t('Inizio'),
            content: static fn(array $row): string => (new ImportLogPresenter($row))->startedAt(),
        ),
        new DataColumn(
            property: 'import_type',
            header: Translate::t('Tipo importazione'),
            visible: $type === null,
            content: static fn(array $row): string => ImportLogPresenter::types()[(string) $row['import_type']],
        ),
        new DataColumn(
            property: 'file_name',
            header: Translate::t('File'),
            bodyAttributes: ['class' => 'small text-nowrap'],
            content: static fn(array $row): string => (string) ($row['file_name'] ?? '–'),
        ),
        new DataColumn(
            property: 'status',
            header: Translate::t('Esito'),
            content: static fn(array $row): string => (new ImportLogPresenter($row))->statusBadge(),
            encodeContent: false,
        ),
        new DataColumn(property: 'read_count', header: $labels['read']),
        new DataColumn(property: 'new_count', header: $labels['new'], withSorting: false),
        new DataColumn(property: 'changed_count', header: $labels['changed'], withSorting: false),
        new DataColumn(property: 'unchanged_count', header: $labels['unchanged'], withSorting: false),
        new DataColumn(
            header: $labels['removed'],
            visible: $tracksRemovals,
            withSorting: false,
            content: static fn(array $row): string => in_array($row['import_type'], [ImportLogEntity::CATALOG, ImportLogEntity::ISTAT], true) ? (string) $row['removed_count'] : '–',
        ),
        new DataColumn(
            header: $labels['returned'],
            visible: $tracksRemovals,
            withSorting: false,
            content: static fn(array $row): string => in_array($row['import_type'], [ImportLogEntity::CATALOG, ImportLogEntity::ISTAT], true) ? (string) $row['returned_count'] : '–',
        ),
        new DataColumn(
            header: Translate::t('Azioni'),
            withSorting: false,
            visible: $canView,
            content: static fn(array $row): string => CrudActions::viewLink(
                $baseUrl . '/view/' . (int) $row['id'] . '?_return=' . rawurlencode($currentUrl),
                label: Translate::t('Apri log'),
            ),
            encodeContent: false,
        ),
    ],
);
