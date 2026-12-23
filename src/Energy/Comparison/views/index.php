<?php

declare(strict_types=1);

use Yiisoft\Html\Html;

/**
 * @var array $model
 * @var string $apiUrl
 * @var string $reportUrl
 */
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dopo il bonus — Confronto luce</title>
<style><?php readfile(__DIR__ . '/report.css'); ?></style>
</head>
<body>
<main>
<header>
  <div class="brand"><svg width="32" height="32" viewBox="0 0 36 36" aria-hidden="true"><rect width="36" height="36" rx="10" fill="#132e32"/><path d="M22 4 8 20h9l-3 12 14-17h-9z" fill="#d8f6a1"/></svg>Dopo il bonus</div>
  <span>Energia elettrica · Dati simulati</span>
</header>
<h1>Quanto vale un bonus <wbr>da&nbsp;<em id="bonus"></em>?</h1>
<p class="intro">Confronta due offerte luce a prezzo fisso. Cambia il consumo e verifica cosa succede dopo il primo anno.</p>
<noscript>Per consultare il report interattivo, attiva JavaScript.</noscript>
<section class="box" aria-label="Confronto">
  <div class="controls">
    <div>
      <div class="split"><label for="use">Consumo annuo</label><output id="consumption" for="use"></output></div>
      <input id="use" type="range" min="0" max="6000" value="2700" step="100">
      <div class="split ends"><span>0 kWh</span><span>6.000 kWh</span></div>
    </div>
    <fieldset>
      <legend>Periodo di confronto</legend>
      <div class="switch">
        <label><input type="radio" name="months" value="12" checked>12 mesi</label>
        <label><input type="radio" name="months" value="24">24 mesi</label>
      </div>
    </fieldset>
  </div>
  <div class="result" aria-live="polite" aria-atomic="true">
    <div><p class="small" id="period"></p><h2><span id="winner"></span> <span id="gap"></span></h2></div>
    <p class="note" id="contrast"></p>
  </div>
  <div class="contents">
    <table aria-label="Dettaglio delle componenti di costo in euro">
      <thead><tr><th scope="col">Voci di costo</th>
        <th scope="col"><span class="a"><span class="dot"></span><span id="name-a"></span></span><small id="tariff-a"></small></th>
        <th scope="col"><span class="b"><span class="dot"></span><span id="name-b"></span></span><small id="tariff-b"></small></th></tr></thead>
      <tbody>
        <tr><th scope="row">Energia</th><td id="ea"></td><td id="eb"></td></tr>
        <tr><th scope="row">Quota fissa</th><td id="fa"></td><td id="fb"></td></tr>
        <tr><th scope="row">Bonus iniziale</th><td id="da"></td><td id="db"></td></tr>
      </tbody>
      <tfoot><tr><th scope="row" id="total"></th><td id="ta" class="a"></td><td id="tb" class="b"></td></tr></tfoot>
    </table>
  </div>
</section>
<section class="box zone" id="threshold" aria-label="Soglia di convenienza">
  <div class="split"><strong id="tie"></strong><button id="sample" type="button">Prova il pareggio</button></div>
  <div class="track" aria-hidden="true"><div id="under"></div><div></div><span id="marker"></span></div>
  <div class="split legend"><span class="a" id="below"></span><span class="b" id="above"></span></div>
</section>
<details><summary>Come sono calcolati i costi?</summary>
  <p>Il totale comprende energia e quota fissa, meno il bonus del primo anno. Il prezzo e il consumo annuo restano costanti. Il costo dell’energia viene arrotondato al centesimo alla fine di ogni anno. Il risultato a 24 mesi somma entrambi gli anni, con un solo bonus.</p>
  <p>Ogni spostamento del cursore corrisponde a 100 kWh annui. Il tratto verticale scuro indica il consumo scelto. Il report usa risultati calcolati in PHP e funziona anche offline.</p>
</details>
<footer><span>Offerte di fantasia. Rete, oneri e imposte sono esclusi.</span>
  <nav class="tools" id="tools" aria-label="Esporta" hidden>
    <a id="api" data-path="<?= Html::encode($apiUrl) ?>" target="_blank" rel="noopener">Vedi JSON</a>
    <a href="<?= Html::encode($reportUrl) ?>" download="dopo-il-bonus.html">Scarica report HTML</a>
  </nav>
</footer>
</main>
<script id="model" type="application/json"><?= json_encode($model, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script><?php readfile(__DIR__ . '/report.js'); ?></script>
</body>
</html>
