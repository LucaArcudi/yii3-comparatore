# Dopo il bonus

Un bonus iniziale di 60 € compensa un prezzo al kWh più alto? Il modulo `Energy` mostra perché a parità di consumi la risposta può cambiare passando da uno a due anni.

## Avvio in locale

Dalla radice del progetto, con Docker Compose, crea il file di configurazione solo se manca. Su un’installazione già avviata basta aprire la pagina.

```bash
test -f .env || cp .env.example .env
docker compose up -d
docker compose run --rm app composer install
```

Apri [la demo](http://localhost:8080/dopo-il-bonus). Se hai personalizzato `DEV_PORT`, usa quella porta al posto di 8080. La pagina e l’API sono pubbliche. L’area amministrativa resta separata e conserva i propri controlli di accesso.

Con PHP e Composer locali puoi anche fare una prova senza Docker. Le offerte sono definite nel modulo e il calcolo non richiede dati dal database. Per utilizzare l’intera applicazione segui il [README del template](../README.md).

```bash
composer install
APP_ENV=dev php -S 127.0.0.1:8080 -t public public/index.php
```

## Esempio a 2.700 kWh annui

| Offerta | Prezzo al kWh | Quota mensile | Bonus iniziale | Primi 12 mesi | Totale 24 mesi |
| --- | ---: | ---: | ---: | ---: | ---: |
| Luce Start | 0,155 € | 9 € | 60 € | 466,50 € | 993,00 € |
| Luce Base | 0,140 € | 8 € | 0 € | 474,00 € | 948,00 € |

Ogni anno Start costa 40,50 € in più per l’energia e 12 € in più per il canone. Nel primo anno il bonus compensa i 52,50 € di differenza e lascia un vantaggio di 7,50 €. Sui due anni il costo extra sale a 105 €, mentre lo sconto resta di 60 €. Base diventa più economica di 45 €.

Premi **Prova il pareggio** per vedere la soglia di 3.200 kWh annui sui 12 mesi e di 1.200 kWh annui sui 24 mesi. **Vedi JSON** apre i valori corrispondenti alla selezione. **Scarica report HTML** salva una copia autonoma con tutte le combinazioni, utilizzabile offline anche su un computer privo di PHP.

Le offerte sono inventate. Il modello mantiene costanti prezzo, quota mensile e consumo annuo. Esclude rete, oneri, imposte e requisiti di accesso alle promozioni.

## API e comando Yii

```bash
curl 'http://localhost:8080/api/dopo-il-bonus?kwh=2700&months=24'
docker compose exec app php yii energy:compare 2700 24
```

Il consumo `kwh` è un intero da 0 a 50.000 e `months` vale 12 o 24. Entrambi sono obbligatori. L’API risponde con HTTP 422 e un messaggio JSON per valori mancanti o non validi.

Il JSON espone `annualKwh`, `months`, i preventivi `left` e `right`, il nome dell’offerta più economica in `cheaper` e il divario assoluto in `differenceCents`. Un pareggio dà `cheaper: null` e differenza zero. Gli importi sono centesimi interi. Ciascun totale è la somma di `energyCents` e `fixedCents` meno `discountCents`.

## Struttura del modulo

- [Configurazione DI](../src/Energy/di.php) definisce le due offerte. [Le rotte](../src/Energy/routes.php) sono raccolte dal template. Il comando è registrato in [config/console/commands.php](../config/console/commands.php).
- [ComparisonInput](../src/Energy/Comparison/ComparisonInput.php) applica le stesse regole di validazione all’API e alla console.
- [Offer](../src/Energy/Comparison/Offer.php) moltiplica i kWh per il prezzo in millesimi di euro. Arrotonda al centesimo alla fine di ogni anno, con mezzo centesimo per eccesso. Il bonus si sottrae una volta sola e non può superare la quota fissa del primo anno.
- [OfferComparator](../src/Energy/Comparison/OfferComparator.php) alimenta tutti e tre i punti di ingresso. La pagina incorpora 122 risultati calcolati dal server, da 0 a 6.000 kWh con passo di 100 su due durate. JavaScript seleziona e formatta i risultati senza calcolare i prezzi. La soglia è visibile quando la griglia contiene un pareggio esatto tra le due offerte di esempio.
- Il report include CSS e JavaScript nella pagina per funzionare offline. Il modulo non richiede migrazioni, pacchetti aggiuntivi o modifiche agli asset di ArchitectUI.

## Test mirati

```bash
docker compose exec app vendor/bin/codecept run Unit EnergyComparisonTest
docker compose exec app vendor/bin/codecept run Functional EnergyComparisonCest
docker compose exec app vendor/bin/codecept run Console EnergyCompareCest
```

I test coprono lo sconto, l’arrotondamento, gli input errati, il risultato a un kWh dalle soglie, la risposta HTTP e la coerenza tra report e API.
