<?php

declare(strict_types=1);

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
 * @var string|null $edition
 * @var int|null $logId
 */

$this->setTitle(Translate::t('Catalogo del {date}', ['date' => $data['edition_date']]));
$this->setParameter('pageIcon', 'fa-solid fa-book-open');
$this->setParameter('breadcrumbs', [
    ['label' => Translate::t('Dashboard'), 'url' => '/'],
    ['label' => Translate::t('Cataloghi'), 'url' => '/energy/catalog'],
    ['label' => $this->getTitle()],
]);

$actions = BackButton::render($backUrl);
if ($edition !== null) {
    $actions .= Html::a(Translate::t('Vedi offerte'), '/energy/offer?edition=' . rawurlencode($edition), ['class' => 'btn btn-primary']);
}
if ($logId !== null && parse_url($backUrl, PHP_URL_PATH) !== '/energy/import-log/view/' . $logId) {
    $actions .= Html::a(Translate::t('Vedi log'), '/energy/import-log/view/' . $logId . '?_return=' . rawurlencode($currentUrl), ['class' => 'btn btn-outline-primary']);
}
$this->setParameter('pageActions', (string) Html::div($actions, ['class' => 'app-page-actions'])->encode(false));

echo Detail::render(
    title: Translate::t('Mercato libero · Energia elettrica'),
    data: $data,
    variant: 'info',
    fields: [
        new DataField('edition_date', label: Translate::t('Data edizione')),
        new DataField('read_count', label: Translate::t('Offerte')),
        new DataField('created_at', label: Translate::t('Importato il')),
        new DataField('file_name', label: Translate::t('Nome file'), valueAttributes: ['class' => 'text-break']),
        new DataField('file_sha256', label: Translate::t('Impronta SHA-256'), valueAttributes: ['class' => 'text-break']),
    ],
);
