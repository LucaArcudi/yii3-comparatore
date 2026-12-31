<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\InspectionChange;
use App\Energy\Inspection\InspectionPresenter;
use App\Energy\Inspection\InspectionResult;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\BackButton;
use App\Shared\Widgets\DataView\Detail;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\DetailView\DataField;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var array<string, mixed> $row
 * @var InspectionResult $result
 * @var ImpactSimulation|null $simulation
 * @var array<string, string> $filters
 * @var callable $gridUrlCreator
 * @var string $currentUrl
 * @var string $backUrl
 * @var bool $canViewOffer
 */

$this->setTitle((string) ($row['after_name'] ?? $row['before_name']));
$this->setParameter('pageIcon', 'fa-solid fa-code-compare');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Variazioni offerte'), 'url' => $backUrl],
    ['label' => $this->getTitle()],
]);
$this->setParameter('pageActions', BackButton::render($backUrl));

$from = CatalogPresenter::date($filters['from']);
$to = CatalogPresenter::date($filters['to']);
$data = ['code' => $row['code'], 'status' => InspectionPresenter::badge($result->status)];
foreach (['before', 'after'] as $side) {
    $label = InspectionPresenter::version($row, $side);
    $versionId = $row[$side . '_id'];
    $data[$side] = $canViewOffer && $versionId !== null
        ? (string) Html::a($label, '/energy/offer/view/' . (int) $row['id'] . '?' . http_build_query([
            'version' => $versionId, 'edition' => $filters[$side === 'before' ? 'from' : 'to'], '_return' => $currentUrl,
        ]))
        : Html::encode($label);
}

echo Detail::render(
    title: Translate::t('Variazioni offerte') . ' · ' . $from . ' → ' . $to,
    data: $data,
    variant: 'info',
    fields: [
        new DataField('code', label: Translate::t('Codice offerta'), valueAttributes: ['class' => 'text-break']),
        Detail::htmlField('status', label: Translate::t('Esito')),
        Detail::htmlField('before', label: Translate::t('Catalogo del {date}', ['date' => $from]), valueAttributes: ['class' => 'text-break']),
        Detail::htmlField('after', label: Translate::t('Catalogo del {date}', ['date' => $to]), valueAttributes: ['class' => 'text-break']),
    ],
);

if ($simulation !== null) {
    require __DIR__ . '/simulation.php';
}

if ($result->changes === []) {
    $message = match ($result->status) {
        'new' => Translate::t('Lo storico registra questo codice per la prima volta dopo il {date}.', ['date' => $from]),
        'returned' => Translate::t('Il codice era assente il {date}, ma compare in edizioni precedenti.', ['date' => $from]),
        'removed' => Translate::t('Il codice è assente nella seconda edizione.'),
        default => Translate::t('Le due edizioni riportano le stesse condizioni per questo codice.'),
    };
    echo Html::div($message, ['class' => 'alert alert-info']);
    return;
}

$valueClass = static fn(InspectionChange $change): string => $change->price !== [] ? 'text-nowrap' : 'text-wrap text-break';
/** @var IterableDataReader $changes */
$changes = new IterableDataReader($result->changes);
echo Grid::render(
    title: Translate::t('Variazioni rilevate'),
    reader: $changes,
    variant: 'info',
    queryParameters: $filters,
    urlCreator: static fn(array $arguments, array $query): string => (string) $gridUrlCreator(['id' => (int) $row['id']], $query),
    columns: [
        new DataColumn(
            header: Translate::t('Voce'),
            withSorting: false,
            content: static fn(InspectionChange $change): string => InspectionPresenter::field($change),
            bodyAttributes: ['class' => 'text-wrap'],
        ),
        new DataColumn(
            header: $from,
            withSorting: false,
            content: static fn(InspectionChange $change): string => InspectionPresenter::value($change, $change->before),
            bodyClass: $valueClass,
        ),
        new DataColumn(
            header: $to,
            withSorting: false,
            content: static fn(InspectionChange $change): string => InspectionPresenter::value($change, $change->after),
            bodyClass: $valueClass,
        ),
        new DataColumn(
            header: Translate::t('Differenza'),
            withSorting: false,
            content: static fn(InspectionChange $change): string => InspectionPresenter::difference($change),
            bodyClass: $valueClass,
        ),
        new DataColumn(
            header: Translate::t('Percorso XML'),
            withSorting: false,
            content: static fn(InspectionChange $change): string => str_replace('/', '/<wbr>', Html::encode('offerta/' . $change->path)),
            encodeContent: false,
            bodyAttributes: ['class' => 'small text-muted text-wrap'],
        ),
    ],
);
