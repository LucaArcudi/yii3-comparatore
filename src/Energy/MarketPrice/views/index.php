<?php

declare(strict_types=1);

use App\Energy\MarketPrice\MarketPricePresenter;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Crud\CrudActions;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Filters\FilterModal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var QueryDataReader $reader
 * @var list<string> $months
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var callable $gridUrlCreator
 * @var string $currentUrl
 * @var bool $canViewLog
 */

$this->setTitle(Translate::t('Storico PUN'));
$this->setParameter('pageIcon', 'fa-solid fa-chart-line');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => $this->getTitle()],
]);

if ($months === []) {
    echo Html::div(Translate::t('Lo storico mensile del PUN non è ancora disponibile.'), ['class' => 'alert alert-info']);
    return;
}

$modalId = 'energy-market-price-filters';
$fields = [];
$options = MarketPricePresenter::options($months);
foreach (['from' => Translate::t('Dal mese'), 'to' => Translate::t('Al mese')] as $name => $label) {
    $fields[] = [
        'name' => $name,
        'label' => $label,
        'widget' => 'selectFilter',
        'options' => $options,
        'prompt' => Translate::t('Tutti i mesi'),
        'validationRules' => $filterRules[$name],
    ];
}
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri storico PUN'),
    action: '/energy/market-price',
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('PUN mensile') . ' · ' . Translate::t('Portale Offerte'),
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    pageSize: 12,
    columns: [
        new DataColumn(
            property: 'month_start',
            header: Translate::t('Mese'),
            content: static fn(array $row): string => MarketPricePresenter::month((string) $row['month_start']),
        ),
        new DataColumn(
            property: 'eur_per_kwh',
            header: 'PUN (€/kWh)',
            content: static fn(array $row): string => MarketPricePresenter::price((string) $row['eur_per_kwh']),
        ),
        new DataColumn(
            property: 'updated_at',
            header: Translate::t('Ultima modifica'),
            content: static fn(array $row): string => AppTime::formatLocal((string) $row['updated_at']),
        ),
        new DataColumn(
            header: Translate::t('Azioni'),
            withSorting: false,
            visible: $canViewLog,
            content: static fn(array $row): string => CrudActions::viewLink(
                '/energy/import-log/view/' . (int) $row['import_log_id'] . '?_return=' . rawurlencode($currentUrl),
                label: Translate::t('Apri log'),
            ),
            encodeContent: false,
        ),
    ],
);
