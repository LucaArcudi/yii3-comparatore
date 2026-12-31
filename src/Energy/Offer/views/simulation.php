<?php

declare(strict_types=1);

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferCostLine;
use App\Energy\Offer\OfferEstimate;
use App\Energy\Offer\OfferScenarios;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var OfferSimulation $simulation
 * @var SimulationInput $input
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var OfferEstimate|OfferScenarios|null $estimate
 */

$editions = [];
$descriptions = [$simulation->descriptions];
$comparison = false;
$differenceOnly = false;
$index = $simulation->index;
$canCalculate = $simulation->canCalculate();
$messages = SimulationPresenter::exclusions($simulation);
$anomalies = SimulationPresenter::anomalies($estimate);
$summary = match (true) {
    $estimate instanceof OfferScenarios => SimulationPresenter::scenarios($estimate),
    $estimate instanceof OfferEstimate => SimulationPresenter::summary($estimate),
    default => [],
};
$indexPrice = $estimate instanceof OfferScenarios ? $estimate->without->indexPrice : $estimate?->indexPrice;
$bill = $estimate instanceof OfferScenarios ? $estimate->without->bill : $estimate?->bill;
if ($estimate !== null && $bill === null && $profile !== null && $input->options->domestic && $messages === []) {
    $messages[] = SimulationPresenter::billWarning($input->options, $profile);
}
require __DIR__ . '/simulation-body.php';
?>
<section id="simulation">
    <?= Card::render(
        title: Translate::t('Simulazione economica'),
        body: $body,
        subtitle: $estimate === null && $errors === [] && $canCalculate ? Translate::t('Profilo di consumo annuale di esempio, modificabile.') : null,
        tools: SimulationPresenter::badge($canCalculate, $messages !== [], pending: $estimate instanceof OfferScenarios || $anomalies !== []),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: $estimate === null ? null : SimulationPresenter::scope($bill !== null),
    ) ?>
    <?php if ($estimate instanceof OfferEstimate && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($estimate->lines);
        ?>
        <?= Grid::render(
            title: $bill === null ? Translate::t('Costi annui per componente') : Translate::t('Dettaglio dei corrispettivi del venditore'),
            reader: $costs,
            queryParameters: [],
            pageSize: count($estimate->lines),
            columns: [
                new DataColumn(
                    header: Translate::t('Voce'),
                    content: static fn(OfferCostLine $line): string => SimulationPresenter::component($line->component ?? $indexLabel, $line->discount, $line->weighted, $line->tariff),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-wrap'],
                ),
                new DataColumn(
                    header: Translate::t('Fascia'),
                    content: static fn(OfferCostLine $line): string => SimulationPresenter::band($line->band),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-nowrap'],
                ),
                new DataColumn(
                    header: Translate::t('Quantità'),
                    content: static fn(OfferCostLine $line): string => $line->adjustedKwh === null
                        ? SimulationPresenter::quantity($profile, $line->band) : SimulationPresenter::consumption($line->adjustedKwh),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-nowrap'],
                ),
                new DataColumn(
                    header: Translate::t('Prezzo unitario'),
                    content: static fn(OfferCostLine $line): string => SimulationPresenter::unitPrice($line),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-nowrap'],
                ),
                new DataColumn(
                    header: Translate::t('Costo annuo'),
                    content: static fn(OfferCostLine $line): string => SimulationPresenter::money($line->amount, detail: true),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-nowrap'],
                ),
            ],
        ) ?>
    <?php endif ?>
</section>
