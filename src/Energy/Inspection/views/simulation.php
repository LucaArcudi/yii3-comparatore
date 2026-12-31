<?php

declare(strict_types=1);

use App\Energy\Inspection\ImpactLine;
use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactResult;
use App\Energy\Inspection\ImpactScenarios;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var ImpactSimulation $simulation
 * @var SimulationInput $input
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var ImpactResult|ImpactScenarios|null $impact
 * @var string $from
 * @var string $to
 */

$editions = [$from, $to];
$descriptions = $simulation->descriptions;
$comparison = true;
$index = $simulation->index;
$canCalculate = $simulation->canCalculate();
$indexPrice = $impact instanceof ImpactScenarios ? $impact->without->indexPrice : $impact?->indexPrice;
$differenceOnly = $index !== null && !$input->usesHistory() && $indexPrice === null;
$messages = [];
$anomalies = ImpactPresenter::anomalies($impact, $from, $to);
foreach ($simulation->exclusions as [$reason, $component]) {
    $messages[] = ImpactPresenter::exclusion($reason, $component);
}
$bill = $impact instanceof ImpactScenarios ? $impact->without->currentBill : $impact?->currentBill;
if ($impact !== null && !$differenceOnly && $bill === null && $profile !== null && $input->options->domestic && $messages === []) {
    $messages[] = SimulationPresenter::billWarning($input->options, $profile);
}
$summary = match (true) {
    $impact instanceof ImpactScenarios => ImpactPresenter::scenarios($impact, $differenceOnly),
    $impact instanceof ImpactResult => ImpactPresenter::summary($impact, $from, $to, $differenceOnly),
    default => [],
};
require dirname(__DIR__, 2) . '/Offer/views/simulation-body.php';

if (!$differenceOnly && $impact instanceof ImpactResult && ($impact->discounts !== null || $impact->oneOffCharges !== null
    || $impact->previousBill?->afterVat !== null || $impact->currentBill?->afterVat !== null)) {
    $base = $impact->beforeDiscountsAndOneOffs();
    $body .= Html::div(
        Translate::t('Prima di sconti e costi una tantum') . ' · '
        . SimulationPresenter::money($base->before) . ' → ' . SimulationPresenter::money($base->after),
        ['class' => 'mt-3'],
    );
} elseif (!$differenceOnly && $impact instanceof ImpactResult && $impact->energy !== null && $impact->annualCharges !== null) {
    $body .= Html::div(
        Translate::t('Sole voci a consumo') . ' · '
        . SimulationPresenter::money($impact->energy->before) . ' → ' . SimulationPresenter::money($impact->energy->after)
        . ' (' . ImpactPresenter::percent($impact->energy) . ')',
        ['class' => 'mt-3'],
    );
}

?>
<section id="simulation">
    <?= Card::render(
        title: Translate::t('Simulazione economica'),
        body: $body,
        subtitle: $impact === null && $errors === [] && $canCalculate ? Translate::t('Profilo di consumo annuale di esempio, modificabile.') : null,
        tools: SimulationPresenter::badge($canCalculate, $messages !== [], $differenceOnly, $impact instanceof ImpactScenarios || $anomalies !== []),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: match (true) {
            !$canCalculate => null,
            $differenceOnly => Translate::t('Il confronto isola le variazioni delle voci del venditore. La spesa effettiva dipende anche dalle oscillazioni dell’indice.'),
            default => $impact === null ? null : SimulationPresenter::scope($bill !== null),
        },
    ) ?>
    <?php if ($impact instanceof ImpactResult && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($impact->lines);
        ?>
        <?= Grid::render(
            title: $differenceOnly || $bill !== null ? Translate::t('Voci del venditore · Importi annui') : Translate::t('Costi annui per componente'),
            reader: $costs,
            queryParameters: [],
            pageSize: max(1, count($impact->lines)),
            columns: [
                new DataColumn(
                    header: Translate::t('Voce'),
                    content: static fn(ImpactLine $line): string => SimulationPresenter::component($line->component ?? $indexLabel, $line->discount, $line->weighted, $line->tariff),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-wrap'],
                ),
                new DataColumn(
                    header: Translate::t('Fascia'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => SimulationPresenter::band($line->band),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Quantità'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => $line->adjustedKwh === null
                        ? SimulationPresenter::quantity($profile, $line->band) : ImpactPresenter::quantity($line->adjustedKwh),
                    withSorting: false,
                ),
                new DataColumn(
                    header: $from,
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => SimulationPresenter::money($line->amount->before, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: $to,
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => SimulationPresenter::money($line->amount->after, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Differenza'),
                    bodyAttributes: ['class' => 'text-nowrap'],
                    content: static fn(ImpactLine $line): string => SimulationPresenter::money($line->amount->difference(), signed: true, detail: true),
                    withSorting: false,
                ),
                new DataColumn(
                    header: Translate::t('Variazione'),
                    visible: !$differenceOnly,
                    content: static fn(ImpactLine $line): string => ImpactPresenter::percent($line->amount),
                    withSorting: false,
                ),
            ],
        ) ?>
    <?php endif ?>
</section>
