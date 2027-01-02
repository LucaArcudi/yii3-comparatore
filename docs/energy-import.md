# Energy · Importazione e consultazione delle offerte luce

Il comando `energy:import` legge le offerte elettriche del mercato libero,
domestiche e per altri usi, pubblicate dal
[Portale Offerte di Acquirente Unico](https://www.ilportaleofferte.it/portaleOfferte/it/open-data.page).
Ogni XML rappresenta un catalogo completo. Usa gli estratti solo nei test isolati.

## Primo avvio

Nel progetto Docker avviato, applica le migrazioni.

```bash
docker compose exec app ./yii migrate:up -y
```

Senza argomenti il comando parte dall'ultima edizione disponibile.
Puoi aggiungere le edizioni precedenti con il [recupero storico](#recupero-storico). In seguito consulta il
portale e recupera in ordine cronologico le edizioni successive all'ultima
registrata. Se la fonte non è raggiungibile, l'esecuzione fallisce e si può
ripetere lo stesso comando.

```bash
docker compose exec -T app ./yii energy:import
```

Per iniziare lo storico da una data precedente, salva il primo XML completo
in `runtime/` con il nome originale e importalo prima di avviare il recupero
automatico. L'esempio usa il file del 18 dicembre 2026 già presente in locale.

```bash
docker compose exec -T app ./yii energy:import runtime/PO_Offerte_E_MLIBERO_20261218.xml
docker compose exec -T app ./yii energy:import
```

Puoi passare più percorsi locali allo stesso comando. In questo caso legge solo
i file indicati e li ordina per la data nel nome `PO_Offerte_E_MLIBERO_AAAAMMGG.xml`.
Se carichi direttamente il 18 e il 25, **lo storico conterrà due osservazioni**.
Per includere i giorni intermedi bisogna importarli prima del 25. Un'edizione
intermedia tra due date già registrate non può essere aggiunta con questi comandi.

Per l'esecuzione giornaliera il cron dell'host richiama il comando senza
argomenti. Il progetto lascia la pianificazione all'host. Su un VPS con fuso
`Europe/Berlin` o `Europe/Rome` la pianificazione `15 7 * * *` segue le 07:15
italiane anche al cambio d'ora.

## Recupero storico

La migrazione `M202701020002EnergyCatalogHistory` aggiorna le chiavi delle
offerte senza sostituire gli identificativi. Dopo il deploy verifica i due
comandi giornalieri. Le directory mensili di XML e CSV sul Portale usano il
mese senza zero iniziale, ad esempio `2027_1`. La data nel nome del file
conserva tutte le otto cifre. Sul VPS esegui i comandi nella directory di deploy.

```bash
cd /opt/yii3-comparatore
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-tariffs
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-history --dry-run
```

L’anteprima legge solo l’indice ufficiale. Mostra il numero di XML disponibili
prima del primo catalogo in MySQL e le date senza collegamento. Il 2 gennaio 2027
l’archivio non elencava le edizioni dal 19 al 26 aprile 2022 e del 10 gennaio
2025. I giorni assenti restano senza osservazione.

Per il recupero completo esegui una volta il comando seguente. Non occorre
un altro cron. Può durare molte ore. Usa una sessione persistente, ad esempio
con `tmux`, se chiudi la connessione SSH.

```bash
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-history
```

- Il comando parte dal giorno pubblicato prima della prima edizione registrata
  e procede a ritroso fino al **1° gennaio 2022** incluso. Richiede almeno
  un’edizione iniziale. Puoi scegliere un altro estremo pubblicato con
  `--from=2025-01-01` o limitare la singola esecuzione con `--limit=30`.
- Ogni file viene scaricato separatamente e rimosso dopo la lettura. Il comando
  acquisisce il blocco solo per verificare e scrivere l’edizione. In caso di
  errore o conflitto interrompe il lotto. Rilancia lo stesso comando per
  ripartire dalla prima data mancante. Per una forte variazione già verificata
  con la fonte puoi usare `--limit=1 --expected-count=N` sostituendo `N`
  con il conteggio verificato.
- Una versione invariata estende all’indietro il proprio intervallo. Una versione
  diversa si chiude all’edizione successiva. Le offerte correnti conservano
  gli ID. **Importazioni → Offerte** mostra un log per XML. Si aggiornano nella
  stessa transazione i contatori dell’edizione successiva e gli eventuali
  rientri, in ordine di calendario.
- Il recupero importa le condizioni dei venditori. La classifica usa sempre
  i parametri dell’ultima edizione per il contratto e per le alternative.
  Le edizioni storiche hanno `is_backfill = 1` e non accodano migliaia di CSV
  al cron delle tariffe. Per una simulazione con i parametri dell’epoca puoi
  richiedere `energy:import-tariffs --date=AAAA-MM-GG` se le fonti pubblicano
  i dati necessari.
- La coppia `PIVA_UTENTE` e `COD_OFFERTA` distingue i venditori che usavano
  lo stesso codice. Il primo XML del 2022 contiene 953 offerte per 913 codici
  distinti. Si veda l’identificazione dell’offerta nelle
  [specifiche SII v5.1 del 23 dicembre 2026](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
  (p. 21). Nei file storici si conserva anche una scheda priva di
  `ComponenteImpresa`. I prezzi mancanti impediscono la stima.

## Comuni ISTAT

Dopo la migrazione `M202612290001EnergyComparator` **basta il cron di
`energy:import` già configurato**. Senza argomenti, il comando verifica anche
l’anagrafica al primo avvio e dopo sette giorni dall’ultimo controllo riuscito,
anche nei giorni senza nuove offerte. Gli import da XML locali restano offline.
Il cron delle tariffe e quello del PUN restano invariati.

Per popolare subito i comuni o forzare un controllo in sviluppo esegui

```bash
docker compose exec -T app ./yii energy:import-municipalities
```

In produzione, dopo il deploy, l’equivalente dalla directory del progetto è

```bash
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-municipalities
```

La fonte è l’[elenco ufficiale dei comuni italiani di ISTAT](https://www.istat.it/classificazione/codici-dei-comuni-delle-province-e-delle-regioni/).
Per lavorare offline salva il [file XLSX nazionale](https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx)
in `runtime/` e passa `runtime/Elenco-comuni-italiani.xlsx` come argomento al comando dedicato.
Il primo foglio verificato il 29 dicembre 2026 contiene 7.894 comuni e 20 regioni.
Le colonne A, C ed E mantengono i codici testuali di regione, provincia e
comune. Per esempio, per Firenze i codici sono `09`, `048` e `048017`.
La colonna B contiene l’unità sovracomunale statistica, che per Firenze vale
`248`. Si usano anche denominazioni e sigla automobilistica per distinguere gli omonimi.

**Importazioni → Comuni ISTAT** mostra ogni tentativo, il file,
l’impronta e i conteggi. Un comune cessato diventa inattivo e può essere
riattivato. La struttura del foglio, le celle, i codici univoci e la sequenza
delle righe sono controllati prima della scrittura. Come protezione da file
parziali si richiedono almeno 7.000 comuni, tutte le 20 regioni e la perdita di
al massimo il 10% dei codici attivi. Una riorganizzazione oltre questa soglia
richiede una verifica della fonte. Un errore mantiene l’ultima anagrafica
valida e i cataloghi già acquisiti. Il comando segnala l’errore con codice
di uscita 1 e il cron ritenta al prossimo avvio.

## Località ISTAT

La migrazione `M202701020001EnergyLocalities` aggiunge le località abitate e
lo storico delle variazioni. Dopo i comuni, il cron esistente di `energy:import`
controlla anche le località. Le aggiorna al primo passaggio, dopo 30 giorni
e quando un’importazione modifica i comuni. Se il tentativo fallisce, conserva
l’ultima versione e riprova al passaggio successivo. L’importazione di XML
locali non accede al sito ISTAT.

Per anticipare il controllo in sviluppo, con i [comuni](#comuni-istat) già presenti, esegui

```bash
docker compose exec -T app ./yii energy:import-localities
```

In produzione, dopo il deploy, il comando equivalente è

```bash
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-localities
```

La fonte è [ISTAT, Basi territoriali definitive, Località puntuali italiane 2021](https://www.istat.it/notizia/basi-territoriali-e-variabili-censuarie/).
Il comando scarica lo [ZIP nazionale](https://www.istat.it/storage/cartografia/basi_territoriali/2021/LocalitaPuntuali_21.zip)
e legge `Localita_2021_Point.csv` (tabulato, Windows-1252). Se la connessione
si interrompe e il server ha dichiarato dimensione e identificativo ETag,
può riprendere il trasferimento dello stesso archivio fino a cinque tentativi
complessivi. Per lavorare offline passa come argomento il percorso del file
ZIP o del CSV originale nel container. Il controllo automatico riguarda
le revisioni di questa edizione. Per passare a una nuova base territoriale
occorre verificarne il tracciato e aggiornare la fonte.

Il lettore conserva centri e nuclei abitati (`TIPO_LOC` 1 e 2), escludendo
le denominazioni generiche di case sparse. Ricostruisce le sei cifre di
`PRO_COM` e le undici di `LOC_ID` mantenendo gli zeri iniziali. Verifica
l’univocità dei codici, la copertura di almeno 7.000 comuni e di tutte le
20 regioni. Le località senza un comune attivo vengono contate nel messaggio
del log e restano escluse. Se superano il 10% o scomparirebbe oltre il 10%
delle località attive, l’aggiornamento si ferma prima di modificare i dati.

Quando legge una località dalla bolletta, il browser scarica da
`GET /localita-fornitura` lo stesso elenco di nomi per tutti, senza inviare
l’indirizzo, il CAP o la provincia. Il comune attivo ha precedenza. Per le
frazioni servono nome e provincia. A parità di nome e provincia si propone
una scelta solo se ci sono comuni distinti. Per esempio, San Pantaleone (RC)
corrisponde a San Lorenzo, mentre San Pantaleone (BG) corrisponde a Grumello
del Monte. Si può correggere il campo anche dopo il riconoscimento automatico.
Il server verifica di nuovo il comune al momento del confronto e può risolvere
una frazione anche se il browser non ha ricevuto l’elenco.

## Storico PUN

Il comando dedicato individua a ogni esecuzione il link **Prezzi storici (csv)**
nella pagina [Open Data del Portale Offerte](https://www.ilportaleofferte.it/portaleOfferte/it/open-data.page).
La fonte pubblica un solo PUN per mese, già in €/kWh. I dati possono arrivare
in ritardo. Il simulatore indica sempre l'ultimo mese disponibile.

### Primo import e aggiornamento

Dopo la migrazione `M202612270001EnergyMarketPrice`, in sviluppo esegui il
comando seguente. Non occorrono credenziali di mercato.

```bash
docker compose exec -T app ./yii energy:import-pun
```

In alternativa puoi passare il CSV completo scaricato dal Portale Offerte.

```bash
docker compose exec -T app ./yii energy:import-pun runtime/prezzi-storici.csv
```

Il comando legge le colonne `AnnoMese` e `PUN (€/kWh)`, gestisce Windows-1252
e UTF-8 e verifica che ogni mese sia concluso secondo il calendario italiano.
Accetta valori da zero a meno di 10 €/kWh con al massimo dodici decimali.
Un mese ripetuto, mancante o non valido, un'unità inattesa o un file che
perde mesi già acquisiti interrompono l'importazione. Il registro conserva
l'errore e i prezzi precedenti restano disponibili.

Ogni esecuzione confronta tutte le mensilità. Una transazione inserisce i mesi
nuovi e aggiorna quelli rettificati senza riscrivere gli invariati. Il database
conserva per ogni prezzo il riferimento all’ultima modifica.
In **Importazioni → Storico PUN** trovi il nome e l’impronta del CSV,
il periodo e i conteggi. Un import senza modifiche termina con esito `skipped`.
Un blocco MySQL impedisce due import PUN simultanei senza bloccare i cataloghi.

### Cron in produzione

Dopo il deploy e la migrazione, dalla directory di produzione avvia una volta
il comando per popolare lo storico. L'esempio segue la configurazione di
[README_DEPLOY.md](../README_DEPLOY.md).

```bash
cd /opt/yii3-comparatore
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-pun
```

Nel crontab dello stesso utente che importa i cataloghi aggiungi una riga
indipendente. Adatta il percorso e i file Compose a quelli già utilizzati
sulla macchina. L'esempio controlla ogni mattina alle 07:30 locali se il
portale ha pubblicato nuovi dati o rettifiche.

```cron
30 7 * * * cd /opt/yii3-comparatore && /usr/bin/docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-pun
```

Apri **Importazioni → Storico PUN**.
Verifica l'esito, il periodo e i conteggi nel dettaglio. In caso di errore
puoi ripetere lo stesso comando. Il cron di `energy:import` resta invariato.

## Tariffe elettriche

Dopo la migrazione `M202612280001EnergyTariff`, esegui il comando dopo
l’importazione dei cataloghi. Le offerte già presenti restano utilizzabili.

```bash
docker compose exec -T app ./yii energy:import-tariffs
```

Il comando scarica dal [Portale Offerte](https://www.ilportaleofferte.it/portaleOfferte/it/open-data.page)
il CSV **Offerte Mercato Libero → Elettrico → Parametri** per l’ultima edizione,
per le date senza parametri e per quelle senza PD, PPE, `lambda` o uno dei 16 valori
per la [bolletta domestica](#bolletta-domestica). Controlla
**Importazioni → Tariffe elettriche**. Ogni data ha un log e una transazione.
Il codice di uscita è 1 se almeno un import fallisce. Si possono ritentare le
date mancanti con lo stesso comando. Un’esecuzione senza cataloghi lo segnala
e termina senza scaricare dati.

Il comando completa anche le vecchie edizioni acquisite con `energy:import`,
finché i relativi CSV sono disponibili sul Portale. Le edizioni del
[recupero storico](#recupero-storico) sono escluse dal recupero automatico. Se manca il fattore di perdita di rete `lambda`
oppure un parametro domestico, il log ne indica
il codice. Si conservano gli altri valori validi e si riprova al prossimo
avvio. Uno zero pubblicato è un valore valido. Nessun campo mancante viene
sostituito con zero o con un valore di un’altra edizione.

Una rettifica modifica solo i parametri il cui prezzo o la cui fonte sono cambiati.
Il log registra il nome e l’impronta del CSV del Portale, il file ARERA consultato
e la provenienza delle integrazioni. Un parametro obbligatorio mancante, un prezzo
non valido, un duplicato o la perdita di una voce già importata interrompono
l’import di quella data. Per ricontrollare una data precisa o usare un file
locale con il nome originale puoi eseguire uno dei due comandi seguenti.

```bash
docker compose exec -T app ./yii energy:import-tariffs --date=2026-12-25
docker compose exec -T app ./yii energy:import-tariffs runtime/PO_Parametri_Mercato_Libero_E_20261225.csv
```

### Produzione

Dopo il deploy, dalla directory del progetto, esegui il primo caricamento.

```bash
cd /opt/yii3-comparatore
docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-tariffs
```

Programma il controllo dopo i cataloghi. Con le offerte alle 07:15 e il
PUN alle 07:30, un esempio di riga per lo stesso crontab è

```cron
45 7 * * * cd /opt/yii3-comparatore && /usr/bin/docker compose --env-file .env.prod -f docker/prod/compose.yml -f docker/prod/compose.local.yml exec -T app ./yii energy:import-tariffs
```

### Aggiornamento trimestrale di PD e PPE

**Basta il cron giornaliero delle tariffe.** I prezzi espliciti del Portale
hanno la precedenza, anche quando valgono zero. Se manca il prezzo di
dispacciamento di maggior tutela (PD) o la perequazione (PPE), il comando
cerca il collegamento al foglio Excel nelle [condizioni economiche ARERA](https://www.arera.it/consumatori/valori-della-materia-energia-per-il-servizio-di-maggior-tutela).
Scarica il file una volta per esecuzione, anche se deve elaborare più date.
Il server deve poter raggiungere `www.arera.it` via HTTPS. L’immagine Docker
include già l’estensione PHP Phar per la lettura del file.

Il trimestre dipende dalla data del catalogo. Il comando verifica il nome
e il titolo del foglio, cerca le colonne PD e PPE nella quota energia in
€/kWh e controlla che i prezzi coincidano per residenti e non residenti.
Conserva il segno della PPE. Per esempio, nel [foglio ottobre–dicembre 2026](https://www.arera.it/fileadmin/area_operatori/prezzi_e_tariffe/E2026-smt.xlsx)
il PD è **0,017730 €/kWh** e la PPE è **−0,010270 €/kWh**. Il dettaglio
delle simulazioni indica la fonte delle voci integrate.

Il Portale può anticipare l’aggiornamento dei prezzi di capacità. Il lettore
confronta `cpty_mrkt_1`, `cpty_mrkt_2` e `cpty_mrkt_3` con i tre valori della
prima pubblicazione disponibile nello stesso trimestre. Se cambiano tutti e
tre, la decorrenza di PD e PPE integrate da altre fonti richiede verifica.
Le offerte interessate hanno una stima parziale e restano fuori classifica.
I valori presenti direttamente nel CSV del Portale restano utilizzabili.
Il controllo riparte a ogni trimestre. Può segnalare anche una rettifica
completa e non rileva gli anticipi se manca una pubblicazione precedente.
Vedi la [verifica del 30 dicembre](energy-validation.md#cambio-di-trimestre).

Se il trimestre tarda a uscire o il file cambia formato, il log riporta un
avviso. I parametri validi del Portale vengono salvati e i prezzi già acquisiti
per quella data sono preservati. La [tabella SEN](../src/Energy/Tariff/resources/tutela.csv)
copre come riserva il solo quarto trimestre 2026. Se un prezzo resta assente,
la stima risulta parziale per le offerte che lo richiedono. Il cron riprova le
edizioni incomplete anche dopo l’arrivo di nuovi cataloghi. Per riesaminare
una specifica edizione già completa dopo una rettifica usa `--date`.

**Importazione da file.** Passando il CSV del Portale come argomento, il
comando lavora senza rete. L’opzione facoltativa `--tutela=/app/runtime/tutela.csv`
sostituisce la ricerca ARERA e la tabella SEN con un CSV locale per quella
esecuzione. Il file deve avere intestazione `dal,al,pd,ppe`, date `AAAA-MM-GG`
inclusive senza sovrapposizioni e prezzi in €/kWh col punto decimale.
Lascia il cron senza questa opzione per mantenere l’aggiornamento automatico.

## Consultazione

Dal menu **Dati** puoi consultare i dati già importati in MySQL.
In **Analisi** trovi **Comparatore** e **Variazioni offerte**. Le pagine
sono di sola lettura. I parametri vengono letti dalla stessa base MySQL
senza chiamate di rete durante la simulazione. Si applicano i permessi della
scheda aperta. Lo storico PUN mantiene il proprio permesso.

MySQL conserva in UTC gli orari di importazione. Per un avvio alle 07:15
italiane troverai `06:15` in inverno e `05:15` in estate. I cataloghi e i log
mostrano le 07:15 in entrambi i casi. Il filtro **Data esecuzione** cerca nel giorno
italiano. Edizioni e orari di validità commerciale restano quelli della fonte.

| Griglia | Percorso | Gruppo permessi |
|---|---|---|
| Cataloghi | `/energy/catalog` | `ENERGY_CATALOG` |
| Offerte | `/energy/offer` | `ENERGY_OFFER` |
| Comparatore | `/energy/comparator` | `ENERGY_COMPARATOR` |
| Variazioni offerte | `/energy/inspection` | `ENERGY_INSPECTION` |
| Storico PUN | `/energy/market-price` | `ENERGY_MARKET_PRICE` |
| Tariffe elettriche | `/energy/tariff` | `ENERGY_TARIFF` |
| Comuni ISTAT | `/energy/municipality` | `ENERGY_MUNICIPALITY` |
| Registro generale | `/energy/import-log` | `ENERGY_IMPORT_LOG` |

La migrazione `M202612260001EnergyPermissions` assegna ad `ADMIN` i sei permessi
di cataloghi, offerte e log. `M202612260002EnergyInspectionPermissions` aggiunge
`ENERGY_INSPECTION_ACCESS` e `ENERGY_INSPECTION_VIEW_ALL` allo stesso ruolo.
La migrazione `M202612270001EnergyMarketPrice` assegna ad `ADMIN` il permesso
`ENERGY_MARKET_PRICE_ACCESS` per la griglia PUN e l'utilizzo dello storico
nel simulatore. Nella griglia puoi filtrare per mese iniziale e finale
inclusi.

Per abilitare un altro ruolo, assegna il permesso con suffisso `_ACCESS` per
il menu e la griglia. Per aprire il dettaglio serve anche `_VIEW_ALL`.
Per esempio, per consultare i prezzi servono `ENERGY_OFFER_ACCESS` e
`ENERGY_OFFER_VIEW_ALL`. I collegamenti tra sezioni rispettano i permessi
della destinazione.

1. In **Dati → Cataloghi** apri un’edizione e scegli **Vedi offerte**. La griglia
   include anche le offerte rimaste invariate da edizioni precedenti.
2. Entrando direttamente in **Offerte** trovi le offerte presenti nell’ultima
   edizione. In **Filtri** puoi scegliere un’altra edizione, tutti i codici
   oppure solo quelli usciti. Queste ultime due opzioni mostrano una riga per
   coppia di venditore e codice con l’ultima versione osservata. Puoi anche cercare per codice,
   nome, partita IVA del venditore, tipo cliente e tipo di prezzo.
3. Usa **Valida il** per filtrare le offerte le cui condizioni commerciali
   sono valide per almeno una parte della giornata. La data di edizione
   seleziona invece il catalogo in cui cercare.
4. Apri l’offerta per consultare canali di attivazione, pagamenti, validità,
   prezzi per fascia, scaglioni e sconti. In **Storico versioni** seleziona
   una riga per vedere i dati di quella versione. **Indietro** riapre la
   griglia con filtri, ordinamento e pagina di partenza.
5. In **Tariffe elettriche** cerca i valori per edizione, parametro o fonte.
   Gli importi mantengono la precisione del CSV. IVA e perdite di rete sono
   coefficienti, ad esempio 0,1 equivale al 10%.
6. In **Comuni ISTAT** cerca per codice o nome, provincia o sigla, regione e
   stato. La griglia comprende anche i comuni cessati. Il comparatore continua
   a proporre solo i comuni attivi.

Le griglie di storico PUN, tariffe e comuni mostrano i valori e la data
dell’ultima modifica. Per esaminare le esecuzioni apri la voce corrispondente
in **Importazioni**.

## Importazioni

Ogni voce del menu apre una griglia di esecuzioni filtrabile per giorno
italiano, file ed esito. Apri una riga per verificare orari, messaggio,
impronta, contatori e variazioni. Puoi filtrare anche le variazioni e
ritornare alla pagina di partenza. Il registro generale resta accessibile
direttamente da `/energy/import-log`. Restano validi gli indirizzi dei vecchi dettagli.

| Report | Percorso | Dettaglio delle variazioni |
|---|---|---|
| Offerte | `/energy/import-log/catalog` | Codice, ingresso, modifica, uscita o rientro e collegamenti alle versioni disponibili |
| Storico PUN | `/energy/import-log/pun` | Mese, prezzo precedente e prezzo importato in €/kWh |
| Tariffe elettriche | `/energy/import-log/tariff` | Data dell’edizione, parametro, unità, valori e fonti prima e dopo la rettifica |
| Comuni ISTAT | `/energy/import-log/istat` | Codice, ingresso, modifica, cessazione o riattivazione con denominazione, provincia e regione |
| Località ISTAT | `/energy/import-log/locality` | Codice località e comune, operazione e denominazioni precedenti e successive |

Il registro richiede `ENERGY_IMPORT_LOG_ACCESS` e il dettaglio richiede
anche `ENERGY_IMPORT_LOG_VIEW_ALL`. Le variazioni sono visibili a chi può
consultare la griglia dei dati corrispondenti. L'apertura delle versioni
richiede anche `ENERGY_OFFER_VIEW_ALL`. Con `ENERGY_CATALOG_ACCESS` puoi aprire
**Dati → Cataloghi** anche dal pulsante **Cataloghi** in **Dati → Offerte**.
Per vedere le variazioni delle località serve anche `ENERGY_MUNICIPALITY_ACCESS`.
Più tentativi di importazione possono riguardare la stessa edizione.

La migrazione `M202612310001EnergyImportReports` assegna ad `ADMIN` i permessi
`ENERGY_TARIFF_ACCESS` e `ENERGY_MUNICIPALITY_ACCESS`. Per gli altri ruoli
assegnali solo a chi deve consultare i relativi dati. Restano invariati i
permessi di simulazioni e comparatore, i comandi e i cron.

Le variazioni delle offerte si ricavano dalle versioni aperte e chiuse in
ciascuna edizione. Il conteggio delle modifiche comprende anche i cambiamenti
testuali. Per il PUN, le tariffe, i comuni e le località, ogni nuova esecuzione salva le
variazioni nella stessa transazione dei dati e dei contatori. Una rettifica
può cambiare la sola fonte. Le righe invariate sono contate una volta e
non vengono duplicate. Un tentativo saltato o fallito conserva il proprio
log senza ripetere le variazioni di un import precedente.

Per i log precedenti alla migrazione, **Dati recuperati** mostra i valori
ancora associati a quell'esecuzione tramite `import_log_id`. L'avviso indica
quante righe sono state recuperate sul totale originale, anche se il valore
è zero. I dati già sovrascritti restano sconosciuti. La migrazione conserva
queste righe anche se un'importazione successiva le rettifica.

## Variazioni offerte

Apri **Analisi → Variazioni offerte**. La pagina propone le ultime due edizioni
importate. Per confrontare date anche distanti scegli prima l’edizione più
vecchia, poi la più recente e premi **Confronta**. Puoi riaprire la stessa
coppia tramite un link come `/energy/inspection?from=2026-12-18&to=2026-12-25`.

La griglia iniziale **Da verificare** mostra i codici presenti in entrambe
le edizioni con modifiche oltre le date di validità commerciale. Quando il
conteggio è zero, usa i pulsanti del riepilogo per vedere gli altri gruppi.
**Filtri** cerca per codice o per nome in entrambe le versioni. I conteggi
tengono conto di questa ricerca.

| Gruppo | Come leggere il conteggio |
|---|---|
| Da verificare | Cambiamenti nelle condizioni economiche, commerciali o in entrambe. Il solo cambio di formato di un importo ha un esito distinto. |
| Solo date | Cambia esclusivamente l’inizio o la fine della validità, oppure entrambi. |
| Modificate | Somma di **Da verificare** e **Solo date**. Ogni offerta conta una volta. |
| Nuove | Presenti solo nella seconda edizione e mai osservate prima della prima data scelta. |
| Rientrate | Presenti solo nella seconda edizione, con almeno un’osservazione precedente alla prima data. |
| Uscite | Presenti solo nella prima edizione. |
| Invariate | Stesso contenuto nelle due edizioni, anche in caso di un’uscita intermedia. |

Il confronto associa le offerte per `PIVA_UTENTE` e `COD_OFFERTA`. Due codici distinti con lo
stesso nome rimangono separati. Un’offerta assente in entrambe le edizioni
resta fuori dal conteggio. Per ricostruire gli eventi intermedi consulta lo
storico della singola offerta. Sommare le variazioni dei log giornalieri può
dare risultati diversi dal confronto tra le due date.

Apri il dettaglio per vedere le condizioni delle due versioni e la griglia
dei campi cambiati con il percorso nel frammento XML. I collegamenti alle
schede complete richiedono anche i permessi di **Offerte**. **Indietro**
ripristina le date, i filtri, l’ordinamento e la pagina.

Per un prezzo confrontabile la differenza è il secondo importo meno il primo,
nella stessa unità. L’abbinamento tiene conto di componente, fascia e scaglione.
Se l’identità è ambigua trovi i blocchi da verificare senza differenza numerica.
La variazione di un prezzo unitario da sola non determina la spesa in bolletta.

Il confronto è calcolato a richiesta sulle versioni MySQL. L’elenco esamina
l’XML solo per i codici comuni con impronte diverse e non salva il risultato.
Il comando di importazione e la sua pianificazione rimangono invariati.

## Confronto pubblico

Nella [home pubblica](../README.md#confronto-delle-offerte-dalla-bolletta)
la lettura del PDF avviene nel browser. **Controlla i campi** invia a
`POST /confronta-offerte` il profilo domestico, il codice offerta, il tipo
di prezzo e gli eventuali prezzi confermati nel modulo. Il file, il suo nome e il nome dell’offerta
restano sul dispositivo. La richiesta include il token CSRF. Solo il numero
di pagina può apparire nell’URL. Le risposte usano `private, no-store`.
Il server ricalcola il confronto a ogni pagina senza salvare profilo o risultati.
Le pagine del gestionale conservano le proprie autorizzazioni.

- Inserisci il comune di fornitura, ad esempio `Pisa (PI)`, un nome univoco
  o le sei cifre ISTAT. Le offerte nazionali non richiedono un’area. Per
  includere anche le offerte locali, il sistema risale dal comune attivo
  alla provincia e alla regione. In caso di frazione usa le
  [località ISTAT](#località-istat) e richiede una correzione se il comune
  resta incerto. Si applicano i criteri di `ZoneOfferta` delle
  [specifiche SII v5.1 del 23 dicembre 2026](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
  (§7.1, p. 60, XSD v5.0 per il tracciato dal 1° aprile 2026).
- Indica residenza, potenza e consumo annuo. Le tre fasce devono sommare
  esattamente il totale. Se mancano tutte, il sistema applica al totale
  fornito la ripartizione domestica convenzionale delle
  [regole del Portale Offerte v4.4 del 23 dicembre 2026](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=10)
  (§3, p. 10), con F1 al 33%, F2 al 31% e F3 al 36%. F3 assorbe il residuo
  dell’arrotondamento al Wh. Il modulo segnala la stima.
- Se la bolletta contiene solo consumi parziali, il modulo precompila
  il totale e le fasce disponibili e segnala che il periodo è incompleto.
  I dati annui hanno la precedenza. Il lettore tiene separati i due periodi.
  Il confronto usa i valori confermati senza proiettarli su dodici mesi.
- Il [comparatore](#comparatore) simula un cambio fornitore domestico dal
  mese corrente, con i parametri dell’ultima edizione. Il PUN ipotizzato
  è la media degli ultimi 12 mesi consecutivi disponibili, altrimenti
  l’ultimo mese disponibile. Restano fuori classifica le offerte che
  richiedono dati o scelte aggiuntive, incluse quelle indicizzate al PUN
  in assenza dello storico. Non si presume l’adesione a servizi opzionali.
- Se il PDF espone una formula monoraria supportata e le relative quote
  ricorrenti, **Prezzi della bolletta** mostra il prezzo fisso o lo spread
  sul PUN, il dispacciamento in €/kWh e la quota di vendita in €/mese.
  Per i prezzi fissi si cercano importi unitari comprensivi delle perdite.
  Per il PUN servono un indice esplicito, colonne identificabili e spread
  già comprensivo di perdite. Si applica il PUN dello scenario comune con
  le perdite dell’edizione. Per la parte indicizzata vedi le
  [regole del Portale Offerte v4.4](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=27) §3.5.1.
- Le quote giornaliere sono moltiplicate per 365 e quelle mensili per 12.
  La somma annua include l’eventuale quota fissa di dispacciamento ed è
  riportata al mese con sei decimali. Il calcolo mantiene costanti i
  corrispettivi confermati. Sono esclusi volture, canone TV e conguagli.
  Quando sono presenti più formule per periodi espliciti, la proposta usa
  solo l’ultimo periodo e richiede conferma. Una formula incompleta o
  ambigua non genera prezzi. Il prezzo medio dello scontrino e il totale
  da pagare non identificano i corrispettivi contrattuali.
- I prezzi confermati hanno precedenza anche se il codice è sconosciuto.
  Se l’archivio consente un calcolo e la stima differisce, la pagina espone
  anche il risultato con i prezzi originali. Se mancano prezzi confermati
  si cerca un contratto domestico con codice identico e tipo di prezzo
  compatibile. I rientri dello stesso venditore con identica impronta XML
  equivalgono a una sola versione. Condizioni diverse restano ambigue.
  La data di attivazione può seguire la fine della commercializzazione.
  Si ipotizzano ancora in vigore i prezzi ricorrenti della versione trovata.
  Il tipo di prezzo della bolletta non limita le alternative. Il codice
  attuale è escluso dalla classifica anche in caso di ambiguità.
  Se manca il riferimento, restano consultabili i costi delle alternative.
  Se i parametri domestici dell’edizione sono incompleti, un avviso sospende
  la classifica.

## Comparatore

Apri **Analisi → Comparatore**. La migrazione `M202612290001EnergyComparator`
assegna `ENERGY_COMPARATOR_ACCESS` ad `ADMIN`. Lo stesso permesso protegge
la ricerca dei comuni. Per accedere allo storico PUN serve anche
`ENERGY_MARKET_PRICE_ACCESS`. Per aprire le schede e cercare il contratto
per codice servono `ENERGY_OFFER_ACCESS` ed `ENERGY_OFFER_VIEW_ALL`.

1. Scegli cliente, residenza per il domestico, comune e operazione. Digita almeno
   due caratteri per cercare il comune o inserisci direttamente le sei cifre ISTAT.
2. Sostituisci i consumi di esempio con i kWh annui F1, F2 e F3 e indica i kW
   impegnati. Il mese di attivazione serve ai prezzi e agli sconti a termine.
3. Scegli fisso, variabile o entrambi. A tutte le offerte indicizzate compatibili
   si applica lo stesso [PUN](#offerte-indicizzate), storico o manuale.
   La proposta iniziale usa gli ultimi dodici mesi consecutivi disponibili
   o l’ultimo mese se la serie è più breve o incompleta. **Senza PUN** lascia
   in sospeso le offerte che lo richiedono. Inserire zero è un’ipotesi esplicita.
4. Se necessario, limita pagamento e canale di attivazione. La gestione online
   per gli sconti è una scelta distinta dal canale di sottoscrizione.
   Lo sconto per fattura elettronica e domiciliazione bancaria richiede entrambe
   le scelte. L’opzione verde si applica solo alle offerte che la prevedono.
5. Seleziona **Solo classifica** o imposta il contratto attuale e premi
   **Confronta offerte**. Puoi filtrare per nome, codice, partita IVA del
   venditore e, con un riferimento valido, **Solo più convenienti**.
6. In **Da approfondire**, controlla le [quote fisse](#quote-fisse-da-verificare),
   le [altre componenti e gli sconti](#componenti-e-sconti-da-verificare).
   Apri **Opzioni e condizioni per gli sconti**, indica le voci previste dal
   contratto e premi **Ricalcola**. Un’anomalia economica ancora presente
   tiene l’offerta fuori classifica anche dopo la scelta.

### Contratto attuale e risparmio

Con **Codice offerta in bolletta** premi **Cerca versioni** e seleziona
esplicitamente quella che corrisponde al contratto. Lo storico include anche
le offerte uscite dal catalogo. La data di osservazione indica quando la versione
è entrata nell’archivio. Verifica eventuali rinnovi in bolletta. Si usano
i prezzi base ricorrenti, escludendo sconti e costi una tantum. La versione
selezionata viene omessa dalle alternative. Condizioni a termine, costi
incompleti o scelte irrisolte impediscono di mostrare un risparmio attendibile.

Se il codice manca, le condizioni sono cambiate o ci sono sconti attivi,
inserisci i prezzi del contratto. Sono previsti fisso monorario, biorario
F1/F23, triorario e PUN più spread. Compila il canone mensile e aggiungi
il dispacciamento in €/kWh solo se è separato. Inserisci nelle altre voci
il saldo annuo degli importi rimanenti, comprese quote potenza ed eventuali
sconti ricorrenti imponibili con segno negativo. Inserisci solo importi di
vendita prima delle imposte. Per i domestici il calcolo aggiunge rete,
oneri di sistema, accisa e IVA al contratto attuale e alle alternative.
Per un contratto onnicomprensivo usa la versione da catalogo, perché il modulo
manuale richiede il prezzo di vendita separato.

Per esempio, 3.000 kWh a 0,18 €/kWh comprensivi di dispacciamento e 10 €/mese
danno 660 €/anno di vendita. Con un’alternativa a 396 €/anno il risparmio
sulla vendita è 264 €/anno. Per due tariffe domestiche ordinarie con le
stesse spese di rete, oneri, accisa e IVA al 10%, il risparmio sale a
**290,40 €/anno**, in media **24,20 €/mese**. Un valore negativo indica una maggiore
spesa. Lo stesso profilo e i parametri dell’ultima edizione valgono anche
per il contratto storico. La classifica ordina i costi del primo anno prima
dell’arrotondamento, poi per codice a parità di importo. Profilo e risultati
viaggiano in POST e non vengono salvati. Il cambio pagina ricalcola la classifica.

### Requisiti e offerte fuori classifica

Le [specifiche SII v5.1](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
del 23 dicembre 2026 (§6 punti 10 e 12, §7.1 pp. 52–60, tracciato dal
1° aprile 2026) e gli XSD v5.0 definiscono i codici. Le ipotesi economiche
sono quelle della [simulazione](#fonti-ufficiali-e-perimetro-della-simulazione).

Si considerano le offerte dell’ultimo catalogo, commercialmente valide
al momento della richiesta in ora italiana, del tipo di cliente e prezzo
selezionati. La pagina avvisa se l’edizione è precedente alla data odierna.
Si verificano `OFFERTA_SINGOLA`, `DOMESTICO_RESIDENTE`, tutte le occorrenze di
`TIPOLOGIA_ATT_CONTR`, i limiti inclusivi di potenza e consumo, i pagamenti
e i canali. Senza `ZoneOfferta` l’offerta è nazionale. Altrimenti basta
la corrispondenza di regione, provincia o comune con l’anagrafica corrente.
**Escluse per i requisiti** conta la prima incompatibilità per ogni offerta.

- **Classifica** mostra le stime calcolabili per il perimetro indicato.
  Apri **Requisiti da verificare** per leggere le clausole limitanti del
  fornitore e le modalità generiche `99` quando la preferenza non è confermata.
  I testi liberi non determinano automaticamente la sottoscrivibilità.
  Per durate inferiori all’anno il costo è proiettato su dodici mesi con avviso.
- **Da approfondire** raccoglie prezzi parziali, parametri mancanti e
  scelte da completare. La voce verde standard `06` può coprire l’energia
  da sola. Se sono presenti prezzi energia `04` solo opzionali, la classifica
  richiede una scelta esplicita. Le sole voci di commercializzazione `02`
  restano fuori classifica. Verifica le opzioni, il dispacciamento e gli
  eventuali sconti personalizzati, poi premi **Ricalcola**. Le scelte valgono
  per la singola versione. Un requisito di sconto `99` non confermato lascia
  lo sconto escluso.
- **Non calcolabili** riporta anche gli indici differenti dal PUN e le
  strutture senza prezzo a consumo utilizzabile. La scheda dell’offerta
  resta consultabile con i relativi permessi.

## Simulazione economica

### Fonti ufficiali e perimetro della simulazione

Per le edizioni di dicembre 2026 abbiamo verificato le seguenti fonti.

- [Specifiche di trasmissione SII v5.1 del 23 dicembre 2026](https://siiportale.acquirenteunico.it/documents/11387888/11426817/Funzionamento+e+Specifiche+del+Processo+di+Trasmissione+Offerte+Mercato+Retail_v5.1.pdf/efd39367-4e31-880e-4be0-7c9f4b1dedd1?t=1798067195321&download=true) (§7.1, pp. 52–62). Definiscono il significato dei codici e i vincoli tra campi.
- [Schemi XSD v5.0 e archivio delle specifiche](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail). Gli schemi indicano tipi, ripetizioni e valori ammessi nei flussi dei venditori. Il simulatore legge i frammenti Open Data già importati.
- [Regole di calcolo v4.4 del 23 dicembre 2026](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=27) (§3.5). Il Portale usa quotazioni a termine. Qui si simula un profilo personale con indice storico o manuale, limitatamente alle voci supportate del venditore.

Prima di aggiornare le regole controlla le date di applicazione e le nuove
versioni nelle pagine [Mercato Retail](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
e [Calcolo della spesa](https://www.ilportaleofferte.it/portaleOfferte/it/calcolo-bolletta-gas-luce-formula-energia-stima-consumi.page).
Un testo diverso resta visibile nel confronto XML anche quando non cambia il calcolo.

### Stima di una singola offerta

Apri **Dati → Offerte**, scegli l’offerta e premi **Simulazione economica**
in alto nella scheda. Basta un solo catalogo. Per usare condizioni precedenti
apri prima la versione desiderata in **Storico versioni**. Il modulo mantiene
la versione visualizzata anche se nel frattempo viene importato un altro catalogo.

Inserisci i kWh annui in F1, F2 e F3, completa il profilo e premi **Stima spesa**. Il riepilogo
mostra il costo annuo delle voci incluse e la media mensile, ottenuta dividendo
il costo annuo per 12 prima dell’arrotondamento ai centesimi. La griglia riporta
prezzo unitario, quantità e costo annuo per ciascuna voce e fascia.

- A **prezzo fisso** vengono considerate le componenti standard e le opzioni
  selezionate della versione, anche se mancano in altre edizioni.
- Per un’offerta **indicizzata** occorre un valore dell’indice. Scegli il
  [PUN storico](#offerte-indicizzate) quando disponibile oppure inserisci
  un valore in €/kWh. Zero è una scelta esplicita. Il campo vuoto non produce
  una stima. Con un coefficiente diverso da 1 la spesa resta non calcolabile.
- Se una voce è esclusa, la scheda ne spiega il motivo. Se restano solo quote
  fisse, manca il prezzo a consumo necessario per stimare la spesa.

Ad esempio, per 3.000 kWh annui a 0,150 €/kWh e un canone annuo di 96 €,
il subtotale di queste due voci è **546 € all’anno**, in media **45,50 € al mese**.
Le eventuali componenti di dispacciamento e regolate si aggiungono in griglia.

Servono `ENERGY_OFFER_ACCESS` e `ENERGY_OFFER_VIEW_ALL`. Il PUN storico
richiede anche `ENERGY_MARKET_PRICE_ACCESS`. Per simulare una singola offerta
bastano i dati già importati e i permessi indicati.

### Confronto tra due edizioni

Nel dettaglio di **Variazioni offerte**, se lo stesso codice compare in entrambe
le edizioni, puoi stimare quanto cambia la spesa annua applicando le due
versioni allo stesso profilo. Le date selezionano le condizioni da simulare.
La distanza tra i cataloghi non cambia il periodo di calcolo.

Inserisci i kWh annui in F1, F2 e F3, completa il profilo e premi **Calcola impatto**.
Il dettaglio del confronto mantiene i permessi
`ENERGY_INSPECTION_ACCESS` e `ENERGY_INSPECTION_VIEW_ALL`.

La simulazione usa i frammenti XML delle due versioni già importate, incluse
le voci invariate. Confronta due prezzi fissi oppure due versioni indicizzate
con le stesse regole. Abbina le componenti per nome, tipologia e macroarea
e verifica che le fasce e le unità coincidano. Se una voce cambia nome,
il simulatore può abbinarla quando rimane un solo candidato per parte
con stessa macroarea, opzione, unità e fasce. La griglia mostra entrambi
i nomi. Le componenti di prezzo non abbinabili sono escluse. Per gli sconti
identificabili si considera anche l’effetto dell’introduzione o della rimozione.
Se lo sconto di pari nome è ambiguo in una delle versioni viene escluso in entrambe.

### Profilo e regole comuni

In entrambe le schermate i tre valori di esempio sono modificabili.
Compila tutte le fasce, anche quelle a zero. Usa fino a 9 cifre intere e
3 decimali, con virgola o punto e senza separatori delle migliaia.
Il modulo invia i dati in POST. Profilo, eventuale valore dell’indice e
risultato restano fuori dall’URL e non vengono salvati. Ogni prezzo in
€/kWh si applica ai consumi indicati in tabella.

| Tipo di prezzo | Fasce XML | Consumo applicato |
|---|---|---|
| Monorario (`01`) | `01` | F1 + F2 + F3 |
| Biorario (`91`) | `01`, `91` | F1, poi F2 + F3 |
| Triorario (`03`) | `01`, `02`, `03` | F1, F2, F3 separatamente |

Una quota in €/anno senza fasce si somma una sola volta, anche con consumi
nulli. La griglia mostra il dettaglio per componente e fascia. Il calcolo usa
decimali esatti con `brick/math` e arrotonda ai centesimi solo nel riepilogo.
Nel confronto la differenza annua è il secondo costo meno il primo. La media mensile divide
questa differenza per 12. Quando si possono stimare entrambi i costi, la
variazione percentuale usa come base il primo e mostra un trattino se è zero.

- **Calcolabile** indica che le componenti previste dalla simulazione sono
  utilizzabili. Per il domestico con profilo e parametri completi si calcola
  anche la spesa comprensiva di rete, oneri, accisa e IVA.
- **Differenza calcolabile** indica che si può isolare la variazione delle
  voci del venditore a parità di indice.
- **Parzialmente calcolabile** mostra l’importo delle sole voci utilizzabili
  e spiega le esclusioni. Per esempio, un canone invariato può dare una
  differenza nulla anche quando cambia un prezzo a scaglioni escluso.
- **Non calcolabile** indica che mancano voci utilizzabili o che le regole
  di prezzo sono incompatibili. Il dettaglio ne spiega il motivo.

Restano fuori dal calcolo le fasce peak/off-peak e le voci ambigue. Per
**Altri usi** il confronto resta limitato alla vendita. Per esempi riproducibili
consulta la [verifica su offerte e fatture](energy-validation.md).

### Bolletta domestica

Per le offerte elettriche con `TIPO_CLIENTE=01`, indica **residenza**, **potenza
impegnata** e consumi annui. `DOMESTICO_RESIDENTE` è un requisito di adesione
del venditore. La residenza usata per il calcolo viene dal profilo.
In **Offerte** e **Variazioni offerte** puoi lasciare incompleto il profilo,
se i prezzi e i limiti lo consentono. In quel caso si vedono solo le voci
disponibili con un avviso di stima parziale. Le stime parziali e le quote
ancora da verificare non partecipano alla classifica domestica.

Il riepilogo distingue il primo anno di vendita dalle altre spese. La griglia
mostra il dettaglio delle voci del venditore. Per entrambe le versioni nel
confronto si usano i parametri dell’edizione più recente. Nel comparatore
si usa l’ultimo catalogo, anche per il contratto attuale. Se la versione
storica contiene incentivi di ingresso o costi una tantum, il riferimento
li esclude e ricalcola l’IVA. Senza quotazione dell’indice, **Solo variazioni**
isola la differenza delle voci confrontabili prima delle imposte.

Le formule seguono le [regole del Portale Offerte v4.4 del 23 dicembre 2026](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=13),
§§3.1.4–3.1.6 e 3.5, per la stima annua. I valori vengono dal CSV giornaliero
del mercato libero elettrico. La potenza è in kW e i consumi sono la somma
dei kWh delle tre fasce.

| Voce | Calcolo |
|---|---|
| Trasporto e gestione contatore | `sigma1` annuo, `sigma2 + uc6s_d` per kW e `sigma3 + uc3 + uc6p_d` per kWh |
| Oneri residente | `asos_dr + arim_dr` per kWh |
| Oneri non residente | `asos_dnr_f + arim_dnr_f` annui e `asos_dnr_v + arim_dnr_v` per kWh |
| Accisa | `acc_c_nr` per il non residente, `acc_c_r_h` per il residente oltre 3 kW, `acc_c_r_l` sui kWh imponibili del residente fino a 3 kW |
| IVA | `iva_c` moltiplicata per vendita imponibile, rete, oneri e accisa, prima di sottrarre gli sconti dopo IVA |

Fino a 3 kW per i residenti, i primi 1.800 kWh annui sono esenti fino a
2.640 kWh consumati. Oltre quella soglia l’esenzione si riduce di un kWh
per ogni kWh in più e si azzera a 4.440 kWh. È il criterio annuale del
Portale. La ripartizione effettiva dei consumi e gli arrotondamenti delle
singole fatture possono produrre differenze.

Per le offerte onnicomprensive si applicano le [specifiche SII v5.1](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
§6 punti 20–21 e §7.1, XSD v5.0, dal 1° aprile 2026.
`OFFERTA_ONNICOMPRENSIVA=01` comprende già rete e oneri. Con il codice `02`
il prezzo a consumo, incluso l’eventuale indice, si applica ai kWh in più
o in meno rispetto a `CONSUMO_CANONE`. L’accisa usa il consumo effettivo.
Si richiedono una sola quota annua standard in macroarea `01` e un solo
prezzo monorario standard in `02`. Ulteriori corrispettivi di dispacciamento,
componenti regolate o strutture incompatibili impediscono il calcolo.

La data identifica la pubblicazione, che può anticipare l’entrata in vigore
delle tariffe. Per esempio il [CSV del 30 dicembre 2026](https://www.ilportaleofferte.it/portaleOfferte/resources/opendata/csv/parametriML/2026_12/PO_Parametri_Mercato_Libero_E_20261230.csv)
riporta già parametri diversi da quelli del 29. [ARERA, delibera 533/2026/R/com](https://www.arera.it/fileadmin/allegati/docs/26/533-2026-R-com.pdf)
aggiorna gli oneri dal 1° gennaio 2027. Per una stima confrontabile si tengono
costanti i valori pubblicati nell’edizione per dodici mesi. Il mese di
attivazione regola i prezzi a termine del venditore. La simulazione non
ricostruisce le fatture storiche mese per mese. Bonus sociale, canone TV,
volture, depositi, arretrati e conguagli personali restano esclusi.

**Esempio.** Con 514 kWh annui, 3 kW e profilo non residente, un prezzo
monorario di 0,178 €/kWh con D14, quota annua confermata di 96 € e sconto
imponibile di 60 € dà **397,85 €** nel primo anno con i parametri del
25 dicembre 2026. La vendita vale 136,11 €, la rete 101,77 €, gli oneri
112,13 €, l’accisa 11,67 € e l’IVA 36,17 €. Con i parametri del 30 dicembre
si ottengono **404,58 €**. I calcoli mantengono i decimali fino al riepilogo.

### Dispacciamento e componenti regolate

La scheda usa i parametri dell’edizione selezionata. Se si apre una versione
senza indicare l’edizione, vale l’ultima data del catalogo in cui quella
versione era presente. Il modulo conserva la data anche nell’invio del profilo.
Nel confronto si usa l’edizione più recente fra le due per entrambi i calcoli.
In questo modo una sola variazione della tariffa esterna lascia invariata la
differenza. La scheda storica può perciò avere un totale diverso dal valore
della stessa versione ricalcolata nel confronto. Si ipotizzano prezzi costanti
per dodici mesi e il periodo del PUN resta indipendente.

In griglia **D** indica `Dispacciamento/TIPO_DISPACCIAMENTO` e **R** indica
`ComponentiRegolate/CODICE`. Si usano le voci dichiarate nell’XML, con le
[specifiche SII v5.1](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
§6 punto 10 e §7.1, e le [regole del Portale v4.4](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=30)
§3.1.3, §3.5.1–3.5.3. I corrispettivi a consumo si applicano ai kWh complessivi
una sola volta. Sono già al lordo delle perdite.

| Codici | Calcolo |
|---|---|
| D01 | Dispacciamento TIDE. Si usa `corrdisp` se presente. Altrimenti si ricava da CdispD al netto della media dei tre mesi di capacità. Dal 1° marzo 2027 si usa Cdisp al netto della capacità e di RSTG. |
| D02 | PD della maggior tutela, già comprensivo di capacità MT. |
| D03–D08 | Voci storiche MSD, modulazione eolica, unità essenziali, Terna, capacità produttiva e interrompibilità secondo [SII v4.5](https://siiportale.acquirenteunico.it/documents/11387888/11426823/Specifiche_Tecniche_Trasmissione_Offerte_Mercato_Retail_v4.5.pdf/a8d358af-e7dd-0fc4-4846-8cb2265deb25?t=1752242385272&download=true). |
| D09, D10 | Capacità delle tutele graduali, media dei tre prezzi mensili del trimestre, oppure capacità di maggior tutela. |
| D11, D12 | Reintegrazione salvaguardia oppure tutele graduali. |
| D13 | DispBT in €/anno secondo il tipo di cliente. |
| D14, D15 | CdispD da aprile 2026 a febbraio 2027, poi Cdisp. Comprendono TIDE e capacità. Per Cdisp si sottrae RSTG se il cliente domestico si identifica come vulnerabile. |
| D99 | Importo in €/kWh presente in `VALORE_DISP`, anche se pari a zero. Il nome e la descrizione sono quelli del venditore. |
| R01, R02 | PCV in €/anno distinta per tipo di cliente e PPE in €/kWh, anche negativa. |

Quando sono proposte entrambe le alternative per capacità o reintegrazione,
scegli quella prevista per la fornitura. Se D99 compare con altre voci
variabili, il modulo propone **Si aggiunge alle altre voci**. Se il contratto
indica un importo complessivo, scegli **Copre tutto il dispacciamento a consumo**.
DispBT, PCV e PPE restano separati. La stessa scelta vale per entrambe le versioni.
Le voci comprese in un corrispettivo aggregato non si sommano due volte.
Se mancano parametri o ci sono codici incompatibili, controlla le esclusioni.

Per provare una coppia di offerte **Altri usi** del 25 dicembre 2026, usa
1.200, 900 e 900 kWh, 6 kW, indice manuale 0,10 €/kWh, D99 aggiuntivo e
nessuno sconto. CHIARA POWER BUS ha D99 di 0,017783 €/kWh e la stima arriva a
822,303 €. EASY POWER BUS ha D99 di 0,013511 €/kWh e arriva a 813,987 €.
La differenza prima dell’arrotondamento è 8,316 €.

### Quote fisse da verificare

Se l’unica quota fissa positiva di commercializzazione risulta opzionale,
ometterla può far sembrare conveniente un’offerta. La simulazione chiede
quindi una scelta esplicita per ogni quota interessata. Leggi le
**Descrizioni del venditore** e verifica le condizioni economiche della
versione selezionata prima di scegliere.

| Scelta | Effetto sul primo anno |
|---|---|
| Da verificare | Se il resto è calcolabile, mostra due ipotesi e lascia l’offerta fuori classifica. |
| Includi | Applica l’importo della quota una volta, anche a consumi zero. |
| Escludi | Calcola la spesa senza la quota. |

Con più quote in sospeso, la prima ipotesi le esclude tutte e la seconda
le include tutte. Le scelte già confermate restano uguali. Per esempio,
con 3.000 kWh a 0,10 €/kWh e una quota da 96 €/anno le due ipotesi valgono
300 € e 396 € prima di eventuali altre voci. Nessuna delle due determina
un risparmio fino alla conferma.

- Nel **Comparatore** le scelte valgono per la singola versione. Se è in
  sospeso il contratto attuale da catalogo, restano visibili le alternative
  in classifica. Il risparmio si calcola solo dopo la verifica. Entrambe
  le ipotesi del contratto attuale escludono bonus e costi una tantum.
- In **Offerte** e **Variazioni offerte** la scelta precede il riepilogo
  definitivo. Nel confronto vale per entrambe le edizioni. Si controllano
  separatamente le voci confrontabili di ciascuna edizione. Una rinomina
  univoca mostra entrambi i nomi. Le voci senza corrispondenza o con più
  abbinamenti possibili restano segnalate tra le esclusioni.

La verifica è una precauzione del simulatore per le edizioni di dicembre
2026. Si applica alle `ComponenteImpresa` con `TIPOLOGIA=02`, `MACROAREA=01`
e `UNITA_MISURA=01` (€/anno) quando l’importo applicabile è positivo e manca
una quota standard positiva (`TIPOLOGIA=01`) della stessa macroarea e unità.
Si considerano gli scaglioni e i periodi del profilo. Se esiste già una
quota standard positiva, le opzioni aggiuntive mantengono il comportamento
ordinario. Nome e descrizione non stabiliscono se la quota sia dovuta.

I codici seguono le [specifiche SII v5.1](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
del 23 dicembre 2026, §7.1 pp. 58–59, e gli XSD v5.0 del tracciato in vigore
dal 1° aprile 2026. Per la commercializzazione le
[regole del Portale v4.4](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=29)
del 23 dicembre 2026, §3.5.2, riportano anche l’unità `05` per importi fissi.
Qui prevale l’unità dichiarata nel tracciato SII. Gli importi `05` in euro
restano una tantum e non attivano questa verifica.

### Componenti e sconti da verificare

Per le edizioni di dicembre 2026 la verifica usa le [specifiche SII v5.1](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
del 23 dicembre, §7.1 pp. 58–62, e gli XSD v5.0 del tracciato in vigore
dal 1° aprile 2026. Per le voci di vendita e gli sconti valgono le
[regole del Portale v4.4](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=29)
del 23 dicembre, §§3.5.2–3.5.7. Le conferme e le soglie seguenti sono
precauzioni del simulatore per il profilo scelto.

**Consumo e potenza.** Per ciascuna componente opzionale a consumo
(macroarea 02 o 04) o in €/kW, indica **Includi** o **Escludi**.
L’opzione verde 06 mantiene la sua selezione separata. Il prezzo indicato
può variare per fascia, periodo e scaglione. A 10.000 kWh, una voce di
0,0022 €/kWh incide per 22 € prima delle imposte. A 6 kW, una quota da
15 €/kW vale 90 € anche con consumi nulli. Per vedere questa ipotesi servono
i kW. Se escludi la quota, i kW servono solo per gli altri vincoli e costi.

Se tutti i prezzi energia 04 sono opzionali, includine almeno uno. In
assenza della macroarea 04, se tutte le voci a consumo utilizzabili sono
opzionali, selezionane almeno una. Questo evita di stimare il solo indice
o canone. Le altre opzioni senza effetto economico sul profilo lasciano
proseguire il calcolo.

**Sconti.** Prima si controllano i requisiti, compresi quelli personalizzati.
Poi si verifica separatamente se lo sconto in €/kWh è già compreso nel
prezzo pubblicato. La stessa precauzione vale per più sconti fissi
applicabili con nomi diversi ma identici per importo, unità, periodo e
trattamento IVA. Due sconti di pari nome nella stessa versione restano
esclusi per ambiguità.

- Scegli **Già incluso o non cumulabile** per lasciare il prezzo invariato.
- Scegli **Sottrai in aggiunta** solo se le condizioni del venditore
  confermano una riduzione ulteriore. La scelta da sola non attribuisce
  il diritto allo sconto.
- Con uno spread XML di 0,0099 €/kWh e uno sconto di 0,0022 €/kWh,
  la prima scelta conserva 0,0099 e la seconda porta a 0,0077 €/kWh.
  L’XML da solo non consente di stabilire quale ipotesi sia corretta.

Con **Da verificare** le due anteprime escludono o includono insieme le
sole voci in sospeso. Non rappresentano necessariamente il minimo e il
massimo, perché uno sconto può compensare un costo. Il PUN si conta una
volta per fascia. Le scelte restano nel modulo della singola versione.
Nel confronto tra edizioni una rinomina univoca di una quota conserva
la stessa scelta. Sconti con requisiti, prezzi o periodi diversi hanno
conferme distinte. La data accanto alla scelta indica l’edizione interessata.
Per il contratto attuale da catalogo si verificano le
quote ricorrenti e si escludono gli sconti e i costi una tantum.

### Controlli di plausibilità economica

La scheda e il confronto mantengono gli importi originali e mostrano
**Da verificare**. Il comparatore sospende la classifica per la singola
offerta coinvolta. Un problema sul riferimento, anche manuale, sospende
i risparmi e lascia consultabili le altre offerte.

| Segnale | Quando viene mostrato |
|---|---|
| Prezzo unitario insolito | In valore assoluto, almeno 1 €/kWh, 200 €/kW o 1.000 € annui o una tantum. Per la potenza si segnalano anche gli importi diversi da zero con valore assoluto inferiore a 0,10 €/kW. |
| Unità sospetta | Una voce una tantum in macroarea 05 ha un’unità diversa da 05 (€). Le combinazioni non supportate, come una quota annua in macroarea 02, restano escluse. |
| Possibile sovrapposizione | Due voci impresa applicate nella stessa macroarea, fascia e unità hanno lo stesso prezzo effettivo non nullo. Occorre controllare che siano davvero cumulative. |
| Totale sospetto | Totale negativo oppure vendita e dispacciamento almeno pari a 1.000 € + 200 € per kW + 1 € per kWh. Senza indice, la modalità **Solo variazioni** controlla solo le singole voci. |

I controlli esaminano i prezzi che incidono sul calcolo, inclusi quelli di
un solo mese o scaglione prima della media. Un’opzione verde a 10 €/kWh
aggiungerebbe 100.000 € su 10.000 kWh. Attivandola compare l’avviso e
l’offerta esce dalla classifica. Disattivandola il prezzo non incide.
Le soglie interne possono segnalare anche contratti legittimi. Il sistema
non converte gli importi né elimina le voci sulla base del testo libero.

### Potenza, sconti e prezzi a scaglioni

I due moduli usano i dati della versione conservata in MySQL. Anche le
edizioni precedenti funzionano senza ripetere gli import. Le unità e i
periodi seguono le [regole del Portale Offerte](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=28).

**Componenti e opzioni.** Apri **Descrizioni del venditore** per leggere
i testi originali di prezzi e sconti anche se la stima è bloccata. La voce
`TIPOLOGIA` della componente vale `01` per lo standard e `02` per un’opzione.
La selezione delle opzioni è inizialmente vuota e vale anche nel confronto.

| Macroarea | Trattamento delle voci supportate |
|---|---|
| 01 | Commercializzazione in quota fissa |
| 02 | Commercializzazione a consumo |
| 04 | Quota energia |
| 05 | Una tantum |
| 06 | Energia verde. La parte standard è inclusa, le voci opzionali si attivano insieme con **Energia verde opzionale**. |

L’unità determina il calcolo. I codici `01`, `02`, `03` e `05` indicano
rispettivamente €/anno, €/kW, €/kWh ed euro. Se tutte le voci a consumo sono
opzionali devi sceglierne almeno una per stimare la spesa. La sola opzione
verde non basta. Una quota potenza opzionale richiede i kW per includerla
o per vedere le due ipotesi.
Se tutte le voci a consumo utilizzabili sono in macroarea 02, compare un avviso.
La stima le include e invita a verificare se coprono il prezzo dell’energia.

**Potenza impegnata.** Inserisci il valore in kW indicato in bolletta,
ad esempio `4,5`. Il campo è obbligatorio per una quota in €/kW o un
limite di potenza dichiarato. Una quota annua di 18 €/kW su 4,5 kW vale
**81 €**, anche a consumi zero. Con la sola soglia di accesso, la potenza
serve a verificare la compatibilità. Gli estremi positivi
`POTENZA_MIN` e `POTENZA_MAX` sono inclusi. Lo stesso controllo vale per
la somma dei kWh delle tre fasce rispetto a `CONSUMO_MIN` e `CONSUMO_MAX`.
Se un valore è esterno ai limiti il simulatore indica l’edizione interessata
e lascia visibile la stima. Conta solo ciò che è dichiarato nei campi XML.
Se un limite compare soltanto nel nome commerciale, occorre verificarlo
nelle condizioni del venditore.

**Primi dodici mesi.** Il riepilogo separa le quote annue, la quota potenza,
i costi una tantum e gli sconti applicati. Quando sono presenti incentivi o
costi una tantum mostra anche l’importo prima di queste voci. Per esempio,
450 € di energia, 96 € di quota fissa e 81 € di potenza danno 627 €.
Con un costo di attivazione di 20 € e uno sconto di 6 € il totale diventa
**641 €**. Le condizioni di rinnovo possono cambiare.

- Si considerano i prezzi strutturati degli sconti in ingresso o entro dodici
  mesi (`VALIDITA` 01 o 02). Per `IVA_SCONTO` 01 sono gestiti importi fissi
  in euro o €/anno e riduzioni in €/kWh sull’intero consumo o su F1, F2, F3
  (codici 11, 12, 13). Per `IVA_SCONTO` 02 si sottraggono gli sconti fissi
  in euro o €/anno dopo il calcolo dell’IVA, solo nella bolletta domestica.
  Le righe di sconto hanno segno negativo.
- La [regola ufficiale sugli sconti](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=32) include gli sconti incondizionati nel primo anno. Qui puoi attivare anche quelli condizionati per simulare il tuo caso.

| `CONDIZIONE_APPLICAZIONE` | Requisiti nella simulazione |
|---|---|
| 00 | Requisito sempre soddisfatto. Resta la verifica della cumulabilità quando prevista |
| 01 | Fatturazione elettronica |
| 02 | Gestione online |
| 03 | Fatturazione elettronica e domiciliazione bancaria, entrambe selezionate |
| 99 | Leggi il requisito originale e conferma il singolo sconto che ti spetta |

Per `99`, se il requisito cambia tra le edizioni, le conferme sono distinte.
Una conferma vale solo per il nome e il requisito mostrati. L’importo proviene
sempre dai prezzi XML. La simulazione non interpreta un tetto o una formula
scritti nel testo. Verifica le condizioni contrattuali prima di confermare.
Restano esclusi gli sconti con requisito `99` mancante, percentuali, codici
sconosciuti o strutture di prezzo non gestite.

**Scaglioni.** Per le tariffe a consumo si applica ciascun prezzo ai soli
kWh dello scaglione, ripartiti proporzionalmente fra le fasce. Per esempio,
su 3.000 kWh, i primi 2.200 a 0,018 € e gli altri 800 a 0,023 € costano
**58 €**. Il secondo scaglione parte appena si superano i 2.200 kWh,
anche per le frazioni. Per una quota fissa a soglie si seleziona una sola
quota in base al consumo annuo complessivo.

**Validità dei prezzi.** Si ipotizzano consumi uniformi nei dodici mesi.
`DURATA` indica i primi mesi di fornitura e `MESE_VALIDITA` un mese solare.
Per `VALIDO_FINO` il modulo chiede il mese di attivazione, proponendo il mese
corrente in Italia. Il mese di scadenza è compreso. La data di attivazione
è indipendente dal periodo scelto per il PUN e dalle date dei cataloghi.

La griglia mostra il prezzo medio applicato per fascia quando sono presenti
scaglioni o periodi. Il prezzo senza limiti copre soltanto i consumi o i mesi
residui. Se manca questo prezzo di riserva, se le soglie si sovrappongono
o se i periodi sono incompatibili, la componente è esclusa.

### Esempio con AGN PIVA FIX

Confrontando le edizioni del 18 e del 25 dicembre 2026 per il codice
`001488ESFFL01XXAGNEAUPIVAFIXQT04`, il profilo di esempio di 4.000 kWh in F1,
3.000 in F2 e 3.000 in F3 porta la componente energia da 1.740,640 € a 1.914,704 €
(+10,00%). La quota fissa di 216 € e CdispD di 167,76 € restano invariati.
La stima passa da 2.124,40 € a 2.298,46 €. La differenza è **+174,06 € all’anno** (+8,19%),
in media **+14,51 € al mese**.

### Offerte indicizzate

Per un’offerta legata al PUN o a un altro indice, il confronto applica lo stesso
valore dell’indice e gli stessi consumi a entrambe le versioni. La parte comune
si annulla nella sottrazione. Per ogni fascia, il simulatore moltiplica la
differenza tra i due spread in €/kWh per i kWh annui. Al risultato aggiunge
le variazioni delle altre voci confrontabili, inclusi potenza e sconti.

Con lo [storico PUN](#storico-pun) disponibile, scegli la modalità di calcolo.
Le prime quattro modalità valgono anche per la singola offerta.

| Modalità | Valore applicato a entrambe le versioni |
|---|---|
| Ultimi 12 mesi | Media dei dodici mesi consecutivi fino all'ultimo pubblicato. Predefinita quando il periodo è completo. |
| Ultimo mese | Ultimo PUN mensile importato. Predefinita se non ci sono dodici mesi consecutivi. |
| Periodo personalizzato | Media dei mesi tra i due estremi inclusi. Un solo mese è valido. Un intervallo invertito o incompleto è rifiutato. |
| Valore manuale | Valore annuo ipotizzato per il PUN o per l'indice previsto dal contratto. |
| Solo variazioni | Disponibile solo in **Variazioni offerte**. Mostra le differenze delle voci del venditore in euro, senza totali o percentuali. |

Per `IDX_PREZZO_ENERGIA` valgono le codifiche del SII (§7.1, pp. 53–54).

| Codice | Indice e frequenza di aggiornamento in fattura |
|---|---|
| 01 | PUN Index GME trimestrale |
| 08 | PUN Index GME bimestrale |
| 12 | PUN Index GME mensile |
| 05 | PE, senza storico PUN |
| 99 | Altro indice descritto in `ALTRO`, senza storico PUN |

Le tre periodicità del PUN usano gli stessi scenari mensili dello storico
con coefficiente assente o pari a 1. La scheda e il confronto mostrano
`ALTRO` quando presente. Per gli altri indici, senza il permesso dello storico
o prima del primo import, resta il campo **PUN / indice (€/kWh)**.
È obbligatorio per la singola offerta. Nel confronto puoi lasciarlo vuoto
per vedere le sole variazioni.

La media aritmetica attribuisce lo stesso peso a ciascun mese. Gli importi
sono calcolati moltiplicando la frazione per i kWh prima dell'arrotondamento.
Il periodo del PUN è indipendente dalle date delle due edizioni. Il risultato
resta una stima su dodici mesi anche quando si sceglie un solo mese di prezzi.
La griglia separa il costo dell'indice dallo spread e dalle quote fisse.

Per il valore manuale usa una cifra intera da 0 a 9 e fino a 12 decimali, con virgola o punto.
Se la quotazione è in €/MWh, dividila per 1.000 (100 €/MWh = 0,100 €/kWh).
Inserendo `0` simuli esplicitamente un indice a zero. Il valore resta costante
per tutte le fasce e per tutto l’anno, anche in presenza di prezzi orari.
Per i codici PUN `01`, `08` e `12` inserisci il prezzo di mercato prima
delle perdite. Secondo le [regole del Portale v4.4 del 23 dicembre 2026](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=27)
§3.5.1, la quota variabile è `PUN × (1 + lambda) + spread`. Il fattore
pubblicato nell’edizione si applica al solo PUN, storico o manuale, anche
per il contratto attuale. Prezzi fissi, spread, corrispettivi di dispacciamento
e indici manuali `05` e `99` rimangono agli importi indicati. Lo storico
conserva le quotazioni originali. Una media storica rappresenta uno scenario
costante e può differire dalle previsioni trimestrali del Portale.

Se manca `lambda`, lo storico è ancora consultabile. La stima che usa il PUN
mostra il valore senza perdite e segnala il dato mancante. L’offerta rimane
fuori classifica e un contratto attuale al PUN sospende il calcolo dei risparmi.
Si possono ancora confrontare le variazioni di spread a parità di indice.

Il calcolo usa i dati strutturati degli XML già importati.

- Entrambe le versioni devono avere `TIPO_OFFERTA = 02` e un solo
  `RiferimentiPrezzoEnergia`. Devono coincidere `IDX_PREZZO_ENERGIA`,
  il coefficiente e le regole di `TipoPrezzo` incluse le fasce. Solo con il
  codice generico `99` è necessario che `ALTRO` identifichi lo stesso indice.
  Un coefficiente presente in una sola versione blocca il calcolo. Con un
  coefficiente diverso da 1 e identico nelle due versioni sono disponibili
  solo le differenze in euro. Restano esclusi indici multipli o differenziati
  per fascia e offerte miste.
- La regola del Portale descrive lo spread come `SPREAD` in macroarea 04 con
  unità 03. Per includere anche le denominazioni commerciali, la simulazione
  somma i corrispettivi a consumo strutturati del venditore (macroaree 02,
  04 e 06) e applica l’indice una sola volta per fascia. Non deduce una
  formula dal nome. Ogni voce deve avere prezzi e fasce coerenti.
- Si possono indicare esplicitamente prezzi pari a zero. Se manca una voce
  a consumo utilizzabile, il solo canone e le opzioni verdi non consentono
  una stima. Le voci escluse sono segnalate. Il valore manuale e le sole
  variazioni funzionano anche senza storico PUN.

Ipotizziamo un consumo annuo di 3.000 kWh. Uno spread che passa da 0,0088 a
0,0118 €/kWh comporta 9 € in più. Una quota annua che passa da 96 a 108 €
aggiunge altri 12 €. L’impatto è **+21 € all’anno**, in media **+1,75 € al mese**.
Con un PUN di **0,100 €/kWh** e `lambda` pari a **0,10**, il PUN applicato
è 0,110 €/kWh.

| Voce annua | Prima | Dopo | Differenza |
|---|---:|---:|---:|
| PUN con perdite su 3.000 kWh | 330,00 € | 330,00 € | 0,00 € |
| Spread | 26,40 € | 35,40 € | +9,00 € |
| Quota fissa | 96,00 € | 108,00 € | +12,00 € |
| **Totale delle voci incluse** | **452,40 €** | **473,40 €** | **+21,00 € (+4,64%)** |

## Come interpretare lo storico

| Tabella | Informazione conservata |
|---|---|
| `energy_catalog` | Data dell'edizione, nome del file e impronta SHA-256 |
| `energy_offer` | Una anagrafica per venditore e `COD_OFFERTA`, con gli zeri iniziali |
| `energy_offer_version` | Venditore (partita IVA), nome, tipo cliente e offerta, validità commerciale, impronta e XML della singola offerta |
| `energy_offer_price` | Componenti e sconti della versione, importi decimali, unità, fasce e scaglioni |
| `energy_market_price` | Indice, mese, prezzo in €/kWh e log dell'ultima modifica |
| `energy_tariff` | Edizione, parametro elettrico, valore, fonte e log dell’ultima modifica |
| `energy_municipality` | Codice e nome del comune, provincia, sigla, regione, stato attivo e log dell’ultima modifica |
| `energy_locality` | Codice e nome della località, comune di appartenenza, stato attivo e log dell’ultima modifica |
| `energy_import_log` | Tipo di importazione, orari, esito, file, impronta, contatori e messaggio |
| `energy_import_price_change` | Mese PUN o edizione tariffaria, parametro, valori e fonti della variazione per log |
| `energy_import_municipality_change` | Codice ISTAT, operazione e anagrafica prima e dopo la variazione per log |
| `energy_import_locality_change` | Codice località ISTAT, operazione e denominazione prima e dopo la variazione per log |

Una versione compare a partire da `from_catalog_id` e fino **escluso**
`until_catalog_id`. Un valore finale nullo indica che la versione è ancora
presente nell'ultimo catalogo. La validità commerciale indicata dal fornitore
ha campi separati (`valid_from` e `valid_to`).

L'importatore confronta i campi dell'intera offerta, incluse le condizioni
commerciali. Ignora prefissi XML, attributi, spazi esterni e ordine degli
elementi fratelli. Conserva le ripetizioni, la gerarchia e i valori testuali.
Una variazione testuale può quindi creare una versione anche a parità di importo.
I dati di dettaglio come i periodi di applicazione restano nell'XML della versione.

Un codice invariato mantiene la propria versione. Una modifica chiude quella
precedente e ne apre una nuova. Un'assenza chiude la versione senza eliminare
l'anagrafica. Se il codice ricompare, apre una nuova versione anche con le stesse
condizioni. Le differenze tra due date si possono ricavare dallo storico.

## Esiti e recupero

Ogni tentativo lascia una riga di log per edizione elaborata. Anche la verifica
senza aggiornamenti produce una riga. L'esecuzione termina con codice 0 per
`imported` o `skipped`, con codice 1 in caso di import fallito.

```sql
SELECT started_at, finished_at, import_type, file_name, status, read_count, new_count,
       changed_count, unchanged_count, removed_count, returned_count, message
FROM energy_import_log
ORDER BY id DESC
LIMIT 10;
```

- Un blocco MySQL impedisce due importazioni simultanee sullo stesso database.
- Ogni edizione ha una transazione. Un errore conserva i cataloghi già acquisiti,
  annulla le scritture dell'edizione corrente e interrompe il recupero. Il log
  mantiene il numero di record letti e azzera i conteggi delle modifiche annullate.
- Una data già registrata con lo stesso hash viene saltata. Se un file locale
  ha la stessa data ma contenuto diverso, il comando segnala il conflitto.
  Due date diverse possono avere file identici.
- Il lettore rifiuta XML troncati, DTD, struttura o namespace inattesi, cataloghi
  vuoti, codici mancanti o duplicati per lo stesso venditore e valori non rappresentabili.
- Se manca più del **25%** delle offerte dell’edizione adiacente l’import si ferma,
  salvo che tutte le assenze siano spiegate dalle date commerciali. Nell’import
  giornaliero devono essere tutte scadute prima della nuova edizione. A ritroso
  devono iniziare tutte dopo la data da recuperare. L’assenza dall’XML determina
  sempre la chiusura. È una precauzione contro i file parziali. Non è possibile garantire la completezza
  di un XML ben formato basandosi sul solo numero di offerte.

Dopo aver verificato la completezza con la fonte, si può indicare il numero di
offerte atteso per un singolo file locale. Per esempio, per un catalogo verificato
di 3.647 offerte si usa il seguente comando.

```bash
docker compose exec -T app ./yii energy:import --expected-count=3647 runtime/PO_Offerte_E_MLIBERO_20261225.xml
```

Un conteggio diverso blocca l'import anche in presenza dell'opzione.
Gli altri controlli restano attivi.

## Verifiche

`make test` avvia MySQL in uno stack isolato, applica le migrazioni ed esegue
i test con cataloghi sintetici, senza richieste al portale. Per eseguire solo
le verifiche del lettore e quelle sulla persistenza usa i comandi seguenti.

```bash
make test Unit EnergyCatalogTest
make test Unit EnergyPunTest
make test Unit EnergyTariffTest
make test Unit EnergyPriceReviewTest
make test Unit EnergyImportSqlTest
```

Per verificare la classificazione, le fasce e la precisione degli importi
esegui `make test Unit EnergyInspectionTest`. Per il profilo di consumo e i
calcoli esegui `make test Unit EnergyOfferSimulationTest` per la singola
offerta e `make test Unit EnergySimulationTest` per il confronto. Per le griglie, i filtri,
il modulo di simulazione e i permessi esegui
`make test Unit EnergyConsultationTest` e `make test Functional EnergyConsultationCest`.
Le prove funzionali usano ruoli e dati temporanei in transazione.

Per eseguire il gruppo di test MySQL della CI usa `make test -- -g database --no-colors`.
Ogni test MySQL di Energy annulla la transazione e chiude le connessioni che ha aperto,
compresa l’eventuale seconda connessione per le prove di concorrenza.
Il solo rollback lascia aperta la sessione MySQL.
