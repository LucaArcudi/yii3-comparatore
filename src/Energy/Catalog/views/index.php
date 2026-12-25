<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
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
 */

$this->setTitle(Translate::t('Cataloghi'));
$this->setParameter('pageIcon', 'fa-solid fa-book-open');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => Translate::t('Cataloghi')],
]);

$modalId = 'energy-catalog-filters';
$fields = [
    [
        'name' => 'edition_date',
        'label' => Translate::t('Data edizione'),
        'widget' => 'dateFilter',
        'validationRules' => $filterRules['edition_date'],
        'columnClass' => 'col-12 col-md-6',
    ],
    [
        'name' => 'file_name',
        'label' => Translate::t('Nome file'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['file_name'],
        'columnClass' => 'col-12 col-md-6',
    ],
];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri cataloghi'),
    action: '/energy/catalog',
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('Cataloghi luce'),
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    columns: [
        new DataColumn(
            property: 'edition_date',
            header: Translate::t('Edizione'),
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['edition_date']),
        ),
        new DataColumn(property: 'file_name', header: Translate::t('File'), bodyAttributes: ['class' => 'text-nowrap']),
        new DataColumn(property: 'read_count', header: Translate::t('Offerte')),
        new DataColumn(
            property: 'created_at',
            header: Translate::t('Importato il'),
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['created_at'], true),
        ),
        new DataColumn(
            header: Translate::t('Azioni'),
            withSorting: false,
            visible: $canView,
            content: static fn(array $row): string => CrudActions::viewLink(
                '/energy/catalog/view/' . (int) $row['id'] . '?_return=' . rawurlencode($currentUrl),
                label: Translate::t('Apri catalogo'),
            ),
            encodeContent: false,
        ),
    ],
);
