<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\BackButton;
use App\Shared\Widgets\DataView\Detail;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\DetailView\DataField;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var array<string, mixed> $data
 * @var string $backUrl
 * @var string $currentUrl
 * @var int|null $catalogId
 * @var string|null $type
 * @var string $baseUrl
 * @var bool $hasChanges
 * @var QueryDataReader|null $changes
 */

$this->setParameter('pageIcon', 'fa-solid fa-clock-rotate-left');
$importType = (string) $data['import_type'];
$label = ImportLogPresenter::types()[$importType];
$this->setTitle(Translate::t('Importazione #{id}', ['id' => $data['id']]) . ' · ' . $label);
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => ImportLogPresenter::title($type), 'url' => $baseUrl],
    ['label' => $this->getTitle()],
]);

$actions = BackButton::render($backUrl);
if ($catalogId !== null && parse_url($backUrl, PHP_URL_PATH) !== '/energy/catalog/view/' . $catalogId) {
    $actions .= Html::a(Translate::t('Vedi catalogo'), '/energy/catalog/view/' . $catalogId . '?_return=' . rawurlencode($currentUrl), ['class' => 'btn btn-outline-primary']);
}
$this->setParameter('pageActions', (string) Html::div($actions, ['class' => 'app-page-actions'])->encode(false));

$tracksRemovals = in_array($importType, [ImportLogEntity::CATALOG, ImportLogEntity::ISTAT], true);
$labels = ImportLogPresenter::counters($importType);
$data['import_type'] = $label;
$data['edition'] = CatalogPresenter::date((string) $data['edition_date']);
echo Detail::render(
    title: Translate::t('Dettaglio importazione'),
    data: $data,
    variant: 'info',
    fields: [
        new DataField('import_type', label: Translate::t('Tipo importazione')),
        ...($catalogId === null ? [] : [new DataField('edition', label: Translate::t('Edizione'))]),
        Detail::htmlField('status', label: Translate::t('Esito')),
        new DataField('started_at', label: Translate::t('Inizio')),
        new DataField('finished_at', label: Translate::t('Fine')),
        new DataField('message', label: Translate::t('Messaggio'), valueAttributes: ['class' => 'text-break']),
        new DataField('file_name', label: Translate::t('Nome file'), valueAttributes: ['class' => 'text-break']),
        new DataField('file_sha256', label: Translate::t('Impronta SHA-256'), valueAttributes: ['class' => 'text-break']),
        new DataField('read_count', label: $labels['read']),
        new DataField('new_count', label: $labels['new']),
        new DataField('changed_count', label: $labels['changed']),
        new DataField('unchanged_count', label: $labels['unchanged']),
        ...(!$tracksRemovals ? [] : [
            new DataField('removed_count', label: $labels['removed']),
            new DataField('returned_count', label: $labels['returned']),
        ]),
    ],
);

if ($changes !== null) {
    require __DIR__ . '/changes.php';
} elseif ($hasChanges) {
    echo Html::div(Translate::t('Per consultare le singole variazioni serve l’accesso ai dati corrispondenti.'), ['class' => 'alert alert-info']);
} else {
    echo Html::div(Translate::t('Nessuna variazione registrata per questa esecuzione.'), ['class' => 'alert alert-info']);
}
