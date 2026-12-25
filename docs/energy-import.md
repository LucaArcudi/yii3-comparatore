# Energy · Importazione delle offerte luce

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

Non è installato alcun cron. Per la futura esecuzione giornaliera basta
richiamare il comando senza argomenti.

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
