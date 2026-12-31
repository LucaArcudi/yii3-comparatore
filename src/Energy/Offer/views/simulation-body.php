<?php

declare(strict_types=1);

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferDescriptions;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Yiisoft\Html\Html;

/**
 * @var list<string> $editions
 * @var list<OfferDescriptions> $descriptions
 * @var bool $comparison
 * @var bool $canCalculate
 * @var bool $differenceOnly
 * @var OfferIndex|null $index
 * @var SimulationInput $input
 * @var ConsumptionProfile|null $profile
 * @var BigDecimal|BigRational|null $indexPrice
 * @var list<string> $messages
 * @var list<string> $anomalies
 * @var array<string, string> $summary
 */

$body = '';
foreach ($descriptions as $position => $source) {
    $prefix = isset($editions[$position]) ? $editions[$position] . ' · ' : '';
    $body .= SimulationPresenter::descriptions($source, $prefix);
}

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
    if ($anomalies !== []) {
        $items = '';
        foreach ($anomalies as $warning) {
            $items .= Html::li($warning);
        }
        $body .= Html::div(
            Html::strong(Translate::t('Importi da verificare. I calcoli mantengono i valori originali.'))
            . Html::tag('ul', $items, ['class' => 'mb-0 mt-1 text-break'])->encode(false),
            ['class' => 'alert alert-warning mt-3 mb-0'],
        )->encode(false);
    }
    foreach (SimulationPresenter::profileWarnings($input, $profile, $editions) as $warning) {
        $body .= Html::div($warning . ' ' . Translate::t('Il calcolo è indicativo. Verifica la possibilità di attivare l’offerta.'), ['class' => 'alert alert-warning mt-3 mb-0']);
    }
    $body .= Html::h4(
        SimulationPresenter::heading($input, $profile, $indexPrice, $differenceOnly),
        ['class' => 'h6 mt-3 pt-3 border-top'],
    );
    $metrics = '';
    $metricClass = count($summary) > 5 ? 'col-6 col-md-4' : 'col-6 col-md-4 col-xl';
    foreach ($summary as $label => $value) {
        $metrics .= Html::div(
            (string) Html::tag('dt', $label, ['class' => 'small text-muted fw-normal'])
            . Html::tag('dd', $value, ['class' => 'fs-5 fw-semibold text-break mb-0']),
            ['class' => $metricClass],
        )->encode(false);
    }
    $body .= Html::tag('dl', $metrics, ['class' => 'row g-2 mb-0', 'aria-live' => 'polite'])->encode(false);
    $notes = [Translate::t('La stima riguarda i primi 12 mesi. Eventuali sconti e costi una tantum possono cambiare al rinnovo.')];
    if ($input->options->tiers) {
        $notes[] = Translate::t('Gli scaglioni si applicano ai kWh annui complessivi, ripartiti in proporzione ai consumi per fascia.');
    }
    if ($input->options->periods) {
        $notes[] = Translate::t('Per i prezzi a durata limitata si assume lo stesso consumo ogni mese.');
    }
    $body .= Html::div(implode(' ', $notes), ['class' => 'small text-muted mt-2']);
}
