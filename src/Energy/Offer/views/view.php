<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Offer\OfferPricePresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\BackButton;
use App\Shared\Widgets\Badge;
use App\Shared\Widgets\Crud\CrudActions;
use App\Shared\Widgets\DataView\Detail;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\DetailView\DataField;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var string $title
 * @var array<string, mixed> $data
 * @var string $backUrl
 * @var string $url
 * @var int $versionId
 * @var string $edition
 * @var QueryDataReader $prices
 * @var QueryDataReader $history
 * @var array<string, string> $pages
 */

$this->setTitle($title);
$this->setParameter('pageIcon', 'fa-solid fa-bolt');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Offerte'), 'url' => '/energy/offer'],
    ['label' => $title],
]);
$actions = BackButton::render($backUrl);
$actions .= Html::a(Translate::t('Simulazione economica'), '#simulation', ['class' => 'btn btn-primary']);
$this->setParameter('pageActions', (string) Html::div($actions, ['class' => 'app-page-actions'])->encode(false));

echo Detail::render(
    title: Translate::t('Condizioni dell’offerta · Versione del {date}', ['date' => $data['observed_from']]),
    data: $data,
    variant: 'info',
    fields: [
        new DataField('code', label: Translate::t('Codice offerta'), valueAttributes: ['class' => 'text-break']),
        new DataField('seller_vat', label: Translate::t('Partita IVA venditore')),
        new DataField('customer_type', label: Translate::t('Cliente')),
        new DataField('offer_type', label: Translate::t('Tipo di prezzo')),
        new DataField('description', label: Translate::t('Descrizione'), valueAttributes: ['class' => 'text-break']),
        new DataField('activation', label: Translate::t('Canali di attivazione')),
        new DataField('payment', label: Translate::t('Metodi di pagamento')),
        new DataField('valid_from', label: Translate::t('Valida dal')),
        new DataField('valid_to', label: Translate::t('Valida fino al')),
        new DataField('observed_from', label: Translate::t('Versione osservata dal')),
        new DataField('observed_until', label: Translate::t('Fine osservazione (esclusa)')),
    ],
);

require __DIR__ . '/simulation.php';

// Ogni griglia mantiene la pagina dell'altra e la versione selezionata.
$pageUrl = static fn(string $grid): Closure => static fn(array $arguments, array $query): string =>
    $url . '&' . http_build_query([...$pages, 'edition' => $edition, 'version' => $versionId, $grid . '_page' => $query['page'] ?? null]) . '#' . $grid;
?>
<div id="prices" class="mt-3">
    <?= Grid::render(
        title: Translate::t('Componenti di prezzo e sconti'),
        reader: $prices,
        variant: 'info',
        queryParameters: ['page' => $pages['prices_page'] ?? null],
        urlCreator: $pageUrl('prices'),
        columns: [
            new DataColumn(
                header: Translate::t('Tipo'),
                withSorting: false,
                content: static fn(array $row): string => (new OfferPricePresenter($row))->kind(),
            ),
            new DataColumn(
                property: 'component',
                header: Translate::t('Voce'),
                withSorting: false,
                bodyAttributes: ['class' => 'text-wrap'],
            ),
            new DataColumn(
                header: Translate::t('Fascia'),
                withSorting: false,
                content: static fn(array $row): string => (new OfferPricePresenter($row))->band((bool) $data['single_band']),
            ),
            new DataColumn(
                header: Translate::t('Scaglione'),
                withSorting: false,
                content: static fn(array $row): string => (new OfferPricePresenter($row))->tier(),
            ),
            new DataColumn(
                header: Translate::t('Importo'),
                withSorting: false,
                content: static fn(array $row): string => (new OfferPricePresenter($row))->amount(),
                bodyAttributes: ['class' => 'text-nowrap'],
            ),
        ],
    ) ?>
</div>
<div id="history" class="mt-3">
    <?= Grid::render(
        title: Translate::t('Storico versioni'),
        reader: $history,
        variant: 'info',
        queryParameters: ['page' => $pages['history_page'] ?? null],
        urlCreator: $pageUrl('history'),
        columns: [
            new DataColumn(
                header: Translate::t('Osservata dal'),
                withSorting: false,
                content: static fn(array $row): string => CatalogPresenter::date((string) $row['observed_from']),
            ),
            new DataColumn(
                header: Translate::t('Fine osservazione (esclusa)'),
                withSorting: false,
                content: static fn(array $row): string => $row['observed_until'] === null
                    ? Translate::t('Versione attuale')
                    : CatalogPresenter::date((string) $row['observed_until']),
            ),
            new DataColumn(property: 'name', header: Translate::t('Nome offerta'), withSorting: false),
            new DataColumn(
                header: Translate::t('Valida dal'),
                withSorting: false,
                content: static fn(array $row): string => CatalogPresenter::date((string) $row['valid_from']),
            ),
            new DataColumn(
                header: Translate::t('Valida fino al'),
                withSorting: false,
                content: static fn(array $row): string => CatalogPresenter::date((string) $row['valid_to']),
            ),
            new DataColumn(
                header: Translate::t('Azioni'),
                withSorting: false,
                content: static fn(array $row): string => (int) $row['version_id'] === $versionId
                    ? Badge::render(Translate::t('Selezionata'), 'info')
                    : CrudActions::viewLink(
                        $url . '&' . http_build_query(['version' => $row['version_id'], 'history_page' => $pages['history_page'] ?? null]),
                        label: Translate::t('Apri versione'),
                    ),
                encodeContent: false,
            ),
        ],
    ) ?>
</div>
