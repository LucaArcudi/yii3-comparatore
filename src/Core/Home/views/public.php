<?php

declare(strict_types=1);

use App\Shared\Helpers\Translate;
use Yiisoft\View\WebView;

/** @var WebView $this */

$this->setTitle(Translate::t('Confronta le offerte luce per la tua casa') . ' | ComparatoreLuce');
?>
<section class="app-public-hero">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <p class="app-public-eyebrow"><?= Translate::t('Offerte luce per la casa') ?></p>
                <h1>
                    <?= Translate::t('Quanto puoi risparmiare') ?>
                    <span class="d-block text-primary"><?= Translate::t('sulla tua bolletta?') ?></span>
                </h1>
                <p class="app-public-intro">
                    <?= Translate::t('Confronta la tua offerta luce con quelle disponibili nel tuo comune, in base ai tuoi consumi.') ?>
                </p>
                <label class="app-public-upload card" for="bill-pdf">
                    <i class="fa-solid fa-cloud-arrow-up text-primary" aria-hidden="true"></i>
                    <span class="flex-grow-1">
                        <strong class="d-block"><?= Translate::t('Carica la tua bolletta') ?></strong>
                        <small><?= Translate::t('Un PDF fino a 10 MB') ?></small>
                    </span>
                    <span class="btn btn-primary">
                        <span data-choose><?= Translate::t('Scegli PDF') ?></span>
                        <span data-replace hidden><?= Translate::t('Cambia PDF') ?></span>
                    </span>
                    <input type="file" id="bill-pdf" class="visually-hidden" accept=".pdf,application/pdf"
                           aria-describedby="bill-status bill-privacy" disabled>
                </label>
                <p class="app-public-privacy" id="bill-privacy">
                    <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>
                    <?= Translate::t('Il PDF viene letto solo su questo dispositivo.') ?>
                </p>
                <p id="bill-status" role="status" class="mb-0"
                   data-loading="<?= Translate::t('Lettura della bolletta in corso…') ?>"
                   data-invalid="<?= Translate::t('Scegli un solo file PDF valido fino a 10 MB.') ?>"
                   data-locked="<?= Translate::t('Il PDF è protetto. Scegli una copia senza password.') ?>"
                   data-limit="<?= Translate::t('Il PDF è troppo lungo o complesso. Scegli una bolletta fino a 30 pagine.') ?>"
                   data-unknown="<?= Translate::t('Non riconosco una bolletta della luce. Controlla il documento e riprova.') ?>"
                   data-multiple="<?= Translate::t('Il documento contiene più forniture. Scegli una bolletta con un solo POD.') ?>"
                   data-failed="<?= Translate::t('Non è stato possibile leggere il PDF. Prova con il documento originale del fornitore.') ?>"></p>
                <noscript><?= Translate::t('Attiva JavaScript per leggere la bolletta nel browser.') ?></noscript>
            </div>
            <div class="col-lg-5">
                <?php require __DIR__ . '/bill-illustration.php'; ?>
            </div>
        </div>
    </div>
</section>

<section class="container app-public-steps">
    <h2 class="text-center"><?= Translate::t('Come funziona') ?></h2>
    <ol class="row list-unstyled mb-0">
        <li class="col-md-4">
            <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>
            <h3><?= Translate::t('Carica la bolletta') ?></h3>
            <p><?= Translate::t('Scegli una bolletta recente del tuo fornitore di energia elettrica.') ?></p>
        </li>
        <li class="col-md-4">
            <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
            <h3><?= Translate::t('Verifica i dati') ?></h3>
            <p><?= Translate::t('Controlla i consumi, la potenza e le condizioni della tua offerta.') ?></p>
        </li>
        <li class="col-md-4">
            <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
            <h3><?= Translate::t('Confronta le offerte') ?></h3>
            <p><?= Translate::t('Scopri la spesa annua stimata per ogni offerta e il possibile risparmio.') ?></p>
        </li>
    </ol>
</section>

<?php require __DIR__ . '/bill-review.php'; ?>
