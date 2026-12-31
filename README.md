# Yii3 Comparatore

Applicazione web sviluppata con Yii3 per il confronto delle offerte
di energia elettrica e l'analisi dei costi nel medio periodo.

# Yii3 Template

> Questo template è fornito "così com'è".
> Hardening e verifiche di sicurezza restano a carico di chi lo installa.

Template applicativo [Yii3](https://www.yiiframework.com/) con tema
ArchitectUI e domini admin pronti all'uso: utenti, ruoli e permessi, menu,
task e notifiche. Include una pipeline completa: test e scansioni in CI,
immagine pubblicata su GHCR, deploy automatico su VPS via SSH e monitoring con
Prometheus, Grafana, Loki, Alloy e notifiche Telegram.

Licenza [BSD-3-Clause](LICENSE) — contributi benvenuti, vedi
[CONTRIBUTING.md](CONTRIBUTING.md).

## Energy · Importazione e consultazione dei cataloghi luce

Il modulo `Energy` importa le offerte elettriche del mercato libero dal Portale
Offerte e conserva su MySQL lo storico di condizioni e prezzi. Dopo l'avvio
e le migrazioni, `docker compose exec app ./yii energy:import` acquisisce
l'ultima edizione. Le esecuzioni successive recuperano le nuove edizioni in ordine.

Con il ruolo `ADMIN` apri **Dati → Cataloghi** per consultare le edizioni
acquisite. In **Dati → Offerte** puoi cercare un codice, consultare i prezzi
e passare da una versione all'altra. **Dati** include anche le griglie di storico PUN,
tariffe elettriche e comuni ISTAT. In [**Importazioni**](docs/energy-import.md#importazioni)
ciascuna delle quattro fonti ha un elenco delle esecuzioni e il dettaglio
delle variazioni.

In **Analisi → Comparatore** scegli il comune, il tipo di cliente e l’operazione.
Inserisci potenza e consumi annui per confrontare le offerte disponibili.
Puoi indicare il contratto attuale per stimare il risparmio sulle voci
confrontabili. La stima esclude rete, oneri di sistema, accise e IVA.
Il cron di `energy:import` carica anche i [comuni ISTAT](docs/energy-import.md#comuni-istat)
al primo avvio e li ricontrolla ogni sette giorni.
La [guida al comparatore](docs/energy-import.md#comparatore) spiega come
scegliere la versione del contratto e interpretare i requisiti del venditore.

Nel dettaglio di un’offerta apri **Simulazione economica** e inserisci i kWh
annui in F1, F2 e F3. Inserisci anche la potenza impegnata in kW se richiesta
e scegli le opzioni e gli sconti applicabili. Consulta le **Descrizioni del
venditore** prima di confermare i requisiti personalizzati. **Stima spesa** mostra
il costo dei primi dodici mesi per le voci incluse, la media mensile e il
dettaglio per fascia. Puoi usare anche una
[versione storica dell’offerta](docs/energy-import.md#stima-di-una-singola-offerta).

Con almeno due edizioni, apri **Analisi → Variazioni offerte** e scegli le date.
La griglia evidenzia le offerte da verificare. Nel dettaglio trovi i valori
precedenti e successivi, le differenze di prezzo e i percorsi XML.

`docker compose exec -T app ./yii energy:import-pun` popola **Dati → Storico PUN**
con i prezzi mensili del Portale Offerte. Per le offerte indicizzate compatibili
puoi usare il PUN storico o un valore manuale. Il simulatore riconosce
il PUN trimestrale, bimestrale e mensile dal codice XML. Nel confronto puoi anche isolare
le variazioni delle [voci del venditore](docs/energy-import.md#potenza-sconti-e-prezzi-a-scaglioni) a parità di indice. La [guida allo
storico PUN](docs/energy-import.md#storico-pun) descrive il cron dedicato.

Dopo la migrazione `M202612280001EnergyTariff` e l’import dei cataloghi,
`docker compose exec -T app ./yii energy:import-tariffs` carica i parametri
per dispacciamento, mercato della capacità e componenti regolate. Se PD o PPE
mancano nel CSV del Portale, lo stesso [cron delle tariffe](docs/energy-import.md#tariffe-elettriche)
li recupera da ARERA per il trimestre dell’edizione e riprova le date incomplete.
Rete, oneri generali e imposte restano fuori dalla simulazione.

Per iniziare da una data precedente, consulta la
[guida Energy](docs/energy-import.md) prima del primo avvio.

## Requisiti

- Docker con Compose v2
- GNU make per i target di qualità (su Windows: WSL2)

## Avvio rapido

Il compose di riferimento è `compose.yml` alla radice (lo stesso usato dalla
CI): servizio `app` (FrankenPHP, build target `dev` con Xdebug) + servizio
`db` (MySQL 8.4).

```bash
git clone https://github.com/LucaArcudi/yii3-comparatore.git
cd yii3-comparatore
cp .env.example .env
docker compose up -d
docker compose run --rm app composer install
```

App su <http://localhost:8080> (porta: `DEV_PORT` in `.env`), MySQL esposto
su `localhost:3306` (`DB_PORT`). Il codice è bind-montato in `/app`: le
modifiche sono attive subito. Xdebug si abilita con `XDEBUG_MODE=debug` in
`.env`.

Alla **prima** inizializzazione del volume, MySQL carica lo schema di base.
Applica le migrazioni del framework (`yiisoft/db-migration`) per aggiungere
le tabelle e i permessi Energy. La catena di migrazioni ricostruisce anche un DB vuoto.

```bash
docker compose run --rm app ./yii migrate:up -y      # applica le migration
docker compose run --rm app ./yii migrate:history    # stato
docker compose run --rm app ./yii migrate:create ... # nuova migration
```

Primo utente admin (il seed, per scelta, non crea utenti):

```bash
docker compose run --rm app ./yii user:create admin@example.com "Admin"
```

Stampa una password generata, mostrata una sola volta; opzioni `--password`
e `--role` (default `ADMIN`). Reset totale del DB:
`docker compose down -v && docker compose up -d`.

## Test e qualità

I target Make usano lo stesso `compose.yml` della root e gli stessi strumenti
della CI. Falli passare prima di aprire una PR.

| Comando | Cosa fa |
|---|---|
| `make test` | suite Codeception con MySQL in uno stack isolato e temporaneo |
| `make psalm` | analisi statica |
| `make cs-fix` | PHP CS Fixer |
| `make rector` | refactoring automatici |
| `make composer-dependency-analyser` | igiene delle dipendenze |
| `make validate-ops` | actionlint, ShellCheck e render di tutti i Compose operativi |
| `make trivy-gate` | gate HIGH/CRITICAL con fix su filesystem e immagine prod |
| `make help` | elenco completo dei target |

`make test` usa il progetto Compose `yii3-comparatore-test`, applica le migration
su un volume DB nuovo e rimuove container e volumi al termine anche in caso di
errore. La porta MySQL di test predefinita è `33060`; può essere cambiata con
`make test TEST_DB_PORT=<porta>`. I deploy di produzione non sono target Make:
passano esclusivamente dalla pipeline e dagli script versionati descritti in
[`README_DEPLOY.md`](README_DEPLOY.md).

Le scansioni Trivy locali usano l'immagine ufficiale `aquasec/trivy`
(nessuna installazione richiesta), in modalità report-only con
`exit-code 0`; esclusioni in `trivy.yaml`:

```bash
make trivy        # filesystem + configurazioni
docker compose -f compose.yml build app
make trivy-image  # scansione dell'immagine app
```

## CI/CD

- **CI** (`.github/workflows/ci.yml`): validazione dei file operativi, build,
  scansioni Trivy, Composer validate/audit/dependency analysis, PHP CS Fixer,
  Psalm, suite Codeception e drill backup/restore isolato. Dopo i test
  costruisce una sola immagine prod, ne
  verifica anche il `HEALTHCHECK` e la sottopone al gate Trivy; su push a
  `main` pubblica su GHCR quella stessa immagine
  (`ghcr.io/lucaarcudi/yii3-template`, tag `latest` e SHA del commit). Uno
  schedule settimanale mantiene esercitata la procedura di recovery.
- **CD** (`.github/workflows/cd.yml`): al successo della CI su `main`
  allinea i file sul VPS via SSH, esegue il backup del DB, applica le
  migration (`migrate:up`) e fa `docker compose pull` + `up` con health
  check finale.
- **Monitoring** (`docker/monitoring/`): metriche, alert, log centralizzati e
  notifiche Telegram in uno stack Compose separato dal ciclo di deploy
  applicativo.

Dettagli operativi: [README_DEPLOY.md](README_DEPLOY.md) e
[indice della documentazione](docs/README.md). Mappa dei confini:
[flusso DevOps](docs/DEVOPS_WORKFLOW.md).
Roadmap: [piano di miglioramento](PIANO_MIGLIORAMENTO_TEMPLATE.md),
[sviluppo funzionale](docs/roadmap-sviluppo.md) e
[infrastruttura e osservabilità](docs/roadmap-infrastruttura.md).
Note di release: [CHANGELOG.md](CHANGELOG.md).
