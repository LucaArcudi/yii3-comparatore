<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\Tariff\TariffPresenter;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Filters\FilterModal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var QueryDataReader $reader
 * @var array<string,string> $parameters
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var callable $gridUrlCreator
 */

$this->setTitle(Translate::t('Tariffe elettriche'));
$this->setParameter('pageIcon', 'fa-solid fa-file-invoice-dollar');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => $this->getTitle()],
]);

$modalId = 'energy-tariff-filters';
$fields = [
    [
        'name' => 'edition_date',
        'label' => Translate::t('Data edizione'),
        'widget' => 'dateFilter',
        'validationRules' => $filterRules['edition_date'],
    ],
    [
        'name' => 'parameter_code',
        'label' => Translate::t('Parametro'),
        'widget' => 'selectFilter',
        'options' => $parameters,
        'prompt' => Translate::t('Tutti i parametri'),
        'validationRules' => $filterRules['parameter_code'],
    ],
    [
        'name' => 'source',
        'label' => Translate::t('Fonte'),
        'widget' => 'selectFilter',
        'options' => TariffPresenter::sources(),
        'prompt' => Translate::t('Tutte le fonti'),
        'validationRules' => $filterRules['source'],
    ],
];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri tariffe elettriche'),
    action: '/energy/tariff',
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('Parametri per edizione'),
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    pageSize: 20,
    columns: [
        new DataColumn(
            property: 'edition_date',
            header: Translate::t('Edizione'),
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['edition_date']),
        ),
        new DataColumn(
            property: 'parameter_code',
            header: Translate::t('Parametro'),
            content: static fn(array $row): string => strtoupper((string) $row['parameter_code']),
        ),
        new DataColumn(
            property: 'amount',
            header: Translate::t('Valore'),
            content: static fn(array $row): string => MarketPricePresenter::price((string) $row['amount']),
        ),
        new DataColumn(
            header: Translate::t('Unità'),
            withSorting: false,
            content: static fn(array $row): string => TariffPresenter::unit((string) $row['parameter_code']),
        ),
        new DataColumn(
            property: 'source',
            header: Translate::t('Fonte'),
            content: static fn(array $row): string => TariffPresenter::source((string) $row['source']),
        ),
        new DataColumn(
            property: 'updated_at',
            header: Translate::t('Ultima modifica'),
            content: static fn(array $row): string => AppTime::formatLocal((string) $row['updated_at']),
        ),
    ],
);
