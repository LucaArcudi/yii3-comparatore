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

**Scegli da quale edizione iniziare prima del primo import.** Senza argomenti
il comando parte dall'ultima edizione disponibile. In seguito consulta il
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
precedente all'ultima acquisita non può essere inserita retroattivamente.

Per l'esecuzione giornaliera il cron dell'host richiama il comando senza
argomenti. Il progetto lascia la pianificazione all'host. Su un VPS con fuso
`Europe/Berlin` o `Europe/Rome` la pianificazione `15 7 * * *` segue le 07:15
italiane anche al cambio d'ora.

## Consultazione

Dal menu **Energy** puoi consultare i dati già importati in MySQL. Le pagine
sono di sola lettura. L’importazione resta affidata al comando `energy:import`.

MySQL conserva in UTC gli orari di importazione. Per un avvio alle 07:15
italiane troverai `06:15` in inverno e `05:15` in estate. I cataloghi e i log
mostrano le 07:15 in entrambi i casi. Il filtro **Data esecuzione** cerca nel giorno
italiano. Edizioni e orari di validità commerciale restano quelli della fonte.

| Griglia | Percorso | Gruppo permessi |
|---|---|---|
| Cataloghi | `/energy/catalog` | `ENERGY_CATALOG` |
| Offerte | `/energy/offer` | `ENERGY_OFFER` |
| Confronto offerte | `/energy/inspection` | `ENERGY_INSPECTION` |
| Log importazioni | `/energy/import-log` | `ENERGY_IMPORT_LOG` |

La migrazione `M202612260001EnergyPermissions` assegna ad `ADMIN` i sei permessi
di cataloghi, offerte e log. `M202612260002EnergyInspectionPermissions` aggiunge
`ENERGY_INSPECTION_ACCESS` e `ENERGY_INSPECTION_VIEW_ALL` allo stesso ruolo.
Per abilitare un altro ruolo, assegna il permesso con suffisso `_ACCESS` per
il menu e la griglia. Per aprire il dettaglio serve anche `_VIEW_ALL`.
Per esempio, per consultare i prezzi servono `ENERGY_OFFER_ACCESS` e
`ENERGY_OFFER_VIEW_ALL`. I collegamenti tra sezioni rispettano i permessi
della destinazione.

1. In **Cataloghi** apri un’edizione e scegli **Vedi offerte**. La griglia
   include anche le offerte rimaste invariate da edizioni precedenti.
2. Entrando direttamente in **Offerte** trovi le offerte presenti nell’ultima
   edizione. In **Filtri** puoi scegliere un’altra edizione, tutti i codici
   oppure solo quelli usciti. Queste ultime due opzioni mostrano una riga per
   codice con l’ultima versione osservata. Puoi anche cercare per codice,
   nome, partita IVA del venditore, tipo cliente e tipo di prezzo.
3. Usa **Valida il** per filtrare le offerte le cui condizioni commerciali
   sono valide per almeno una parte della giornata. La data di edizione
   seleziona invece il catalogo in cui cercare.
4. Apri l’offerta per consultare canali di attivazione, pagamenti, validità,
   prezzi per fascia, scaglioni e sconti. In **Storico versioni** seleziona
   una riga per vedere i dati di quella versione. **Indietro** riapre la
   griglia con filtri, ordinamento e pagina di partenza.
5. In **Log importazioni** filtra per data di esecuzione, nome file o esito.
   Il dettaglio riporta i contatori, il messaggio e, quando disponibile, il
   collegamento al catalogo. I tentativi saltati restano nel log.

## Confronto offerte

Apri **Energy → Confronto offerte**. La pagina propone le ultime due edizioni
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
| Modificate | Somma di **Da verificare** e **Solo date**. Ogni codice conta una volta. |
| Nuove | Presenti solo nella seconda edizione e mai osservate prima della prima data scelta. |
| Rientrate | Presenti solo nella seconda edizione, con almeno un’osservazione precedente alla prima data. |
| Uscite | Presenti solo nella prima edizione. |
| Invariate | Stesso contenuto nelle due edizioni, anche in caso di un’uscita intermedia. |

Il confronto associa le offerte per `COD_OFFERTA`. Due codici distinti con lo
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

## Simulazione economica

Nel dettaglio di **Confronto offerte**, se lo stesso codice compare in entrambe
le edizioni, puoi stimare quanto spenderesti in un anno applicando le due
versioni allo stesso profilo. Le date selezionano le condizioni da simulare.
La distanza tra i cataloghi non cambia il periodo di calcolo.

Inserisci i kWh annui in F1, F2 e F3 e premi **Calcola impatto**. I tre valori
di esempio sono modificabili. Compila tutte le fasce, anche quelle a zero.
Usa fino a 9 cifre intere e 3 decimali, con virgola o punto e senza separatori
delle migliaia. Il modulo invia i dati in POST. Il profilo e il risultato
restano fuori dall’URL e non vengono salvati. Il dettaglio mantiene i permessi
`ENERGY_INSPECTION_ACCESS` e `ENERGY_INSPECTION_VIEW_ALL`.

La simulazione usa i frammenti XML delle due versioni già importate, incluse
le voci invariate. Richiede prezzi fissi senza riferimenti a indici. Abbina
le componenti per nome, tipologia e macroarea e verifica che le fasce e le
unità coincidano. Ogni prezzo in €/kWh si applica ai consumi indicati in tabella.

| Tipo di prezzo | Fasce XML | Consumo applicato |
|---|---|---|
| Monorario (`01`) | `01` | F1 + F2 + F3 |
| Biorario (`91`) | `01`, `91` | F1, poi F2 + F3 |
| Triorario (`03`) | `01`, `02`, `03` | F1, F2, F3 separatamente |

Una quota in €/anno senza fasce si somma una sola volta, anche con consumi
nulli. La griglia mostra il dettaglio per componente e fascia. Il calcolo usa
decimali esatti con `brick/math` e arrotonda ai centesimi solo nel riepilogo.
La differenza annua è il secondo costo meno il primo. La media mensile divide
questa differenza per 12. La variazione percentuale usa come base il primo
costo e mostra un trattino se la base è zero.

- **Calcolabile** indica che le componenti previste dalla simulazione sono
  confrontabili. La stima esclude imposte, costi di rete e altri oneri di bolletta.
- **Parzialmente calcolabile** mostra il subtotale delle voci confrontabili
  e spiega le esclusioni. Per esempio, un canone invariato può dare una
  differenza nulla anche quando cambia un prezzo a scaglioni escluso.
- **Non calcolabile** indica che mancano voci confrontabili o che almeno una
  versione dipende da un indice o ha un prezzo diverso dal fisso. In questo
  caso il dettaglio mostra il motivo senza produrre importi.

Restano fuori dal calcolo sconti, scaglioni, intervalli di prezzo con limiti
temporali, fasce peak/off-peak, quote legate alla potenza, dispacciamento,
componenti regolate e voci ambigue o presenti in una sola versione.

### Esempio con AGN PIVA FIX

Confrontando le edizioni del 18 e del 25 dicembre 2026 per il codice
`001488ESFFL01XXAGNEAUPIVAFIXQT04`, il profilo di esempio di 4.000 kWh in F1,
3.000 in F2 e 3.000 in F3 porta le voci a consumo da 1.740,640 € a 1.914,704 €
(+10,00%). Con la quota fissa invariata di 216 € annui, la stima passa da
1.956,64 € a 2.130,70 €. La differenza è **+174,06 € all’anno** (+8,90%),
in media **+14,51 € al mese**.

## Come interpretare lo storico

| Tabella | Informazione conservata |
|---|---|
| `energy_catalog` | Data dell'edizione, nome del file e impronta SHA-256 |
| `energy_offer` | Una anagrafica per `COD_OFFERTA`, con gli zeri iniziali |
| `energy_offer_version` | Venditore (partita IVA), nome, tipo cliente e offerta, validità commerciale, impronta e XML della singola offerta |
| `energy_offer_price` | Componenti e sconti della versione, importi decimali, unità, fasce e scaglioni |
| `energy_import_log` | Tentativo, orari, esito, file, impronta, contatori e messaggio |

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
SELECT started_at, finished_at, file_name, status, read_count, new_count,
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
  vuoti, codici mancanti o duplicati e valori non rappresentabili.
- Se manca più del **25%** dei codici dell'edizione precedente, l'import si ferma.
  È una precauzione contro i file parziali. Non è possibile garantire la completezza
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
le verifiche del lettore e quelle sulla persistenza usa i due comandi seguenti.

```bash
make test Unit EnergyCatalogTest
make test Unit EnergyImportSqlTest
```

Per verificare la classificazione, le fasce e la precisione degli importi
esegui `make test Unit EnergyInspectionTest`. Per il profilo di consumo e i
calcoli esegui `make test Unit EnergySimulationTest`. Per le griglie, i filtri,
il modulo di simulazione e i permessi esegui
`make test Unit EnergyConsultationTest` e `make test Functional EnergyConsultationCest`.
Le prove funzionali usano ruoli e dati temporanei in transazione.
