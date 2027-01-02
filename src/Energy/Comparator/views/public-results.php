<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Comparator\ComparatorPresenter;
use App\Energy\Comparator\ComparatorResult;
use App\Energy\Comparator\ComparedOffer;
use App\Energy\Comparator\PublicComparisonInput;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\DataView\Grid;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;

/**
 * @var PublicComparisonInput $input
 * @var ComparatorResult $result
 * @var string $edition
 * @var string $place
 * @var bool $found
 * @var bool $matched
 * @var array $query
 * @var callable $gridUrlCreator
 */

$outsideRanking = count($result->review) + count($result->unavailable);
$presenter = new ComparatorPresenter($input->comparison, $edition);
$simulation = $input->comparison->simulation;
/** @var IterableDataReader $reader */
$reader = new IterableDataReader($result->ranked);
$consumption = SimulationPresenter::consumption($input->comparison->profile()->kwh());
?>
<h2 tabindex="-1"><?= Translate::t('Offerte per la tua casa') ?></h2>
<p class="mb-2">
    <?= Html::encode($place) ?> · <?= Html::encode($consumption) ?> ·
    <?= Translate::t('Catalogo del {date}', ['date' => CatalogPresenter::date($edition)]) ?>
</p>
<?php if ($input->estimatedBands): ?>
    <p class="mb-2"><?= Translate::t('Fasce stimate dal totale annuo secondo il profilo domestico del Portale Offerte (F1 33%, F2 31%, F3 36%).') ?></p>
<?php endif; ?>
<?php if ($result->ranked === []): ?>
    <p class="alert alert-warning"><?= Translate::t('Nessuna offerta con una spesa stimabile per questi dati. Controlla la fornitura e i consumi inseriti.') ?></p>
<?php else: ?>
    <?php if ($result->reference !== null): ?>
        <div class="alert alert-info">
            <strong><?= Translate::t('Spesa attuale stimata in un anno · {price}', ['price' => SimulationPresenter::money($result->reference)]) ?></strong>
            <?= $result->cheaper > 0
                ? Translate::t('Offerte con un costo inferiore al tuo · {count}', ['count' => $result->cheaper])
                : Translate::t('Tra le offerte confrontabili nessuna costa meno della tua.') ?>
            <?php if ($input->usesBillPrices()): ?>
                <div class="small"><?= Translate::t('Stima basata sui prezzi verificati in bolletta. Manteniamo costanti le quote di vendita e il dispacciamento indicati, senza spese una tantum.') ?></div>
            <?php else: ?>
                <div class="small"><?= Translate::t('Verifica che i prezzi del contratto siano ancora quelli originali. Eventuali rinnovi possono cambiare il risparmio.') ?></div>
            <?php endif; ?>
            <?php if ($result->catalogReference !== null && SimulationPresenter::money($result->catalogReference) !== SimulationPresenter::money($result->reference)): ?>
                <div class="small"><?= Translate::t('Con le condizioni in archivio la stima sarebbe {price}. Per il risparmio usiamo i prezzi della bolletta.', ['price' => SimulationPresenter::money($result->catalogReference)]) ?></div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <p class="alert alert-warning">
            <strong><?= Translate::t('Risparmio non stimabile') ?></strong>
            <?php if ($result->checkManualPrices): ?>
                <?= Translate::t('I prezzi della bolletta risultano anomali. Verifica gli importi e le unità di misura.') ?>
            <?php elseif ($input->usesBillPrices()): ?>
                <?= Translate::t('Mancano i dati di mercato per applicare le condizioni della bolletta.') ?>
            <?php elseif ($input->code === ''): ?>
                <?= Translate::t('Per confrontare la spesa con quella attuale, inserisci il codice offerta della bolletta.') ?>
            <?php elseif (!$found): ?>
                <?= Translate::t('Il codice della tua offerta non è in archivio. Puoi comunque confrontare i costi delle alternative.') ?>
            <?php elseif (!$matched): ?>
                <?= Translate::t('Il codice e il tipo di prezzo non identificano un solo contratto domestico in archivio. Verifica il Box dell’offerta.') ?>
            <?php else: ?>
                <?= Translate::t('Le condizioni della tua offerta richiedono altre informazioni per calcolare la spesa attuale.') ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>
    <p class="small">
        <?= Translate::t('Stime per un cambio fornitore, incluse rete, oneri e imposte. Verifica disponibilità e requisiti con il venditore.') ?>
        <?php if ($simulation->indexMode === 'year'): ?>
            <?= Translate::t('Per le offerte indicizzate usiamo la media degli ultimi 12 mesi di PUN disponibili.') ?>
        <?php elseif ($simulation->indexMode === 'latest'): ?>
            <?= Translate::t('Per le offerte indicizzate usiamo l’ultimo PUN mensile disponibile.') ?>
        <?php else: ?>
            <?= Translate::t('Le offerte che richiedono il PUN sono escluse perché manca lo storico.') ?>
        <?php endif; ?>
    </p>
    <?= Grid::render(
        title: Translate::t('Offerte in ordine di spesa annua'),
        reader: $reader,
        urlCreator: $gridUrlCreator,
        queryParameters: $query,
        pageSize: 10,
        columns: [
            new DataColumn(
                header: Translate::t('Offerta'),
                bodyAttributes: ['class' => 'text-wrap text-break'],
                content: static fn(ComparedOffer $offer): string => $presenter->offer($offer) . $presenter->warnings($offer),
                encodeContent: false,
                withSorting: false,
            ),
            new DataColumn(
                header: Translate::t('Spesa annua stimata'),
                bodyAttributes: ['data-label' => Translate::t('Spesa annua stimata')],
                content: $presenter->price(...),
                encodeContent: false,
                withSorting: false,
            ),
            new DataColumn(
                header: Translate::t('Risparmio annuo'),
                bodyAttributes: ['data-label' => Translate::t('Risparmio annuo')],
                content: $presenter->savings(...),
                visible: $result->reference !== null,
                encodeContent: false,
                withSorting: false,
            ),
        ],
    ) ?>
<?php endif; ?>
<?php if ($outsideRanking > 0): ?>
    <p class="small mb-0"><?= Translate::t('Offerte fuori classifica per dati insufficienti o condizioni da verificare · {count}', ['count' => $outsideRanking]) ?></p>
<?php endif; ?>
