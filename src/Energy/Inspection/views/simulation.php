<?php

declare(strict_types=1);

use App\Energy\Inspection\ImpactLine;
use App\Energy\Inspection\ImpactPresenter;
use App\Energy\Inspection\ImpactResult;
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
 * @var ImpactResult|null $impact
 * @var string $from
 * @var string $to
 */

$editions = [$from, $to];
$descriptions = $simulation->descriptions;
$comparison = true;
$index = $simulation->index;
$canCalculate = $simulation->canCalculate();
$differenceOnly = $index !== null && !$input->usesHistory() && $impact?->indexPrice === null;
$messages = [];
foreach ($simulation->exclusions as [$reason, $component]) {
    $messages[] = ImpactPresenter::exclusion($reason, $component);
}
$summary = $impact === null ? [] : ImpactPresenter::summary($impact, $from, $to, $differenceOnly);
$indexPrice = $impact?->indexPrice;
require dirname(__DIR__, 2) . '/Offer/views/simulation-body.php';

if (!$differenceOnly && $impact !== null && ($impact->discounts !== null || $impact->oneOffCharges !== null)) {
    $base = $impact->beforeDiscountsAndOneOffs();
    $body .= Html::div(
        Translate::t('Prima di sconti e costi una tantum') . ' · '
        . SimulationPresenter::money($base->before) . ' → ' . SimulationPresenter::money($base->after),
        ['class' => 'mt-3'],
    );
} elseif (!$differenceOnly && $impact !== null && $impact->energy !== null && $impact->annualCharges !== null) {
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
        tools: SimulationPresenter::badge($canCalculate, $messages !== [], $differenceOnly),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: match (true) {
            !$canCalculate => null,
            $differenceOnly => Translate::t('Il confronto isola le variazioni delle voci del venditore. La spesa effettiva dipende anche dalle oscillazioni dell’indice.'),
            $simulation->index !== null => Translate::t('La stima riguarda le sole voci in tabella. Esclude oscillazioni di mercato, perdite e costi di rete, imposte e altri oneri di bolletta.'),
            default => Translate::t('La stima copre le sole voci incluse per dodici mesi. Esclude perdite aggiuntive, rete, imposte e oneri generali di sistema.'),
        },
    ) ?>
    <?php if ($impact !== null && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($impact->lines);
        ?>
        <?= Grid::render(
            title: $differenceOnly ? Translate::t('Voci del venditore · Importi annui') : Translate::t('Costi annui per componente'),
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
                    content: static fn(ImpactLine $line): string => SimulationPresenter::quantity($profile, $line->band),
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
