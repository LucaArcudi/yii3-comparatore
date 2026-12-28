<?php

declare(strict_types=1);

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\OfferCostLine;
use App\Energy\Offer\OfferEstimate;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Card;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var OfferSimulation $simulation
 * @var array<string, list<string>> $errors
 * @var ConsumptionProfile|null $profile
 * @var OfferEstimate|null $estimate
 */

$comparison = false;
$differenceOnly = false;
$index = $simulation->index;
$canCalculate = $simulation->canCalculate();
$messages = SimulationPresenter::exclusions($simulation);
$summary = $estimate === null ? [] : SimulationPresenter::summary($estimate);
$indexPrice = $estimate?->indexPrice;
require __DIR__ . '/simulation-body.php';
?>
<section id="simulation">
    <?= Card::render(
        title: Translate::t('Simulazione economica'),
        body: $body,
        subtitle: $estimate === null && $errors === [] && $canCalculate ? Translate::t('Profilo di consumo annuale di esempio, modificabile.') : null,
        tools: SimulationPresenter::badge($canCalculate, $messages !== []),
        variant: 'primary',
        icon: 'fa-solid fa-calculator',
        footer: $canCalculate
            ? Translate::t('La stima copre le sole voci incluse per dodici mesi. Esclude dispacciamento, perdite e costi di rete, imposte e altri oneri di bolletta.')
            : null,
    ) ?>
    <?php if ($estimate !== null && $profile !== null):
        /** @var IterableDataReader $costs */
        $costs = new IterableDataReader($estimate->lines);
        ?>
        <?= Grid::render(
            title: Translate::t('Costi annui per componente'),
            reader: $costs,
            queryParameters: [],
            pageSize: count($estimate->lines),
            columns: [
                new DataColumn(
                    header: Translate::t('Voce'),
                    content: static fn(OfferCostLine $line): string => $line->component ?? $indexLabel,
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
                    header: Translate::t('Consumo'),
                    content: static fn(OfferCostLine $line): string => $line->band === OfferComponent::ANNUAL
                        ? '–' : SimulationPresenter::consumption($profile->kwh($line->band)),
                    withSorting: false,
                    bodyAttributes: ['class' => 'text-nowrap'],
                ),
                new DataColumn(
                    header: Translate::t('Prezzo unitario'),
                    content: static fn(OfferCostLine $line): string => $line->band === OfferComponent::ANNUAL
                        ? SimulationPresenter::number($line->amount->strippedOfTrailingZeros(), minimum: 2) . ' ' . Translate::t('€/anno')
                        : SimulationPresenter::indexPrice($line->rate),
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
