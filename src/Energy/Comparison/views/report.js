'use strict';
const byId = (id) => document.getElementById(id);
const { offers, series } = JSON.parse(byId('model').textContent);
const euro = (cents) => (cents / 100).toLocaleString('it-IT', { style: 'currency', currency: 'EUR' });
const kwh = (value) => new Intl.NumberFormat('it-IT', { useGrouping: 'always' }).format(value) + ' kWh';
const use = byId('use');
const term = () => Number(document.querySelector('[name=months]:checked').value);
const findTie = (months) => Object.values(series[months]).find((item) => item.cheaper === null);
offers.forEach((offer, i) => {
    const suffix = i === 0 ? 'a' : 'b';
    byId('name-' + suffix).textContent = offer.name;
    const price = (offer.milliEuroPerKwh / 1000).toFixed(3).replace('.', ',');
    byId('tariff-' + suffix).textContent = price + ' €/kWh + ' + euro(offer.monthlyFeeCents) + '/mese';
});
byId('bonus').textContent = euro(offers[0].firstYearCreditCents).replace(',00', '');

function displayQuote(quote, id) {
    byId('e' + id).textContent = euro(quote.energyCents);
    byId('f' + id).textContent = euro(quote.fixedCents);
    byId('d' + id).textContent = quote.discountCents ? '−' + euro(quote.discountCents) : euro(0);
    byId('t' + id).textContent = euro(quote.totalCents);
}
const online = ['http:', 'https:'].includes(location.protocol);
byId('tools').hidden = !online;

function refresh() {
    const months = term();
    const current = series[months][use.value];
    if (online) {
        const link = byId('api');
        const url = new URL(link.dataset.path, location.href);
        url.searchParams.set('kwh', use.value);
        url.searchParams.set('months', months);
        link.href = url.href;
    }
    const other = series[months === 12 ? 24 : 12][use.value];
    byId('consumption').textContent = kwh(use.value);
    use.setAttribute('aria-valuetext', kwh(use.value) + ' annui');
    byId('period').textContent = 'Confronto su ' + months + ' mesi';
    byId('winner').textContent = current.cheaper
        ? current.cheaper + ' costa'
        : 'Le due offerte costano uguale';
    byId('gap').textContent = current.cheaper ? euro(current.differenceCents) + ' in meno' : '';
    const intro = other.months === 24 ? 'Sui due anni' : 'Nel primo anno';
    const difference = other.cheaper
        ? other.cheaper + ' costa ' + euro(other.differenceCents) + ' in meno.'
        : 'i costi coincidono.';
    byId('contrast').textContent = intro + ' ' + difference + ' Il bonus si applica una sola volta.';
    byId('total').textContent = 'Totale ' + months + ' mesi';
    displayQuote(current.left, 'a');
    displayQuote(current.right, 'b');

    const tie = findTie(months);
    const rows = series[months];
    byId('threshold').hidden =
        !tie || rows[0].cheaper !== offers[0].name || rows[use.max].cheaper !== offers[1].name;
    if (byId('threshold').hidden) return;
    byId('tie').textContent = 'Pareggio a ' + kwh(tie.annualKwh) + ' annui';
    byId('under').style.width = 'calc(' + (100 * tie.annualKwh) / use.max + '% - 1.5px)';
    byId('marker').style.left = (100 * use.value) / use.max + '%';
    byId('below').textContent = 'Sotto conviene ' + rows[0].cheaper;
    byId('above').textContent = 'Sopra conviene ' + rows[use.max].cheaper;
    byId('sample').textContent = current.cheaper ? 'Prova il pareggio' : 'Torna a 2.700 kWh';
}
use.addEventListener('input', refresh);
document.querySelectorAll('[name=months]').forEach((radio) => radio.addEventListener('change', refresh));
byId('sample').addEventListener('click', () => {
    const tie = findTie(term());
    use.value = Number(use.value) === tie.annualKwh ? 2700 : tie.annualKwh;
    refresh();
});
refresh();
