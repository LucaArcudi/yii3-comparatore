# Verifica delle simulazioni luce

## Ambito della verifica F5

Edizione del 30 dicembre 2026. La verifica distingue tre domande.

1. Le diverse schermate applicano le stesse regole agli stessi dati?
2. I conti corrispondono alle condizioni economiche dei venditori e ai risultati del Portale?
3. Le singole voci regolamentate sono compatibili con le bollette ricevute?

L’[XML delle offerte](https://www.ilportaleofferte.it/portaleOfferte/resources/opendata/csv/offerteML/2026_12/PO_Offerte_E_MLIBERO_20261230.xml)
ha la stessa impronta SHA-256 del catalogo MySQL
`05168c4f4195792f27e0852284b0d4ab55a87ca346e0c5c6611069afb809e569`.
I confronti usano il codice offerta completo, mantenendo gli zeri iniziali.
Le condizioni economiche e le date di adesione vanno comunque controllate
sulla proposta contrattuale specifica.

### Catalogo locale

Nel catalogo ci sono 1.961 offerte domestiche e 1.697 per altri usi.
In una transazione MySQL di sola lettura sono state provate le due ipotesi
con e senza le voci da confermare, mantenendo almeno un prezzo a consumo
quando richiesto. Per queste prove si sono usati i seguenti profili.

| Profilo | F1, F2, F3 in kWh | Potenza | Attivazione |
|---|---|---|---|
| Domestico non residente | 172, 121, 221 | 3 kW | gennaio 2027 |
| Altri usi | 4.000, 3.000, 3.000 | 6 kW | gennaio 2027 |

Per le indicizzate si è usata come valore di prova la media mensile da
ottobre 2025 a settembre 2026. I 3.622 casi simulabili hanno prodotto
7.244 confronti tra la scheda e la stessa versione su entrambi i lati
del confronto. Totali identici e differenza zero in tutti i casi.
Le 6.263 stime ammesse da `OfferQuote` dopo le scelte hanno restituito
lo stesso importo della scheda. Le altre 36 offerte del catalogo avevano
strutture non simulabili. La coerenza interna da sola non verifica il prezzo.

Per la classifica si è simulato il cambio di fornitore a San Lorenzo (RC),
senza accettare automaticamente le voci opzionali. Per il domestico si
sono assegnati i 514 kWh alla sola F1. La data commerciale di prova è il
30 dicembre alle 12. Il contratto di riferimento ha prezzo fisso di 0,20 €/kWh
e quota mensile di 10 €.

| Profilo | In classifica | Da verificare | Non calcolabili | Escluse per requisiti |
|---|---:|---:|---:|---:|
| Domestico non residente | 1.354 | 354 | 22 | 231 |
| Altri usi | 954 | 496 | 12 | 235 |

## Riscontro con il Portale Offerte

Il 30 dicembre sono state eseguite quattro ricerche nel
[comparatore pubblico](https://www.ilportaleofferte.it/portaleOfferte/it/confronto-tariffe-prezzi-luce-gas.page)
per Firenze, abitazione di residenza, 3 kW e 2.700 kWh annui. Per i prezzi
a fasce la ripartizione è 891, 891 e 918 kWh. Sono stati separati fisso e
variabile, monorario e per fasce. Le quattro ricerche hanno permesso di
abbinare 1.659 codici domestici distinti dell’XML. La prova riguarda il
calcolo economico per i codici comuni, senza certificare la sottoscrivibilità.

| Esito del calcolo locale senza conferme | Fisse | Indicizzate |
|---|---:|---:|
| Stima utilizzabile | 171 | 1.137 |
| Due scenari | 27 | 28 |
| Altre verifiche necessarie | 104 | 175 |
| Struttura non calcolabile | 11 | 6 |

**Prezzo fisso.** Tutte le 171 stime utilizzabili coincidono al centesimo
con il totale lordo pubblicato. Per le 27 offerte con due scenari coincide
il totale con le voci da confermare incluse. Il comparatore chiede ancora
la scelta perché le condizioni dipendono dal contratto.

**Prezzo indicizzato.** Le [regole del Portale v4.4](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=27)
§3.5.1 usano quotazioni previsionali. La simulazione locale usa uno scenario
storico o manuale. Per isolare i costi del venditore si è confrontata la
differenza di prezzo fra offerte della stessa struttura oraria a PUN comune,
usando 0,100 €/kWh prima delle perdite nel calcolo locale. Per ciascuna
struttura si è scelto come riferimento il codice con scarto mediano fra
totale del Portale e totale locale. Il confronto sottrae il rispettivo
riferimento dai due totali e verifica che le differenze coincidano entro
un centesimo. Non misura la precisione della previsione del PUN.

| Fasce XML | Codice di riferimento | Coppie verificate | Entro 0,01 € |
|---|---|---:|---:|
| 01 | `000567ESVML01XX00AEDOFLEXT270314` | 315 | 311 |
| 91 | `026160ESVFL60XX0LTCASAVPLU161226` | 29 | 29 |
| 03 | `014629ESVFL01XXLABRUDVAR2611SAEE` | 790 | 784 |

Restano dieci scostamenti su 1.134 coppie. Nove sono fra 0,24 € e 0,86 €
annui e riguardano XML con periodi o scaglioni. La causa esatta resta da
verificare. Per `003865ESVOL01XXEEVMLDOAU20250114` lo scarto è 18,56 €.
L’XML e il database riportano D14, mentre il dettaglio pubblico espone
il solo dispacciamento di 0,009523 €/kWh. La differenza corrisponde alla
capacità inclusa in D14. Il simulatore segue il codice XML secondo
[§3.5.3 delle regole del Portale](https://www.ilportaleofferte.it/portaleOfferte/resources/cms/documents/b943924c94e11c905fd24042726275d1.pdf#page=30).
Manca una conferma contrattuale che giustifichi una regola diversa.

## Condizioni dei venditori

Le schede pubblicate in dicembre sono state confrontate con i
[parametri del 25 dicembre](https://www.ilportaleofferte.it/portaleOfferte/resources/opendata/csv/parametriML/2026_12/PO_Parametri_Mercato_Libero_E_20261225.csv).
Per Sinergas e Benaco i sedici importi annui al netto delle imposte,
su otto profili ciascuna, coincidono entro un centesimo dopo l’arrotondamento.
La tabella distingue queste stime dai totali lordi calcolati con i
[parametri del 30 dicembre](https://www.ilportaleofferte.it/portaleOfferte/resources/opendata/csv/parametriML/2026_12/PO_Parametri_Mercato_Libero_E_20261230.csv).

| Offerta e codice | Condizioni verificate | Scheda, 2.700 kWh senza imposte | Portale e simulazione, 2.700 kWh con imposte |
|---|---|---:|---:|
| [Sinergas All Day Web Luce](https://www.sinergas.it/wp-content/uploads/2026/10/SINERGASSpA_P_EE_PlicoEE_ALL-DAY-WEB-LUCE_000753ESFML12XXP0114PB4074261222_202612211001.pdf) · `000753ESFML12XXP0114PB4074261222` | 0,178 €/kWh, 96 €/anno confermati, sconto iniziale di 60 € | 785,38 € | 889,46 € |
| [Benaco Safe Energia](https://benacoenergia.it/wp-content/uploads/2026/06/2026-12-15-Benaco-SAFE-Energia.pdf) · `000607ESFFL02XX20261215SAFEFIXEE` | 0,1705 €/kWh nelle tre fasce, 130 €/anno confermati | 859,13 € | 970,58 € |

Per Sinergas anche il profilo non residente da 900 kWh e 3 kW coincide
con il Portale a 516,80 €. Con 514 kWh annui e la stessa potenza la stima
locale passa da 298,98 € a **404,58 €** confermando il canone. La differenza
è 96 € più IVA. Lo sconto iniziale è già sottratto in entrambi gli scenari.

Per le indicizzate si sono controllate le singole componenti.

- [Nuovenergie Super Luce PUN Verde Domestici](https://www.nuovenergiespa.it/wp-content/uploads/2026/06/NUOVENERGIESPA_P_EE_PlicoEE_SUPER-LUCE-PUN-VERDE-DOMESTICI_000535ESVFL08XXSLUCEGREEN2026041_202612101604.pdf)
  · `000535ESVFL08XXSLUCEGREEN2026041`. Confermando 124 €/anno, con spread
  di 0,0542 €/kWh e senza attivare lo sconto condizionato, il profilo di
  Firenze vale 945,27 € con PUN manuale di 0,100 €/kWh. Il Portale espone
  gli stessi corrispettivi e applica il fattore 1,1 all’indice previsto.
- [AEG X26AEGLUCEAU_S](https://www.aegcoop.it/sites/default/files/documents/CTE_X26AEGLUCEAU_S_0.pdf)
  · `001145ESVFL01XXX26AEGLUCEAUS0000`. La differenza fra 0,0121 €/kWh
  e la riduzione soci di 0,0022 €/kWh dà lo spread di 0,0099 €/kWh
  già indicato nell’XML. Con 10.000 kWh, PUN di 0,100 €/kWh, quota di
  135 €, incentivo di 50 €, sbilanciamento e D01 + D09, la vendita vale
  1.496,71 €. Sottrarre ancora lo sconto toglierebbe altri 22 €. Il test
  richiede di confermare la cumulabilità separatamente dal requisito.

## Cambio di trimestre

Il 30 dicembre l’[archivio ARERA del quarto trimestre](https://www.arera.it/fileadmin/area_operatori/prezzi_e_tariffe/E2026-smt.xlsx)
riporta PPE di −0,010270 €/kWh. Il Portale usa già 0,018190 €/kWh, valore
del trimestre successivo ottenuto sommando PPE1 e PPE2 della
[tabella 4.1 della delibera 542/2026/R/eel](https://www.arera.it/fileadmin/allegati/docs/26/542-2026-R-eel-TABELLE.xlsx).
Per 2.700 kWh lo scarto è 84,53 € IVA inclusa. Riguarda, ad esempio,
`039679ESFML00XXBasePF20240000000` e `039679ESFML00XXCASAFIX1226120000`.

La [verifica delle tariffe](energy-import.md#tariffe-elettriche) segnala
il possibile anticipo in 31 offerte domestiche e 71 per altri usi.
Queste stime rimangono parziali. I prezzi ARERA restano nel proprio
trimestre. Con la PPE esposta dal Portale il test di controllo di BasePF2024
ritrova 1.361,02 €. Questo valore di prova non modifica la tariffa importata.

## Riscontro sulle fatture

La vendita è stata presa dalle fatture. Per controllare le altre voci si
sono riproporzionati i costi annui ai periodi osservati, mantenendo costanti
i parametri. Le celle mostrano **stima / fattura** in euro.

| Profilo | Rete | Oneri | Accisa | IVA | Totale |
|---|---:|---:|---:|---:|---:|
| Residente, 6 kW, 136,2 kWh in 18 giorni | 10,16 / 10,17 | 4,52 / 4,52 | 3,09 / 3,09 | 6,79 / 6,79 | 74,99 / 75,00 |
| Non residente, 3 kW, 143 kWh in due mesi | 17,81 / 17,81 | 20,59 / 20,57 | 3,25 / 3,25 | 8,60 / 8,60 | 94,63 / 94,62 |

La riconciliazione considera a parte la voltura di 23 € e l’arrotondamento
di 0,28 € sulla prima fattura, il bonus di 6,80 € sulla seconda. Le fatture
arrotondano singole righe e includono rettifiche. Questi importi personali
restano fuori dalla stima ricorrente. Il test usa solo valori numerici.

## Come ripetere i controlli

Eseguire `make test` con Docker. [EnergyFieldValidationTest](../tests/Unit/EnergyFieldValidationTest.php)
contiene gli importi di riferimento e ricostruisce i campi XML rilevanti
senza accesso alla rete. Le prove SQL di importazione usano MySQL isolato.
Per aggiornare il campione esterno occorre ripetere le ricerche sul Portale
e verificare la data di pubblicazione dei parametri e il codice completo
prima di confrontare le cifre. Il catalogo pubblico e le quotazioni cambiano.
