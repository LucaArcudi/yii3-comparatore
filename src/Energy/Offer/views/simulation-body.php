<?php

declare(strict_types=1);

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Yiisoft\Html\Html;

/**
 * @var bool $comparison
 * @var bool $canCalculate
 * @var bool $differenceOnly
 * @var OfferIndex|null $index
 * @var SimulationInput $input
 * @var ConsumptionProfile|null $profile
 * @var BigDecimal|BigRational|null $indexPrice
 * @var list<string> $messages
 * @var array<string, string> $summary
 */

$body = '';
if ($canCalculate) {
    require __DIR__ . '/simulation-form.php';
}

if ($messages !== []) {
    $items = '';
    foreach ($messages as $message) {
        $items .= Html::li($message);
    }
    $body .= Html::div(
        (string) Html::strong($canCalculate
            ? Translate::t('Stima parziale. Le voci seguenti restano escluse e possono cambiare il risultato.')
            : Translate::t('Voci escluse dal calcolo'))
        . Html::tag('ul', $items, ['class' => 'mb-0 mt-1 text-break'])->encode(false),
        ['class' => 'alert alert-warning mb-0' . ($canCalculate ? ' mt-3' : '')],
    )->encode(false);
}

$indexLabel = $input->usesHistory() ? Translate::t('PUN storico') : Translate::t('Indice ipotizzato');
if ($summary !== [] && $profile !== null) {
    $body .= Html::h4(
        SimulationPresenter::heading($input, $profile, $indexPrice, $differenceOnly),
        ['class' => 'h6 mt-3 pt-3 border-top'],
    );
    $metrics = '';
    $metricClass = $comparison ? 'col-6 col-md-4 col-xl' : 'col-6 col-lg';
    foreach ($summary as $label => $value) {
        $metrics .= Html::div(
            (string) Html::tag('dt', $label, ['class' => 'small text-muted fw-normal'])
            . Html::tag('dd', $value, ['class' => 'fs-5 fw-semibold text-break mb-0']),
            ['class' => $metricClass],
        )->encode(false);
    }
    $body .= Html::tag('dl', $metrics, ['class' => 'row g-2 mb-0', 'aria-live' => 'polite'])->encode(false);
}
