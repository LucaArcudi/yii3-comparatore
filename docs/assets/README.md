# Provenienza degli asset ArchitectUI

Questa directory conserva i lockfile usati per verificare e ricostruire gli
asset frontend durante la pulizia F-14.

Entrambi derivano da
[`DashboardPack/architectui-html-theme-free`](https://github.com/DashboardPack/architectui-html-theme-free),
tag `v4.5.0`, commit
`06ff61cf4d15c281657122208f37658dd3499215`, e sono stati prodotti fuori da
questo repository con Node.js 24.18.0 e npm 11.16.0.

- `architectui-4.5.0-package-lock-control.json` descrive le dipendenze esatte
  della build upstream non modificata usata per il confronto di controllo.
  SHA-256:
  `caec63e8ce4504b90164b1a0a79bf6e081ec991ec76b09e2f489a8f00b7ee085`.
- `architectui-4.5.0-package-lock-cleanup.json` descrive le dipendenze esatte
  della build finale dopo le esclusioni approvate. SHA-256:
  `fc092cd574d3d9a2edd378836d7002f5385f653f6414fa9370d2c89a2babfe53`.
  Il manifest finale non dichiara `pe7-icon` né `wnumb`: entrambe sono
  assenti anche dagli artefatti distribuiti.

I file hanno nomi documentali intenzionalmente diversi da `package-lock.json`.
Non introducono npm o una pipeline frontend nel progetto e non sono usati
dall'applicazione né da Composer. La CI li legge in sola lettura: lo scan
Trivy analizza `architectui-4.5.0-package-lock-cleanup.json` come manifest
npm (`file-patterns` in `trivy.yaml`) per la sorveglianza CVE delle
dipendenze runtime del bundle. Servono come prova di provenienza,
riproducibilità e supporto al censimento delle licenze; la procedura di
rebuild è in [REBUILD.md](REBUILD.md).

## PDF.js per la home pubblica

Il lettore carica dal sito solo `pdf.min.mjs` e `pdf.worker.min.mjs` della
distribuzione Mozilla `pdfjs-dist` 6.5.438, quando si sceglie un documento.
I due file e la licenza in `public/vendor/pdfjs-6.5.438/` sono copie del
pacchetto npm. Restano separati da ArchitectUI. Il deploy usa le copie
versionate e non richiede Node.js.

Il [lockfile](pdfjs/package-lock.json) include l’integrità SHA-512 del pacchetto.
Il suo SHA-256 è `2e81a48121e60adad34c53ac252639a025df8eccd04bb2f6ed1c2000a5c227aa`.
Per riprodurre le copie dalla root del repository, con Node.js 24 e npm 11,
eseguire i comandi seguenti in una directory temporanea dedicata.

```bash
workdir=$(mktemp -d)
cp docs/assets/pdfjs/package*.json "$workdir/"
npm ci --prefix "$workdir" --ignore-scripts --omit=optional --no-audit --no-fund
pdfjs="$workdir/node_modules/pdfjs-dist"
cmp "$pdfjs/LICENSE" public/vendor/pdfjs-6.5.438/LICENSE
cmp "$pdfjs/build/pdf.min.mjs" public/vendor/pdfjs-6.5.438/pdf.min.mjs
cmp "$pdfjs/build/pdf.worker.min.mjs" public/vendor/pdfjs-6.5.438/pdf.worker.min.mjs
```

In caso di aggiornamento verificare la licenza nel pacchetto, aggiornare i
due manifest, la directory con la versione, i riferimenti in `app.js`, gli
hash e le note di terze parti. Il test [bill.cjs](../../tests/Browser/bill.cjs)
genera documenti fittizi, usa il sito locale e verifica i dati estratti,
le correzioni, gli errori e le richieste di rete. Con la home in ascolto
su `127.0.0.1:8081` si può eseguire dalla root con Docker.

```bash
docker run --rm --network host -v "$PWD/tests/Browser:/tests:ro" \
  -e NODE_PATH=/tmp/node_modules -w /tmp mcr.microsoft.com/playwright:v1.61.1-noble \
  sh -c 'npm install --ignore-scripts --no-audit --no-fund playwright-core@1.61.1 && node /tests/bill.cjs'
```
