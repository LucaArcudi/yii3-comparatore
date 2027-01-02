<?php

declare(strict_types=1);

use App\Energy\Offer\SimulationInput;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Forms\FormTheme;
use App\Shared\Widgets\Inputs\SelectInput;
use App\Shared\Widgets\Inputs\TextInput;
use Yiisoft\Yii\View\Renderer\Csrf;

/** @var Csrf $csrf */
FormTheme::boot();
$missing = Translate::t('Da completare');
?>
<section class="app-public-review" id="bill-review" aria-labelledby="bill-title" hidden>
    <div class="container">
        <form class="card main-card" method="post" action="/confronta-offerte" autocomplete="off" novalidate>
            <?= $csrf->hiddenInput() ?>
            <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <h2 id="bill-title" class="mb-0" tabindex="-1"><?= Translate::t('Verifica e completa i dati') ?></h2>
                <button type="button" class="btn btn-outline-secondary" data-remove>
                    <i class="fa-regular fa-trash-can me-1" aria-hidden="true"></i>
                    <?= Translate::t('Rimuovi PDF') ?>
                </button>
            </div>
            <p class="mt-2 mb-0" data-review-help>
                <?= Translate::t('Controlla i valori letti dalla bolletta. Puoi correggere ogni campo.') ?>
            </p>
            <p class="alert alert-warning mt-3 mb-0" data-unreadable hidden>
                <?= Translate::t('Non ho trovato dati leggibili. Se il PDF è una scansione, usa la versione digitale oppure completa i campi a mano.') ?>
            </p>

            <fieldset>
                <legend><?= Translate::t('Dati della fornitura') ?></legend>
                <div class="row g-3">
                    <div class="col-md-5">
                        <?= TextInput::render(
                            name: 'municipality',
                            label: Translate::t('Comune di fornitura'),
                            placeholder: $missing,
                            hint: Translate::t('Usa il comune, ad esempio Pisa (PI), per verificare le offerte locali.'),
                            inputAttributes: ['id' => 'bill-municipality', 'required' => true, 'maxlength' => 180, 'pattern' => '.*\p{L}.*|[0-9]{6}'],
                        ) ?>
                        <div class="mt-2 small" data-locality hidden
                             data-found="<?= Translate::t('Comune individuato dalla località {place} indicata in bolletta.') ?>"
                             data-choose="<?= Translate::t('La località {place} appartiene a più comuni. Scegli quello di fornitura.') ?>">
                            <span></span>
                            <div class="d-flex flex-wrap gap-2 mt-1"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <?= SelectInput::render(
                            name: 'residence',
                            label: Translate::t('Residenza'),
                            options: ['01' => Translate::t('Residente'), '02' => Translate::t('Non residente')],
                            prompt: $missing,
                            inputAttributes: ['required' => true],
                        ) ?>
                    </div>
                    <div class="col-md-3">
                        <?= TextInput::render(
                            name: 'power',
                            label: Translate::t('Potenza impegnata (kW)'),
                            placeholder: $missing,
                            inputAttributes: ['id' => 'bill-power', 'required' => true, 'inputmode' => 'decimal', 'pattern' => SimulationInput::POWER_PATTERN],
                        ) ?>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend><?= Translate::t('Consumi degli ultimi 12 mesi') ?></legend>
                <p class="alert alert-warning" data-partial hidden>
                    <?= Translate::t('I consumi letti dalla bolletta coprono solo una parte dell’anno.') ?>
                </p>
                <div class="row g-3">
                    <div class="col-md-3">
                        <?= TextInput::render(
                            name: 'annual',
                            label: Translate::t('Totale annuo (kWh)'),
                            placeholder: $missing,
                            inputAttributes: ['id' => 'bill-annual', 'required' => true, 'inputmode' => 'decimal', 'pattern' => SimulationInput::POWER_PATTERN],
                        ) ?>
                    </div>
                    <?php foreach (SimulationInput::FIELDS as $band): ?>
                        <div class="col-4 col-md-3">
                            <?= TextInput::render(
                                name: $band,
                                label: strtoupper($band) . ' (kWh)',
                                inputAttributes: ['id' => 'bill-' . $band, 'inputmode' => 'decimal', 'pattern' => SimulationInput::PATTERN],
                            ) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="small mt-2 mb-0"><?= Translate::t('Se conosci solo il totale annuo, lascia vuote le tre fasce. Useremo una ripartizione stimata.') ?></p>
            </fieldset>

            <fieldset>
                <legend><?= Translate::t('Offerta attuale') ?></legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= TextInput::render(
                            name: 'offerName',
                            label: Translate::t('Nome offerta'),
                            inputAttributes: ['id' => 'bill-offer', 'maxlength' => 128],
                        ) ?>
                    </div>
                    <div class="col-md-5">
                        <?= TextInput::render(
                            name: 'code',
                            label: Translate::t('Codice offerta'),
                            inputAttributes: ['id' => 'bill-code', 'maxlength' => 64, 'spellcheck' => 'false', 'autocapitalize' => 'off'],
                        ) ?>
                    </div>
                    <div class="col-md-3">
                        <?= SelectInput::render(
                            name: 'currentPriceType',
                            label: Translate::t('Tipo di prezzo'),
                            options: ['01' => Translate::t('Fisso'), '02' => Translate::t('Variabile')],
                            prompt: Translate::t('Non indicato'),
                        ) ?>
                    </div>
                </div>
                <p class="small mt-2 mb-0"><?= Translate::t('Trovi questi dati nel Box dell’offerta. Se non sono indicati, puoi lasciarli vuoti.') ?></p>
            </fieldset>

            <fieldset data-bill-prices hidden disabled>
                <legend><?= Translate::t('Prezzi della bolletta') ?></legend>
                <p class="small mb-2" data-bill-period hidden>
                    <?= Translate::t('La bolletta contiene più periodi. Verifica i prezzi dell’ultimo periodo e conferma se sono ancora validi.') ?>
                </p>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= TextInput::render(
                            name: 'billRate',
                            label: Translate::t('Prezzo energia (€/kWh)'),
                            inputAttributes: ['id' => 'bill-rate', 'inputmode' => 'decimal', 'maxlength' => 15, 'required' => true],
                        ) ?>
                    </div>
                    <div class="col-md-4">
                        <?= TextInput::render(
                            name: 'billDispatch',
                            label: Translate::t('Dispacciamento (€/kWh)'),
                            inputAttributes: ['id' => 'bill-dispatch', 'inputmode' => 'decimal', 'maxlength' => 14, 'required' => true],
                        ) ?>
                    </div>
                    <div class="col-md-4">
                        <?= TextInput::render(
                            name: 'billMonthly',
                            label: Translate::t('Quota fissa di vendita (€/mese)'),
                            inputAttributes: ['id' => 'bill-monthly', 'inputmode' => 'decimal', 'maxlength' => 16, 'required' => true],
                        ) ?>
                    </div>
                </div>
                <label class="form-check mt-3 mb-0">
                    <input type="checkbox" class="form-check-input" data-use-prices
                        data-pun="<?= Translate::t('Spread sul PUN (€/kWh)') ?>"
                        data-mono="<?= Translate::t('Prezzo energia (€/kWh)') ?>">
                    <?= Translate::t('Usa questi prezzi per stimare il risparmio. Se li deselezioni cercheremo il contratto in archivio.') ?>
                </label>
                <p class="small mb-0"><?= Translate::t('Importi senza IVA, comprensivi delle perdite applicabili. Escludi volture, canone TV e altri importi non ricorrenti.') ?></p>
            </fieldset>

            <div class="app-public-check d-flex align-items-center flex-wrap gap-3">
                <p class="small mb-0 w-100">
                    <?= Translate::t('Invii solo comune, residenza, potenza, consumi, codice offerta, tipo di prezzo ed eventuali prezzi confermati. Il PDF resta sul dispositivo.') ?>
                </p>
                <button class="btn btn-primary" type="submit"><?= Translate::t('Controlla i campi') ?></button>
                <p role="status" class="mb-0" data-check
                   data-required="<?= Translate::t('Completa i campi evidenziati e controlla i valori inseriti.') ?>"
                   data-bands="<?= Translate::t('Inserisci tutte e tre le fasce oppure lascia solo il totale annuo.') ?>"
                   data-sum="<?= Translate::t('La somma di F1, F2 e F3 non coincide con il totale annuo.') ?>"
                   data-loading="<?= Translate::t('Confronto delle offerte in corso…') ?>"
                   data-failed="<?= Translate::t('Confronto non disponibile. Riprova tra poco o ricarica la pagina.') ?>"></p>
            </div>
        </form>
        <div id="bill-results" class="mt-4" hidden></div>
    </div>
</section>
