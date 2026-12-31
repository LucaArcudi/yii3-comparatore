<?php

declare(strict_types=1);

use App\Energy\Municipality\MunicipalityPresenter;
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
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var callable $gridUrlCreator
 */

$this->setTitle(Translate::t('Comuni ISTAT'));
$this->setParameter('pageIcon', 'fa-solid fa-map-location-dot');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => $this->getTitle()],
]);

$modalId = 'energy-municipality-filters';
$fields = [];
foreach ([
    'municipality' => Translate::t('Comune o codice ISTAT'),
    'province' => Translate::t('Provincia o sigla'),
    'region' => Translate::t('Regione'),
] as $name => $label) {
    $fields[] = [
        'name' => $name,
        'label' => $label,
        'widget' => 'textFilter',
        'validationRules' => $filterRules[$name],
    ];
}
$fields[] = [
    'name' => 'active',
    'label' => Translate::t('Stato'),
    'widget' => 'selectFilter',
    'options' => MunicipalityPresenter::statuses(),
    'prompt' => Translate::t('Tutti gli stati'),
    'validationRules' => $filterRules['active'],
];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri comuni ISTAT'),
    action: '/energy/municipality',
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('Anagrafica dei comuni'),
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    pageSize: 20,
    columns: [
        new DataColumn(property: 'code', header: Translate::t('Codice ISTAT')),
        new DataColumn(property: 'name', header: Translate::t('Comune')),
        new DataColumn(property: 'province_name', header: Translate::t('Provincia')),
        new DataColumn(property: 'province_abbr', header: Translate::t('Sigla')),
        new DataColumn(property: 'region_name', header: Translate::t('Regione')),
        new DataColumn(
            property: 'active',
            header: Translate::t('Stato'),
            content: static fn(array $row): string => MunicipalityPresenter::statuses()[(int) $row['active']],
        ),
        new DataColumn(
            property: 'updated_at',
            header: Translate::t('Ultima modifica'),
            content: static fn(array $row): string => AppTime::formatLocal((string) $row['updated_at']),
        ),
    ],
);
