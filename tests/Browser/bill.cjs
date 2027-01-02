const assert = require('node:assert/strict');
const { chromium } = require('playwright-core');

// Una pagina PDF testuale con colonne e righe posizionate come in bolletta.
// I dati di prova sono inventati. Non serve conservare fatture nel repository.
function pdf(rows) {
    const text = rows.map(([x, y, value]) => {
        const escaped = value.replace(/[()\\]/g, '\\$&');
        return 'BT /F1 9 Tf ' + x + ' ' + y + ' Td (' + escaped + ') Tj ET';
    }).join('\n');
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length ' + text.length + ' >>\nstream\n' + text + '\nendstream',
    ];
    let content = '%PDF-1.4\n';
    const offsets = ['0000000000 65535 f '];
    objects.forEach((object, index) => {
        offsets.push(String(content.length).padStart(10, '0') + ' 00000 n ');
        content += (index + 1) + ' 0 obj\n' + object + '\nendobj\n';
    });
    const tail = 'xref\n0 6\n' + offsets.join('\n') + '\ntrailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n';
    return Buffer.from(content + tail + content.length + '\n%%EOF\n', 'ascii');
}

async function test(page) {
    const requests = [];
    const errors = [];
    page.on('request', request => requests.push(request));
    page.on('pageerror', error => errors.push(error.message));
    // La griglia con dati reali è verificata dai test MySQL. Qui controlliamo il confine del browser.
    const sent = [];
    await page.route('**/localita-fornitura', route => route.fulfill({ json: {
        'SAN PANTALEONE (RC)': ['San Lorenzo (RC)'],
        'SAN PANTALEONE (BG)': ['Grumello del Monte (BG)'],
        'ACONE (RC)': ['Mammola (RC)', 'Montebello Jonico (RC)'],
    } }));
    let finishComparison;
    const pending = new Promise(resolve => { finishComparison = resolve; });
    await page.route('**/confronta-offerte*', async route => {
        const request = route.request();
        const data = Object.fromEntries(new URLSearchParams(request.postData()));
        sent.push(data);
        if (data.municipality === 'Comune di prova') {
            return route.fulfill({ status: 422, json: { errors: { municipality: ['Comune non riconosciuto'] } } });
        }
        if (data.annual === '1500') {
            await pending;
        }
        if (data.annual === '1600') {
            return route.fulfill({ status: 503, json: { warning: 'Tariffe mancanti' } });
        }
        if (new URL(request.url()).searchParams.get('page') === '2') {
            return route.fulfill({ json: { html: '<h2 tabindex="-1">Seconda pagina</h2>' } });
        }
        return route.fulfill({ json: {
            html: '<h2 tabindex="-1">Offerte</h2><nav class="app-admin-grid__pager"><a href="/confronta-offerte?page=2">2</a></nav>',
        } });
    });
    await page.goto(process.env.APP_URL || 'http://127.0.0.1:8081/');
    const picker = page.locator('#bill-pdf');
    const review = page.locator('#bill-review');
    const field = name => review.locator('[name="' + name + '"]');
    const partial = review.locator('[data-partial]');
    const checkUsage = async (annual, f1, f2, f3) => {
        for (const [name, value] of Object.entries({ annual, f1, f2, f3 })) {
            assert.equal(await field(name).inputValue(), value, name);
        }
    };
    const submit = review.locator('button[type=submit]');
    const status = page.locator('#bill-status');
    const check = review.locator('[data-check]');
    const results = page.locator('#bill-results');
    const load = async buffer => {
        await picker.setInputFiles({ name: 'prova.pdf', mimeType: 'application/pdf', buffer });
        await page.waitForFunction(() => !document.getElementById('bill-pdf').disabled);
    };

    assert.equal(await review.isVisible(), false);
    assert.ok(!requests.some(request => request.url().includes('pdfjs')));
    await load(pdf([
        [30, 800, '20100 MILANO MI'],
        [30, 760, 'POTENZA IMPEGNATA:'], [260, 760, 'INDIRIZZO DI FORNITURA:'],
        [30, 749, '4,5 kW'], [260, 749, 'Via Esempio 1 - 00100 ROMA RM'],
        [30, 720, 'Tipologia cliente: Domestico non residente'],
        [30, 690, 'Potenza disponibile 4,95 kW'],
        [30, 650, 'Nome offerta'], [30, 638, 'Luce Test'],
        [30, 620, 'Codice offerta'], [145, 624, '000001ESFML01XXABCDEF'], [145, 615, 'ab000000001'],
        [30, 590, 'Tipologia di offerta'], [30, 580, 'Prezzo fisso'],
        [30, 520, 'Consumo fatturato 45 kWh'],
        [30, 450, 'Consumo annuo (dal 01.01.2026 al 31.12.2026)'],
        [75, 440, 'F1'], [150, 440, 'F2'], [225, 440, 'F3'], [300, 440, 'Tot. consumo'],
        [55, 430, '500 kWh'], [130, 430, '300 kWh'], [205, 430, '400 kWh'], [280, 430, '1.200 kWh'],
    ]));
    assert.equal(await status.textContent(), '');
    assert.equal(await review.isVisible(), true);
    const profile = {
        municipality: 'ROMA (RM)', residence: '02', power: '4,5',
        annual: '1200', f1: '500', f2: '300', f3: '400',
        code: '000001ESFML01XXABCDEFab000000001', currentPriceType: '01',
    };
    const token = await field('_csrf').inputValue();
    assert.ok(token);
    assert.equal(await field('code').evaluate(input => input.type), 'text');
    assert.deepEqual(await review.locator('form').evaluate(form => Object.fromEntries(new FormData(form))), {
        ...profile, _csrf: token, offerName: 'Luce Test',
    });
    assert.equal(await review.locator('[data-bill-prices]').isVisible(), false);
    await field('annual').fill('1199');
    await submit.click();
    assert.match(await check.textContent(), /somma/);
    assert.equal(sent.length, 0);
    await field('annual').fill('1200');
    await submit.click();
    await results.waitFor({ state: 'visible' });
    assert.deepEqual(sent, [{ ...profile, _csrf: token }]);
    await results.getByText('2', { exact: true }).click();
    await results.getByText('Seconda pagina').waitFor();
    assert.deepEqual(sent[1], sent[0]);
    assert.equal(new URL(page.url()).search, '');
    await field('annual').fill('1500');
    assert.equal(await results.isVisible(), false);

    await page.setViewportSize({ width: 360, height: 800 });
    const locality = review.locator('[data-locality]');
    const address = value => pdf([
        [30, 760, 'INDIRIZZO DI FORNITURA:'], [30, 749, 'Via Esempio 1 - ' + value],
        [30, 730, 'Consumo annuo 1.200 kWh'],
    ]);
    await load(address('89069 SAN PANTALEONE RC'));
    assert.equal(await field('municipality').inputValue(), 'San Lorenzo (RC)');
    assert.match(await locality.textContent(), /SAN PANTALEONE/);
    await field('municipality').fill('Pisa (PI)');
    assert.equal(await locality.isVisible(), false);
    await load(address('89000 ACONE RC'));
    assert.equal(await field('municipality').inputValue(), '');
    assert.equal(await locality.locator('button').count(), 2);
    await locality.getByRole('button', { name: 'Mammola (RC)' }).click();
    assert.equal(await field('municipality').inputValue(), 'Mammola (RC)');
    assert.equal(await locality.isVisible(), false);
    assert.equal(sent.length, 2);

    // Testo su più righe e colonne affiancate, compreso il totale separato dall'unità.
    await load(pdf([
        [32, 758, 'Indirizzo di fornitura'], [204, 758, 'POD'],
        [300, 758, 'Potenza impegnata'], [448, 758, 'Potenza disponibile'],
        [32, 730, 'Via Esempio 5, 40121'], [204, 730, 'IT001E00000001'],
        [300, 730, '6 kW'], [448, 730, '6,6 kW'],
        [32, 719, 'Bologna BO'],
        [300, 681, 'Nome offerta: Luce Test'], [300, 665, 'Tipologia offerta: a prezzo variabile'],
        [300, 652, 'Tipologia prezzo: offerta monoraria'],
        [30, 600, 'Consumo del periodo'], [310, 600, 'Consumo da inizio fornitura'],
        [30, 585, '94 kWh'], [432, 585, 'Fascia F1: 310 kWh'],
        [432, 573, 'lun-ven 08-19'], [432, 558, 'Fascia F2: 415 kWh'],
        [334, 550, '1.250'], [432, 543, 'lun-ven 07-08'],
        [338, 537, 'kWh'], [432, 534, 'sab 07-23'],
        [432, 524, 'Fascia F3: 525 kWh'],
        [310, 488, 'Letture e consumi'], [310, 478, '999 kWh'],
    ]));
    assert.equal(await field('municipality').inputValue(), 'Bologna (BO)');
    assert.equal(await field('power').inputValue(), '6');
    assert.equal(await field('currentPriceType').inputValue(), '02');
    assert.equal(await field('offerName').inputValue(), 'Luce Test');
    await checkUsage('1250', '310', '415', '525');
    assert.equal(await partial.isVisible(), true);
    assert.equal((await partial.textContent()).trim(), 'I consumi letti dalla bolletta coprono solo una parte dell’anno.');

    // Il dato mancante non deve essere preso dalla colonna o dalla sezione successiva.
    await load(pdf([
        [35, 751, 'Indirizzo di fornitura'], [270, 751, 'Indirizzo di fatturazione'],
        [35, 728, 'Via Esempio 8, 20121'], [270, 728, 'Via Altrove 2, 00100 ROMA RM'],
        [35, 684, 'Potenza impegnata'], [145, 684, 'Potenza disponibile'],
        [145, 673, '4,95 kW'], [35, 650, 'Potenza massima prelevata 3 kW'],
        [35, 613, 'Tipologia offerta: mista'], [245, 613, 'Prezzo fisso'],
        [35, 550, 'Consumo annuo'], [35, 533, 'Consumo fatturato 280 kWh'],
    ]));
    for (const key of ['municipality', 'power', 'currentPriceType', 'annual']) {
        assert.equal(await field(key).inputValue(), '', key);
    }
    assert.equal(await partial.isVisible(), false);

    await load(pdf([
        [40, 750, 'Potenza contrattualmente impegnata'], [245, 750, '4,5'], [245, 735, 'kW'],
        [40, 700, 'Tipologia di offerta'], [40, 677, 'A prezzo fisso'],
        [40, 630, 'Consumi degli ultimi 12 mesi'], [40, 613, '2.345,5'], [40, 601, 'kWh'],
        [40, 585, 'Consumo del periodo 290 kWh'],
    ]));
    assert.equal(await field('power').inputValue(), '4,5');
    assert.equal(await field('currentPriceType').inputValue(), '01');
    assert.equal(await field('annual').inputValue(), '2345,5');

    await load(pdf([
        [45, 751, 'Potenza impegnata (kW)'], [45, 735, '3,5'],
        [45, 710, 'Tipo di offerta: a prezzo fisso e variabile'],
        [45, 685, 'Consumo annuo'], [45, 672, '2026'], [250, 660, 'kWh'],
        [45, 647, 'Da inizio fornitura hai consumato 335 kWh'],
    ]));
    assert.equal(await field('power').inputValue(), '3,5');
    assert.equal(await field('currentPriceType').inputValue(), '');
    await checkUsage('335', '', '', '');
    assert.equal(await partial.isVisible(), true);

    // Nella colonna accanto il testo descrittivo prosegue fra titolo e valore.
    await load(pdf([
        [32, 741, 'Nome offerta'], [222, 741, "Caratteristiche dell'offerta"],
        [32, 728, 'Piano Test'], [222, 728, 'La componente energia ha un'],
        [32, 704, 'Tipologia di offerta'], [407, 704, 'Data di scadenza'],
        [222, 700, 'prezzo variabile in alcuni casi.'],
        [32, 692, 'Prezzo fisso'], [407, 692, '28/02/2027'],
        [32, 670, 'Consumo annuo'],
        [65, 652, 'Totale'], [153, 652, 'F3'], [235, 652, 'F1'], [314, 652, 'F2'],
        [43, 638, '650 kWh'], [140, 638, '300 kWh'], [219, 638, '250 kWh'], [300, 638, '100 kWh'],
    ]));
    assert.equal(await field('offerName').inputValue(), 'Piano Test');
    assert.equal(await field('currentPriceType').inputValue(), '01');
    assert.equal(await field('annual').inputValue(), '650');
    assert.equal(await field('f1').inputValue(), '250');
    assert.equal(await field('f2').inputValue(), '100');
    assert.equal(await field('f3').inputValue(), '300');

    await load(pdf([
        [40, 710, 'Consumo da inizio fornitura'],
        [40, 690, '60,00 kWh'], [40, 678, 'F1: 10,000 kWh - F2: 20,000 kWh - F3: 30,000 kWh'],
        [40, 630, 'Quota una tantum per voltura 25,00'],
    ]));
    await checkUsage('60', '10', '20', '30');
    assert.equal(await field('municipality').inputValue(), '');
    assert.equal(await field('residence').inputValue(), '');
    assert.equal(await partial.isVisible(), true);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await submit.click();
    assert.match(await check.textContent(), /evidenziati/);
    assert.equal(sent.length, 2);
    await field('municipality').fill('Comune di prova');
    await field('power').fill('3');
    await review.locator('[data-single-select-surface]').first().click();
    await review.getByText('Residente', { exact: true }).filter({ visible: true }).first().click();
    await submit.click();
    await check.getByText('Comune non riconosciuto').waitFor();
    assert.equal(await results.isVisible(), false);
    assert.equal(await field('municipality').getAttribute('aria-invalid'), 'true');
    await field('municipality').fill('Pisa (PI)');
    await submit.click();
    await results.waitFor({ state: 'visible' });
    assert.deepEqual([sent[3].annual, sent[3].f1, sent[3].f2, sent[3].f3], ['60', '10', '20', '30']);
    for (const key of ['f1', 'f2', 'f3']) {
        await field(key).fill('');
    }
    await field('annual').fill('1500');
    const sentRequest = page.waitForRequest('**/confronta-offerte');
    await submit.click();
    await sentRequest;
    assert.equal(await submit.isDisabled(), true);
    await field('annual').fill('1600');
    finishComparison();
    assert.equal(await submit.isDisabled(), false);
    await submit.click();
    await check.getByText('Tariffe mancanti').waitFor();
    assert.equal(await results.isVisible(), false);

    await load(pdf([[30, 700, 'Consumo annuo (dal 01/08/2026 al 30/09/2026) 126 kWh']]));
    assert.equal(await results.isVisible(), false);
    await checkUsage('126', '', '', '');
    assert.equal(await partial.isVisible(), true);
    await load(pdf([
        [30, 700, 'Consumo annuo'], [30, 688, 'dal 01/06/2026 al 30/09/2026'],
        [30, 672, 'F1: 40 kWh'], [30, 640, 'F2: 100 kWh'], [30, 614, 'F3: 50 kWh'],
    ]));
    await checkUsage('190', '40', '100', '50');
    assert.equal(await partial.isVisible(), true);
    await load(pdf([
        [30, 690, "Consumi dall'inizio della fornitura"],
        [30, 673, 'F1:45 kWh'], [30, 653, 'F3:90 kWh'],
    ]));
    await checkUsage('', '45', '', '90');
    assert.equal(await partial.isVisible(), true);
    assert.equal(await review.locator('[data-unreadable]').isVisible(), false);

    // Mai abbinare fasce parziali al totale annuo, neanche se il PDF le riporta prima.
    await load(pdf([
        [30, 740, 'Consumo da inizio fornitura 60 kWh'],
        [30, 728, 'F1: 10 kWh - F2: 20 kWh - F3: 30 kWh'],
        [30, 690, 'Consumo annuo 1.400 kWh'],
    ]));
    await checkUsage('1400', '', '', '');
    assert.equal(await partial.isVisible(), false);
    await load(pdf([
        [30, 750, 'Potenza impegnata 4 kW'], [30, 700, 'Potenza impegnata 3 kW'],
        [30, 660, 'Consumo annuo 880 kWh'], [30, 620, 'Consumi annui 905 kWh'],
        [30, 580, 'Consumo da inizio fornitura 500 kWh'],
    ]));
    assert.equal(await field('power').inputValue(), '');
    assert.equal(await field('annual').inputValue(), '');
    assert.equal(await partial.isVisible(), false);
    const prices = review.locator('[data-bill-prices]');
    const usePrices = review.locator('[data-use-prices]');
    const basic = [
        [30, 800, 'Potenza impegnata 3 kW'], [30, 782, 'Indirizzo di fornitura: Via Esempio 1 - 00100 ROMA RM'],
        [30, 760, 'Tipologia cliente: Domestico residente'], [30, 744, 'Consumo annuo 1200 kWh'],
        [30, 710, "Box dell'offerta"], [30, 694, 'Tipologia prezzo: Offerta monoraria'],
        [30, 300, 'Commercializzazione e vendita - parte fissa'],
        [30, 286, 'Dal 01/11/2026 al 30/11/2026'], [250, 286, 'euro/pdp/mese'], [390, 286, '12,000000'],
        [30, 270, 'Componente di dispacciamento (parte fissa)'],
        [30, 256, 'Dal 01/11/2026 al 30/11/2026'], [250, 256, 'euro/pdp/mese'], [390, 256, '0,092250'],
        [30, 238, 'Voltura'], [250, 238, 'euro'], [390, 238, '25,0000'],
    ];
    const fixed = [
        ...basic, [30, 672, 'Tipologia offerta: a prezzo fisso'],
        [30, 636, 'Corrispettivo consumo energia + Corrispettivo Cdispd'],
        [30, 620, 'Corrispettivo consumo energia (novembre)'], [250, 620, '0,152000 euro/kWh'],
        [30, 604, 'Corrispettivo Cdispd (novembre)'], [250, 604, '0,015200 euro/kWh'],
        [30, 588, 'comprensivi delle perdite di rete previste dal TIS.'],
    ];
    await load(pdf(fixed));
    assert.equal(await prices.isVisible(), true);
    assert.equal(await usePrices.isChecked(), true);
    assert.equal(await field('billRate').inputValue(), '0,152000');
    assert.equal(await field('billMonthly').inputValue(), '12,09225');
    assert.equal(await field('billDispatch').inputValue(), '0,015200');
    await field('billRate').fill('0,16');
    await submit.click();
    await results.waitFor({ state: 'visible', timeout: 5000 });
    assert.equal(sent.at(-1).billMode, 'mono');
    assert.equal(sent.at(-1).billRate, '0,16');
    await usePrices.uncheck();
    await submit.click();
    await results.waitFor({ state: 'visible', timeout: 5000 });
    assert.ok(!Object.keys(sent.at(-1)).some(k => k.startsWith('bill')));
    await load(pdf([...fixed, [30, 562, 'Corrispettivo Cdispd (ottobre)'], [250, 562, '0,012500 euro/kWh']]));
    assert.equal(await prices.isVisible(), false);
    const indexed = [
        ...basic, [30, 672, 'Tipologia offerta: a prezzo variabile'],
        [30, 640, 'Mese di riferimento'], [160, 640, 'Indice'], [265, 640, 'Spread'], [385, 640, 'Dispacciamento'],
        [160, 628, '* 1,1 (perdite)'], [265, 628, '* 1,1 (perdite)'],
        [30, 610, 'Novembre 2026'], [160, 610, '0,185 euro/kWh'], [265, 610, '0,022 euro/kWh'], [385, 610, '0,0170 euro/kWh'],
    ];
    await load(pdf([...indexed, [30, 550, 'Indice di riferimento: PUN Index GME']]));
    assert.equal(await prices.isVisible(), true);
    assert.equal(await field('billRate').inputValue(), '0,022');
    assert.equal(await field('billDispatch').inputValue(), '0,0170');
    await load(pdf([...indexed, [30, 550, 'Nome offerta: PUN Index GME']]));
    assert.equal(await prices.isVisible(), false);
    const dated = [
        ...basic, [30, 672, 'Tipologia offerta: a prezzo fisso'],
        [30, 650, 'Valori applicati nel periodo 01/10/2026 - 31/10/2026'],
        [30, 632, 'MONO'], [120, 632, 'Prezzo = 0,13'], [280, 632, 'Dispacciamento = 0,023'],
        [30, 610, 'Formula prezzo per la quota consumi: Prezzo comprensivo di perdite (euro/kWh) = Dispacciamento + Prezzo'],
        [30, 588, 'Valori applicati nel periodo 01/11/2026 - 30/11/2026'],
        [30, 562, 'MONO'], [120, 562, 'Prezzo = 0,17'], [280, 562, 'Dispacciamento = 0,014'],
    ];
    await load(pdf(dated));
    assert.equal(await usePrices.isChecked(), false);
    assert.equal(await review.locator('[data-bill-period]').isVisible(), true);
    assert.equal(await field('billRate').isDisabled(), true);
    await usePrices.check();
    assert.equal(await field('billRate').inputValue(), '0,17');
    assert.equal(await field('billDispatch').inputValue(), '0,014');
    await load(pdf([[30, 700, 'Consumo annuo 2.350,5 kWh']]));
    assert.equal(await field('annual').inputValue(), '2350,5');
    assert.equal(await field('f1').inputValue(), '');
    await load(pdf([
        [30, 690, 'Consumo annuo'], [30, 680, 'F1: 120,125 kWh'],
        [30, 670, 'F2: 100,200 kWh'], [30, 660, 'F3: 0 kWh'],
    ]));
    assert.equal(await field('annual').inputValue(), '220,325');
    await review.locator('[data-remove]').click();
    assert.equal(await review.isVisible(), false);
    assert.equal(await field('annual').inputValue(), '');

    await load(pdf([]));
    assert.equal(await review.locator('[data-unreadable]').isVisible(), true);
    await load(pdf([[30, 700, 'Documento diverso da una bolletta']]));
    assert.match(await status.textContent(), /Controlla il documento/);
    await load(pdf([[30, 700, 'POD IT001E00000001'], [30, 680, 'POD IT001E00000002']]));
    assert.equal(await review.isVisible(), false);
    assert.match(await status.textContent(), /solo POD/);
    await load(Buffer.from('not a PDF'));
    assert.match(await status.textContent(), /PDF valido/);
    await load(Buffer.alloc(10 * 1024 * 1024 + 1));
    assert.match(await status.textContent(), /PDF valido/);
    assert.deepEqual(errors, []);
    assert.equal(sent.length, 8);
    assert.ok(requests.every(request => {
        const url = new URL(request.url());
        if (url.origin !== new URL(page.url()).origin) return false;
        if (request.method() === 'GET') return !request.postData() && !url.search;
        return request.method() === 'POST' && url.pathname === '/confronta-offerte'
            && ['', '?page=2'].includes(url.search) && request.headers()['content-type'].startsWith('application/x-www-form-urlencoded');
    }));
}

(async () => {
    const browser = await chromium.launch();
    try {
        await test(await browser.newPage({ locale: 'it-IT' }));
        console.log('Verifiche della bolletta superate.');
    } finally {
        await browser.close();
    }
})();
