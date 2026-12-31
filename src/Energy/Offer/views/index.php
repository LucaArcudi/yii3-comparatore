<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Offer\OfferPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;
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
 * @var array<string, string> $filters
 * @var array<string, array> $filterRules
 * @var callable $gridUrlCreator
 * @var string $currentUrl
 * @var bool $canView
 * @var bool $canAccessCatalogs
 * @var list<string> $editions
 */

$this->setTitle(Translate::t('Offerte'));
$this->setParameter('pageIcon', 'fa-solid fa-bolt');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Energy')],
    ['label' => Translate::t('Offerte')],
]);

if ($canAccessCatalogs) {
    $this->setParameter('pageActions', (string) Html::a(Translate::t('Cataloghi'), '/energy/catalog', ['class' => 'btn btn-outline-primary']));
}

$editionOptions = [
    'all' => Translate::t('Tutte le offerte, incluse le uscite'),
    'removed' => Translate::t('Solo offerte uscite'),
];
foreach ($editions as $date) {
    $editionOptions[$date] = CatalogPresenter::date($date);
}
$edition = $filters['edition'] ?? '';
$subtitle = $editionOptions[$edition] ?? Translate::t('Edizione non disponibile');
if ($edition === '') {
    $subtitle = Translate::t('Ultima edizione');
    if (isset($editions[0])) {
        $subtitle .= ' · ' . CatalogPresenter::date($editions[0]);
    }
}

$modalId = 'energy-offer-filters';
$fields = [
    [
        'name' => 'edition',
        'label' => Translate::t('Catalogo'),
        'widget' => 'selectFilter',
        'validationRules' => $filterRules['edition'],
        'options' => $editionOptions,
        'prompt' => Translate::t('Ultima edizione'),
    ],
    [
        'name' => 'name',
        'label' => Translate::t('Nome offerta'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['name'],
    ],
    [
        'name' => 'code',
        'label' => Translate::t('Codice offerta'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['code'],
    ],
    [
        'name' => 'seller_vat',
        'label' => Translate::t('Partita IVA venditore'),
        'widget' => 'textFilter',
        'validationRules' => $filterRules['seller_vat'],
    ],
    [
        'name' => 'customer_type',
        'label' => Translate::t('Cliente'),
        'widget' => 'selectFilter',
        'validationRules' => $filterRules['customer_type'],
        'options' => OfferPresenter::customerTypes(),
        'prompt' => Translate::t('Tutti i clienti'),
    ],
    [
        'name' => 'offer_type',
        'label' => Translate::t('Tipo di prezzo'),
        'widget' => 'selectFilter',
        'validationRules' => $filterRules['offer_type'],
        'options' => OfferPresenter::offerTypes(),
        'prompt' => Translate::t('Tutti i prezzi'),
    ],
    [
        'name' => 'valid_on',
        'label' => Translate::t('Valida il'),
        'widget' => 'dateFilter',
        'validationRules' => $filterRules['valid_on'],
    ],
];
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri offerte'),
    action: '/energy/offer',
    filters: $filters,
    fields: $fields,
    variant: 'info',
));

echo Grid::render(
    title: Translate::t('Offerte') . ' · ' . $subtitle,
    reader: $reader,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: $gridUrlCreator,
    queryParameters: $filters,
    columns: [
        new DataColumn(
            property: 'name',
            header: Translate::t('Offerta'),
            bodyAttributes: ['class' => 'text-wrap'],
            content: static fn(array $row): string => (string) Html::div(
                (string) Html::div((string) $row['name'], ['class' => 'app-task-cell__title'])
                . (string) Html::div((string) $row['code'], ['class' => 'app-task-cell__meta text-break']),
                ['class' => 'app-task-cell'],
            )->encode(false),
            encodeContent: false,
        ),
        new DataColumn(property: 'seller_vat', header: Translate::t('P. IVA venditore')),
        new DataColumn(
            property: 'customer_type',
            header: Translate::t('Cliente'),
            content: static fn(array $row): string => (new OfferPresenter($row))->customerType(),
        ),
        new DataColumn(
            property: 'offer_type',
            header: Translate::t('Prezzo'),
            content: static fn(array $row): string => (new OfferPresenter($row))->offerType(),
        ),
        new DataColumn(
            property: 'valid_to',
            header: Translate::t('Scadenza'),
            content: static fn(array $row): string => CatalogPresenter::date((string) $row['valid_to']),
        ),
        new DataColumn(
            header: Translate::t('Stato'),
            withSorting: false,
            content: static fn(array $row): string => $row['observed_until'] === null
                ? Badge::render(Translate::t('In catalogo'), 'success')
                : Badge::render(Translate::t('Uscita'), 'secondary'),
            encodeContent: false,
            visible: $edition === 'all',
        ),
        new DataColumn(
            header: Translate::t('Azioni'),
            withSorting: false,
            visible: $canView,
            content: static fn(array $row): string => CrudActions::viewLink(
                '/energy/offer/view/' . (int) $row['id'] . '?version=' . (int) $row['version_id']
                . (in_array($edition, $editions, true) ? '&edition=' . $edition : '') . '&_return=' . rawurlencode($currentUrl),
                label: Translate::t('Apri offerta'),
            ),
            encodeContent: false,
        ),
    ],
);
