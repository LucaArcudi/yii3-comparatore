<?php

declare(strict_types=1);

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\BackButton;
use App\Shared\Widgets\DataView\Detail;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\DetailView\DataField;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var array<string, mixed> $data
 * @var string $backUrl
 * @var string $currentUrl
 * @var int|null $catalogId
 */

$this->setTitle(Translate::t('Importazione #{id}', ['id' => $data['id']]));
$this->setParameter('pageIcon', 'fa-solid fa-clock-rotate-left');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Log importazioni'), 'url' => '/energy/import-log'],
    ['label' => $this->getTitle()],
]);

$actions = BackButton::render($backUrl);
if ($catalogId !== null && parse_url($backUrl, PHP_URL_PATH) !== '/energy/catalog/view/' . $catalogId) {
    $actions .= Html::a(Translate::t('Vedi catalogo'), '/energy/catalog/view/' . $catalogId . '?_return=' . rawurlencode($currentUrl), ['class' => 'btn btn-outline-primary']);
}
$this->setParameter('pageActions', (string) Html::div($actions, ['class' => 'app-page-actions'])->encode(false));

$tracksRemovals = in_array($data['import_type'], [ImportLogEntity::CATALOG, ImportLogEntity::ISTAT], true);
$readLabel = match ($data['import_type']) {
    ImportLogEntity::PUN => Translate::t('Mensilità lette'),
    ImportLogEntity::TARIFF => Translate::t('Tariffe lette'),
    ImportLogEntity::ISTAT => Translate::t('Comuni letti'),
    default => Translate::t('Offerte lette'),
};
$data['import_type'] = ImportLogPresenter::types()[(string) $data['import_type']];
echo Detail::render(
    title: Translate::t('Dettaglio importazione'),
    data: $data,
    variant: 'info',
    fields: [
        new DataField('import_type', label: Translate::t('Tipo importazione')),
        Detail::htmlField('status', label: Translate::t('Esito')),
        new DataField('started_at', label: Translate::t('Inizio')),
        new DataField('finished_at', label: Translate::t('Fine')),
        new DataField('message', label: Translate::t('Messaggio'), valueAttributes: ['class' => 'text-break']),
        new DataField('file_name', label: Translate::t('Nome file'), valueAttributes: ['class' => 'text-break']),
        new DataField('file_sha256', label: Translate::t('Impronta SHA-256'), valueAttributes: ['class' => 'text-break']),
        new DataField('read_count', label: $readLabel),
        new DataField('new_count', label: Translate::t('Nuove')),
        new DataField('changed_count', label: Translate::t('Modificate')),
        new DataField('unchanged_count', label: Translate::t('Invariate')),
        ...(!$tracksRemovals ? [] : [
            new DataField('removed_count', label: Translate::t('Uscite')),
            new DataField('returned_count', label: Translate::t('Rientrate')),
        ]),
    ],
);
