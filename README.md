# Market Data Ingestion

Market Data Ingestion è un'applicazione Laravel progettata per acquisire grandi
file CSV contenenti operazioni di mercato e rendere rapidamente consultabili le
statistiche aggregate per strumento. Il caso d'uso di riferimento comprende
file da centinaia di migliaia, o potenzialmente milioni, di righe: per questo
l'import non viene eseguito durante la richiesta HTTP e il file non viene
caricato interamente in memoria.

La pipeline salva il CSV su storage, lo attraversa in streaming e suddivide il
lavoro in chunk elaborati in parallelo da worker Laravel attraverso una coda
Redis. Le righe valide vengono inserite in MySQL, mentre gli scarti vengono
conservati con il relativo dettaglio per poter verificare la qualità dei dati
senza interrompere l'intero import.

Il progetto separa inoltre il percorso di scrittura massiva da quello di
lettura degli analytics. Le statistiche vengono aggiornate incrementalmente in
una tabella di aggregazione e servite tramite API REST con cache applicativa,
così le interrogazioni non devono analizzare ogni volta l'intera tabella dei
trade. Una semplice interfaccia Vue permette infine di provare l'import,
seguirne l'avanzamento e consultare i risultati.

## Indice

- [Stack tecnologico](#stack-tecnologico)
- [Istruzioni d'installazione](#istruzioni-dinstallazione)
- [Architettura generale](#architettura-generale)
- [Comunicazione tra i componenti](#comunicazione-tra-i-componenti)
- [Organizzazione del codice](#organizzazione-del-codice)
- [Database](#database)
- [API REST](#api-rest)
- [Interfaccia web di test](#interfaccia-web-di-test)
- [Ambiente Docker](#ambiente-docker)
- [Verifica manuale](#verifica-manuale)
- [Testing e quality gate](#testing-e-quality-gate)
- [Benchmark minimale](#benchmark-minimale)
- [Ruolo dell'intelligenza artificiale](#ruolo-dellintelligenza-artificiale)
- [Limiti attuali](#limiti-attuali)
- [Miglioramenti futuri](#miglioramenti-futuri)

## Stack tecnologico

| Area | Tecnologia |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, PHP-FPM |
| API | REST JSON, Form Request, route model binding |
| Import | Laravel Jobs e Bus Batch, lettura CSV streaming |
| Database | MySQL 8.4 |
| Queue, cache e sessioni | Redis 8 |
| Web server | Nginx 1.28 |
| Frontend | Vue 3, TypeScript, Vite 8, Tailwind CSS 4 |
| Test backend | Pest 4, PHPUnit, SQLite in memoria |
| Analisi backend | Larastan/PHPStan livello 7, Laravel Pint |
| Analisi frontend | ESLint, Prettier, `vue-tsc` |
| Runtime locale | Docker Compose |

## Istruzioni d'installazione

Questa è la sequenza raccomandata per avviare e verificare il progetto partendo
da un clone pulito. Tutti i comandi devono essere eseguiti dalla root del
repository.

> **Test tramite interfaccia grafica:** dopo aver avviato l'ambiente, il
> progetto può essere provato direttamente dalla dashboard Vue disponibile su
> <http://localhost:8080>. L'interfaccia permette di scaricare un CSV
> dimostrativo, avviarne l'import, seguirne l'avanzamento, consultare le righe
> scartate in modo paginato e interrogare gli analytics tramite filtri
> temporali e raggruppamenti. Le richieste REST descritte più avanti rimangono
> disponibili come modalità alternativa di verifica.

### 1. Prerequisiti

Il percorso ufficialmente verificato usa Docker e richiede sull'host:

- Git;
- Docker Engine oppure Docker Desktop;
- Docker Compose v2, incluso nelle versioni recenti di Docker Desktop;
- porte `8080` e `5173` libere.

PHP, Composer, Node/NPM, MySQL e Redis sono comunque prerequisiti applicativi,
ma nel percorso raccomandato vengono forniti dai container:

| Componente | Versione del progetto | Installazione sull'host |
| --- | --- | --- |
| PHP | 8.4; le dipendenze bloccate richiedono almeno `8.4.1` | Non necessaria con Docker |
| Composer | 2 | Non necessaria con Docker |
| Node.js | 22 | Non necessaria con Docker |
| NPM | incluso nell'immagine Node 22 | Non necessaria con Docker |
| MySQL | 8.4 | Non necessaria con Docker |
| Redis | 8 | Non necessaria con Docker |

Per un'esecuzione completamente nativa, non usata nei quality gate del
progetto, occorre installare localmente gli stessi runtime, le estensioni PHP
richieste da `composer.json`, MySQL e Redis, adattando inoltre `DB_HOST` e
`REDIS_HOST` in `.env`.

Verifica dei prerequisiti Docker:

```bash
git --version
docker --version
docker compose version
```

### 2. Clone e configurazione

```bash
git clone <repository-url>
cd market-data-ingestion
cp .env.example .env
```

Il file `.env.example` è già predisposto per i nomi DNS della rete Compose:
`mysql` per il database e `redis` per queue, cache e sessioni. Le credenziali
incluse sono esclusivamente per l'ambiente locale.

Configurazione database attesa nel percorso Docker:

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret

REDIS_HOST=redis
QUEUE_CONNECTION=redis
```

### 3. Installazione delle dipendenze e avvio dei server

Costruisci e avvia database, Redis, PHP-FPM e Nginx:

```bash
docker compose up -d --build mysql redis app nginx
```

Installa esplicitamente le dipendenze backend e frontend:

```bash
docker compose exec app composer install
docker compose run --rm node npm install --no-audit --no-fund
```

Avvia quindi il server di sviluppo Vite:

```bash
docker compose up -d node
```

Il servizio `node` esegue già `npm install` e `npm run dev -- --host 0.0.0.0`
all'avvio; il comando precedente rende comunque esplicito e ripetibile il
passaggio di installazione prima di avviarlo. Nginx espone Laravel su
<http://localhost:8080>, mentre Vite espone il server frontend su
<http://localhost:5173>. Con Docker non serve eseguire `php artisan serve`.

Le versioni effettive possono essere controllate così:

```bash
docker compose exec app php --version
docker compose exec app composer --version
docker compose exec node node --version
docker compose exec node npm --version
```

### 4. Chiave applicativa e database

```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan migrate:status
```

`migrate --seed` crea lo schema e inserisce i dieci strumenti dimostrativi.
Per ricreare completamente il database di sviluppo si può usare:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> `migrate:fresh` elimina tutte le tabelle e i dati del database configurato.

### 5. Avvio dei worker Redis

Avvia il pool predefinito di quattro worker sulla queue `trade-imports`:

```bash
docker compose up -d --build --scale worker=4 worker
```

Il comando effettivamente eseguito da ogni replica, dichiarato in
`docker-compose.yml`, è:

```bash
php artisan queue:work --queue=trade-imports --tries=3 --timeout=600
```

Per avviare manualmente un singolo worker in foreground, utile per osservarne
l'output durante una revisione:

```bash
docker compose exec app php artisan queue:work \
  --queue=trade-imports --tries=3 --timeout=600
```

Controlli:

```bash
docker compose ps worker
docker compose logs --tail=50 worker
```

In alternativa, `docker compose up -d --build` avvia in un solo comando tutti i
servizi e le quattro repliche configurate.

### 6. Verifica del server e richieste API

Health check e strumenti creati dal seeder:

```bash
curl -i http://localhost:8080/up
curl "http://localhost:8080/api/instruments?per_page=10"
```

Scarica un CSV da 100.000 righe costruito con gli instrument ID realmente
presenti nel database:

```bash
curl -o trades-demo.csv http://localhost:8080/api/trades/demo-csv
```

Avvia l'import:

```bash
curl -X POST \
  -H "Accept: application/json" \
  -F "file=@trades-demo.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

La risposta HTTP `202` contiene l'ID dell'import. Nell'esempio seguente `1` va
sostituito con l'ID ricevuto:

```bash
curl http://localhost:8080/api/trade-imports/1
```

Recupera infine gli analytics sostituendo `1` con uno degli instrument ID
restituiti dalla lista strumenti:

```bash
curl "http://localhost:8080/api/instruments/1/stats?from=2026-07-01&to=2026-09-30&group_by=day"
```

Questi esempi `curl` coprono il percorso end-to-end; non è necessaria una
collection Postman. La sezione [API REST](#api-rest) documenta endpoint,
parametri, payload e risposte, mentre [Verifica manuale](#verifica-manuale)
mostra anche il controllo tramite interfaccia Vue e database.

### 7. Test automatici

```bash
docker compose exec app composer test
docker compose exec node npm run lint:check
docker compose exec node npm run format:check
docker compose exec node npm run types:check
docker compose exec node npm run build
```

I risultati verificati e la copertura sono descritti in
[Testing e quality gate](#testing-e-quality-gate).

## Architettura generale

L'ambiente locale contiene sei definizioni di servizio Docker. Il servizio
`worker` viene avviato per default con quattro repliche, quindi lo stack completo
occupa nove container. Il client comunica soltanto con Nginx e, durante lo
sviluppo frontend, con Vite. MySQL e Redis non espongono porte verso l'host.

```mermaid
flowchart LR
    Client[Browser / API client]
    Nginx[Nginx :8080]
    App[Laravel / PHP-FPM :9000]
    Node[Vite :5173]
    Redis[(Redis)]
    Workers[Laravel worker pool x4]
    MySQL[(MySQL 8.4)]
    Storage[(Shared local storage)]

    Client -->|HTTP| Nginx
    Nginx -->|FastCGI| App
    Client -.->|HMR e asset dev| Node
    App -->|Eloquent / Query Builder| MySQL
    App -->|queue, cache, sessioni| Redis
    Redis -->|queue trade-imports| Workers
    Workers -->|bulk insert, aggregati e stato import| MySQL
    App -->|salva CSV| Storage
    Workers -->|lettura concorrente per byte range| Storage
```

### Responsabilità dei servizi

| Servizio | Responsabilità |
| --- | --- |
| `nginx` | Espone `localhost:8080`, serve i file pubblici e inoltra PHP a `app:9000`. |
| `app` | Esegue PHP-FPM e l'applicazione Laravel; gestisce richieste REST, validazione, dispatch dei batch e cache analytics. |
| `worker` | Pool di quattro repliche per default; ogni replica esegue `queue:work` e compete per i job della queue Redis `trade-imports`. |
| `mysql` | Conserva dati applicativi, stato degli import, errori e metadati dei batch. |
| `redis` | Gestisce queue, cache, sessioni e persistenza AOF locale. |
| `node` | Installa le dipendenze npm nel volume dedicato e avvia Vite con HMR. |

I container condividono la rete Docker `laravel`. I nomi `mysql`, `redis`,
`app` e `node` sono quindi hostname DNS interni; non devono essere sostituiti con
`localhost` nelle variabili usate dai container. Tutte le repliche worker
condividono inoltre il bind mount del repository, necessario per leggere lo
stesso CSV temporaneo.

## Comunicazione tra i componenti

### Richiesta REST sincrona

Una richiesta standard segue questo percorso:

```text
Client
  -> Nginx
  -> PHP-FPM / Laravel Router
  -> Form Request
  -> Controller
  -> Action / Service / Query
  -> Eloquent / MySQL oppure Redis Cache
  -> JSON Response
```

I controller restano sottili. La validazione e la conversione dei parametri in
DTO avvengono nei Form Request; la logica applicativa è distribuita tra Action,
Service e Query object.

### Import CSV asincrono

`POST /api/trades/import` non attende l'elaborazione dell'intero file:

1. `TradeImportRequest` valida tipo e dimensione massima del file.
2. `ImportTradesAction` valida l'header prima di creare dati persistenti.
3. Il CSV viene salvato nel disco Laravel configurato e viene creato un
   `ImportProcess` con stato `pending`.
4. Laravel crea un batch contenente `ImportCsvJob` e lo pubblica sulla queue
   Redis dedicata `trade-imports`.
5. L'API restituisce immediatamente HTTP `202`.
6. Una replica worker esegue `ImportCsvJob`, porta lo stato a `processing` e
   attraversa il CSV tramite una `LazyCollection`: il file completo non viene
   mai caricato in memoria.
7. La collection viene divisa in blocchi configurabili, da 1.000 righe per
   default. Per ogni blocco il loader aggiunge allo stesso batch un
   `ProcessCsvChunkJob` contenente soltanto gli offset iniziale e finale nel
   file, non le righe CSV. I payload Redis restano quindi piccoli anche con file
   molto grandi.
8. Le repliche libere prelevano i chunk dalla stessa queue in parallelo. Ogni job
   riapre il file condiviso, si posiziona con `fseek()` e legge esclusivamente il
   proprio byte range.
9. Ogni chunk:
   - normalizza e valida le righe;
   - verifica gli strumenti esistenti con una query per chunk;
   - registra una ricevuta idempotente in `import_chunks`;
   - inserisce in blocco i trade validi;
   - aggrega i trade per strumento e per risoluzione `hour`, `day` e `month`;
   - aggiorna atomicamente `instrument_statistics` con un upsert incrementale;
   - salva le righe non valide in `import_errors`;
   - invalida la cache analytics degli strumenti coinvolti tramite versioning.
10. Durante il polling, righe processate, scarti e chunk completati vengono
    aggregati direttamente dalle ricevute `import_chunks`. I worker non
    aggiornano la stessa riga `import_processes`, evitando un hot spot di lock.
11. Al termine del batch una sola callback consolida i contatori in
    `import_processes` e imposta lo stato `completed`,
    `completed_with_errors` oppure `failed`.
12. La callback finale elimina il CSV dal disco.

`ImportCsvJob` e i job dei chunk appartengono allo stesso Laravel Batch e alla
stessa queue. Il loader rimane un job pendente del batch mentre aggiunge i
chunk: le callback finali non possono quindi partire prima che discovery e
processing siano entrambi conclusi. Redis usa una pop bloccante, così i job
appena pubblicati vengono assegnati ai worker già in attesa invece di essere
monopolizzati dal loader.

Esempio con un file da 2.500 righe, chunk da 1.000 e quattro worker:

| Elemento | Molteplicità | Comportamento |
| --- | ---: | --- |
| Import/batch | 1 | Coordina stato, errori e cleanup del file. |
| `ImportCsvJob` | 1 | Scansiona il file e produce tre intervalli. |
| `ProcessCsvChunkJob` | 3 | Elaborano rispettivamente 1.000, 1.000 e 500 righe. |
| Worker | 4 | Uno esegue inizialmente il loader; le repliche libere iniziano subito i chunk. |

Con 10.000 righe dati e chunk da 1.000 vengono invece prodotti esattamente
dieci `ProcessCsvChunkJob`, oltre al singolo loader. Tutti gli undici job
appartengono allo stesso batch e vengono pubblicati sulla stessa queue
`trade-imports`: non esiste una queue per chunk o per worker.

```text
10.000 righe
    -> 10 byte range
    -> 10 ProcessCsvChunkJob
    -> 1 queue Redis: trade-imports
    -> pool di worker concorrenti
```

Ogni worker esegue un solo job alla volta. Quando termina, riserva il prossimo
job disponibile dalla queue che sta già ascoltando; non cerca una diversa
“prima coda libera”. Con quattro worker possono essere elaborati al massimo
quattro chunk contemporaneamente. Durante la discovery uno dei quattro può
essere ancora occupato dal loader, lasciando inizialmente tre consumer per i
chunk; conclusa la scansione, anche il loader torna a consumare chunk.

Il parallelismo è dinamico: Redis assegna il prossimo job alla prima replica
libera. Non esiste una relazione fissa tra numero di chunk e numero di worker.
Il disco Laravel usato per l'import deve essere condiviso tra le repliche e
restituire stream seekable; il disco `local` incluso nello stack soddisfa
entrambi i requisiti.

### Idempotenza e retry dei chunk

La queue Redis offre una consegna *at least once*: un worker può completare il
commit MySQL e interrompersi prima di confermare il job. Per evitare che una
successiva consegna inserisca nuovamente le stesse righe, ogni chunk è
identificato univocamente da:

```text
import_process_id + start_offset + end_offset
```

La relativa riga in `import_chunks` viene creata nella stessa transazione di
trade, errori e statistiche. Il vincolo univoco nel database
garantisce che anche due esecuzioni concorrenti dello stesso job possano
committare il byte range una sola volta. Se la ricevuta esiste già, il job non
ha bisogno del CSV e salta tutte le scritture applicative.

`import_chunks` contiene già `processed_rows` e `failed_rows` per ogni
intervallo. È quindi anche la sorgente del progresso live. Questa scelta evita
che tutti i worker, dopo aver inserito una ricevuta figlia, tentino di
convertire contemporaneamente il lock condiviso sulla stessa riga padre
`import_processes` in un lock esclusivo: era un punto di contesa capace di
produrre deadlock con molti chunk paralleli. La transazione del chunk prevede
inoltre fino a cinque retry immediati per i deadlock transitori ancora possibili
sugli aggregati analytics. I tre tentativi del job con backoff restano il
livello di recupero esterno.

L'invalidazione Redis avviene necessariamente dopo il commit MySQL. La ricevuta
conserva quindi gli strumenti coinvolti e `cache_invalidated_at`: se il worker
si interrompe tra commit e invalidazione, il retry completa soltanto questo
passaggio. Un eventuale doppio incremento della versione cache è innocuo,
mentre trade e aggregati non vengono mai duplicati.

`ProcessCsvChunkJob` consente tre tentativi complessivi, con attese di 5 e 30
secondi dopo i primi due errori. Un errore di validazione della singola riga non
attiva il retry: la riga viene salvata in `import_errors` e il chunk prosegue.
`REDIS_QUEUE_RETRY_AFTER=900` riguarda invece un worker scomparso senza
rilasciare il job e rimane maggiore del timeout worker di 600 secondi. Dopo il
fallimento definitivo il batch viene cancellato: il loader smette di produrre
nuovi chunk e i chunk non ancora iniziati terminano senza scritture. Un chunk
già committato può invece completare l'eventuale invalidazione cache pendente.

Gli stati possibili di un import sono quindi:

```text
pending -> processing -> completed
                      -> completed_with_errors
                      -> failed
```

### Lettura analytics

`GET /api/instruments/{instrument}/stats` segue un percorso ottimizzato per le
letture:

1. il Form Request valida intervallo e risoluzione;
2. `InstrumentsStatsAction` genera una chiave deterministica basata su
   strumento, versione della cache, `from`, `to` e `group_by`;
3. Redis restituisce la risposta se presente;
4. in caso di cache miss, `InstrumentsStatsService` interroga
   `instrument_statistics`, applicando i filtri direttamente in SQL;
5. il risultato viene trasformato calcolando il VWAP e salvato in cache per
   dieci minuti.

Il VWAP è calcolato come:

```text
price_volume_sum / total_volume
```

## Organizzazione del codice

| Percorso | Ruolo |
| --- | --- |
| `routes/api.php` | Definizione delle route REST. |
| `app/Http/Controllers/Api` | Adattamento HTTP e costruzione delle risposte JSON. |
| `app/Http/Requests` | Autorizzazione, validazione e creazione dei DTO. |
| `app/DTO` | Oggetti immutabili per trasferire filtri validati. |
| `app/Actions` | Orchestrazione di casi d'uso, batch e cache. |
| `app/Services` | Logica applicativa riutilizzabile. |
| `app/Queries` | Costruzione delle query di ricerca. |
| `app/Jobs` | Loader CSV e processamento dei chunk. |
| `app/Models` | Modelli Eloquent, cast e relazioni. |
| `database/migrations` | Schema e indici del database. |
| `database/seeders` | Dati iniziali idempotenti. |
| `database/factories` | Generazione dati per test. |
| `tests/Feature` | Test HTTP, CRUD, analytics e import. |
| `resources/js/pages/MarketDataDashboard.vue` | Pagina Vue principale e coordinamento dei pannelli. |
| `resources/js/components` | Pannelli separati per import CSV e analytics. |
| `resources/js/types` | Contratti TypeScript delle risposte API e dello stato frontend. |
| `resources/css/pages` | Stili condivisi dalla dashboard. |

## Database

### Tabelle di dominio

#### `instruments`

Anagrafica degli strumenti finanziari.

| Campo | Note |
| --- | --- |
| `id` | Primary key. |
| `symbol` | Ticker univoco. |
| `name` | Nome descrittivo. |
| `currency` | Codice valuta. |
| timestamp | `created_at`, `updated_at`. |

Indici:

- unique index su `symbol`;
- index su `currency`.

Il modello `Instrument` espone le relazioni `trades()` e `statistics()`.

#### `trades`

Contiene le righe valide importate dai CSV.

| Campo | Note |
| --- | --- |
| `instrument_id` | Foreign key verso `instruments`, cancellazione a cascata. |
| `price` | `unsignedBigInteger`. |
| `quantity` | `unsignedBigInteger`. |
| `executed_at` | Data e ora di esecuzione. |
| timestamp | `created_at`, `updated_at`. |

`price` e `quantity` sono interi: il progetto non usa floating point per i dati
persistiti. Il producer del CSV deve applicare una scala coerente al prezzo, ad
esempio unità minime della valuta.

Indici:

- composto su `instrument_id, executed_at`, usato nelle query per strumento e
  periodo;
- singolo su `executed_at`, utile per scansioni temporali trasversali.

#### `import_processes`

Traccia il ciclo di vita di ogni import:

- utente opzionale;
- disco e percorso del CSV;
- stato;
- righe totali, elaborate con successo e fallite;
- timestamp.

#### `import_errors`

Contiene, per ogni riga scartata:

- riferimento all'import;
- numero di riga originale;
- errori in JSON;
- dati grezzi in JSON.

La cancellazione di un `ImportProcess` elimina a cascata i relativi errori.

#### `import_chunks`

Conserva le ricevute idempotenti dei byte range completati:

- identità univoca composta da import, offset iniziale e offset finale;
- prima riga e numero di righe comprese nel chunk;
- quantità di righe valide e non valide;
- strumenti per cui invalidare la cache;
- timestamp di completamento MySQL e invalidazione Redis.

La ricevuta viene committata atomicamente con i dati del chunk. La cancellazione
di un `ImportProcess` elimina a cascata anche le relative ricevute.

#### `instrument_statistics`

Tabella di aggregazione letta dall'endpoint analytics.

La chiave logica è unica su:

```text
instrument_id + period + resolution
```

Le risoluzioni ammesse sono `hour`, `day` e `month`. Per ogni bucket sono
salvati:

- numero di trade;
- volume totale;
- somma `price * volume`;
- prezzo minimo;
- prezzo massimo.

MySQL non offre materialized view native: nel progetto questa tabella svolge il
ruolo di materializzazione applicativa. `InstrumentStatisticsUpdater` la
aggiorna all'interno della stessa transazione che inserisce i trade del chunk:
gli incrementi, i valori minimi e massimi sono gestiti con un upsert atomico,
quindi più worker possono aggiornare lo stesso bucket senza sovrascriversi.

### Tabelle infrastrutturali

Le migration Laravel creano inoltre:

- `users`, `password_reset_tokens`, `sessions`;
- `cache`, `cache_locks`, disponibili come fallback;
- `jobs`, `failed_jobs`;
- `job_batches`, usata da Laravel per coordinare i batch anche quando la queue
  effettiva è Redis.

### Migration, seed e factory

Le migration sono ordinate per rispettare tutte le foreign key e sono
compatibili sia con MySQL 8.4 sia con SQLite usato dai test.

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan migrate:status
```

Il seeder principale crea un utente di test e dieci strumenti. I seed sono
idempotenti e possono essere rilanciati:

```bash
docker compose exec app php artisan db:seed
```

Per ricreare completamente il database:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> `migrate:fresh` elimina tutte le tabelle e tutti i dati del database
> configurato. Non usarlo su un ambiente contenente dati da conservare.

## API REST

Base URL locale:

```text
http://localhost:8080/api
```

Al momento le API non hanno autenticazione. Sono adatte all'ambiente di
sviluppo/revisione, non a un'esposizione pubblica senza ulteriori controlli.

### Endpoint

| Metodo | Endpoint | Descrizione | Successo |
| --- | --- | --- | --- |
| `GET` | `/instruments` | Lista paginata e filtrabile. | `200` |
| `POST` | `/instruments` | Crea uno strumento. | `201` |
| `GET` | `/instruments/{instrument}` | Dettaglio tramite model binding. | `200` |
| `PUT/PATCH` | `/instruments/{instrument}` | Aggiorna uno strumento. | `200` |
| `DELETE` | `/instruments/{instrument}` | Elimina strumento e dati correlati. | `204` |
| `POST` | `/trades/import` | Avvia un import CSV asincrono. | `202` |
| `GET` | `/trades/demo-csv` | Genera un CSV demo con gli instrument ID correnti. | `200` |
| `GET` | `/trade-imports/{importProcess}` | Stato, progresso ed errori di un import. | `200` |
| `GET` | `/instruments/{instrument}/stats` | Legge gli analytics pre-aggregati. | `200` |

Gli errori di validazione restituiscono `422`; una risorsa non trovata
restituisce `404`.

### Ricerca strumenti

Parametri disponibili per `GET /instruments`:

| Parametro | Vincoli | Default |
| --- | --- | --- |
| `search` | stringa, massimo 100 caratteri; cerca in `symbol` e `name` | nessuno |
| `per_page` | intero tra 1 e 100 | `15` |
| `order_by` | `id`, `symbol`, `name`, `created_at` | ordine DB |
| `direction` | `asc`, `desc` | `asc` se `order_by` è presente |

Esempio:

```bash
curl "http://localhost:8080/api/instruments?search=Apple&per_page=10&order_by=symbol&direction=asc"
```

### Creazione e aggiornamento strumenti

Payload di creazione:

```json
{
  "symbol": "AAPL",
  "name": "Apple Inc.",
  "currency": "USD"
}
```

`symbol` e `currency` vengono normalizzati in maiuscolo. `symbol` è validato
come univoco. L'aggiornamento accetta gli stessi campi in modo parziale con
`PATCH`.

### Import trade

La richiesta è `multipart/form-data` e deve contenere il campo `file`.

Vincoli:

- estensione/MIME CSV o TXT;
- dimensione massima predefinita 512 MB;
- header esatto e nello stesso ordine:

```csv
instrument_id,price,quantity,executed_at
```

Esempio valido:

```csv
instrument_id,price,quantity,executed_at
43,18950,25,2026-07-29 10:30:00
43,18975,10,2026-07-29 10:31:00
```

`instrument_id`, `price` e `quantity` devono essere interi positivi e lo
strumento deve esistere. Una riga invalida non blocca le altre righe dello
stesso file: viene salvata in `import_errors`. L'ID `43` qui è soltanto un
esempio: usare sempre uno degli ID restituiti da `GET /api/instruments`, perché
un ID auto-incrementale non è un identificatore stabile tra database diversi.

Esempio di richiesta:

```bash
curl -X POST \
  -F "file=@trades.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

Risposta iniziale:

```json
{
  "id": 1,
  "status": "pending",
  "message": "Trade import initiated successfully"
}
```

Dimensione massima, granularità dei job e parallelismo sono configurabili in
`.env`:

```dotenv
TRADE_IMPORT_MAX_UPLOAD_SIZE_KB=524288
TRADE_IMPORT_CHUNK_SIZE=1000
TRADE_IMPORT_QUEUE=trade-imports
TRADE_IMPORT_WORKERS=4
REDIS_QUEUE_BLOCK_FOR=5
```

Nginx e PHP-FPM accettano fino a 512 MB nella configurazione Docker inclusa. Se
si aumenta ulteriormente il limite Laravel, devono essere adeguati anche
`client_max_body_size`, `upload_max_filesize` e `post_max_size`.

Il completamento avviene in background. Lo stato è persistito in
`import_processes` ed è consultabile tramite:

```bash
curl http://localhost:8080/api/trade-imports/1
```

Esempio durante l'elaborazione:

```json
{
  "id": 1,
  "status": "processing",
  "total_rows": 10000,
  "processed_rows": 4200,
  "failed_rows": 3,
  "handled_rows": 4203,
  "progress": 42.03,
  "is_terminal": false,
  "completed_chunks": 4,
  "errors": [
    {
      "row_number": 120,
      "errors": ["Instrument 999999 does not exist"],
      "raw_data": ["999999", "15000", "4", "2026-07-29 12:00:00"]
    }
  ],
  "errors_truncated": false
}
```

Durante la discovery iniziale `total_rows` non è ancora definitivo e
`progress` può essere `null`; il frontend mostra in quel caso una barra
indeterminata. L'endpoint restituisce al massimo i primi 25 `ImportError` per
non trasferire un volume crescente di dati a ogni polling. `errors_truncated`
segnala la presenza di ulteriori scarti. La tabella della UI non è limitata a
questa anteprima: recupera gli errori, 20 alla volta, tramite l'endpoint
paginato dedicato:

```bash
curl "http://localhost:8080/api/trade-imports/1/errors?page=1&per_page=20"
```

`page` deve essere almeno `1`; `per_page` può variare da `1` a `100`. La
risposta contiene le righe in `data` e i metadati `current_page`,
`last_page`, `per_page`, `total`, `from` e `to` in `meta`. Un indice su
`(import_process_id, row_number, id)` supporta filtro e ordinamento senza
scansionare gli errori appartenenti agli altri import.

I valori live non vengono letti dai contatori consolidati di
`import_processes`: una query aggrega `processed_rows`, `failed_rows` e il
numero di ricevute in `import_chunks`. La riga del processo viene aggiornata una
sola volta nella callback terminale del batch.

`POST /trades/import` è protetta da rate limit: massimo cinque richieste al
minuto per client.

### Analytics

Parametri di `GET /instruments/{instrument}/stats`:

| Parametro | Vincoli | Default |
| --- | --- | --- |
| `from` | data o datetime | nessun limite inferiore |
| `to` | data o datetime, maggiore o uguale a `from` | nessun limite superiore |
| `group_by` | `hour`, `day`, `month` | `day` |

Per una data senza orario, `from` rappresenta l'inizio del giorno e `to` la fine
del giorno.

Esempio:

```bash
curl "http://localhost:8080/api/instruments/1/stats?from=2026-07-01&to=2026-07-31&group_by=day"
```

Esempio di risposta:

```json
{
  "id": 1,
  "instrument": "AAPL",
  "statistics": [
    {
      "period": "2026-07-29T00:00:00.000000Z",
      "trades": 1250,
      "volume": 84000,
      "min_price": 18750,
      "max_price": 19100,
      "vwap": 18942.35
    }
  ]
}
```

Prima del primo import di uno strumento, `statistics` è un array vuoto. Gli
import successivi creano o aggiornano automaticamente i bucket interessati.

## Interfaccia web di test

La home page Vue su <http://localhost:8080> offre un percorso manuale completo,
volutamente semplice:

1. mostra gli ID e i simboli degli strumenti presenti nel database;
2. accetta un CSV tramite upload multipart;
3. avvia l'import asincrono;
4. interroga ogni secondo `GET /api/trade-imports/{id}`;
5. visualizza stato, percentuale, righe valide, scarti e chunk completati;
6. mostra in modo paginato le righe registrate in `import_errors`;
7. aggiorna la dashboard analytics al termine dell'import;
8. consente di filtrare per strumento, `from`, `to` e raggruppamento
   `hour`, `day` o `month`.

Il link **Scarica CSV demo** chiama:

```text
GET /api/trades/demo-csv
```

Il file viene generato al momento usando gli instrument ID effettivamente
presenti nel database. Non assume quindi che gli ID del seeder siano `1–10`:
continua a funzionare anche dopo precedenti inserimenti, cancellazioni o
reseeding. Il dataset contiene 100.000 trade e produce 100 chunk con la
configurazione predefinita. Include intenzionalmente:

- 100 occorrenze di un ID immediatamente successivo al massimo ID esistente;
- 66 quantità negative.

L'import deve quindi terminare come `completed_with_errors`, conservando i trade
validi e mostrando 166 scarti nella UI. Con un chunk size di 1.000 il risultato
atteso è 99.834 trade validi in 100 ricevute `import_chunks`.

Per produrre una copia locale con gli stessi criteri:

```bash
docker compose exec app php scripts/generate-trades-demo.php \
  public/samples/trades-demo.csv 100000
```

Anche lo script interroga il database corrente. Il file generato è escluso da
Git perché è riproducibile e pesa diversi megabyte.

## Ambiente Docker

### Porte esposte

| Porta host | Servizio | Uso |
| --- | --- | --- |
| `8080` | Nginx | Applicazione e API |
| `5173` | Node/Vite | HMR e asset in sviluppo |

MySQL, Redis e PHP-FPM sono raggiungibili soltanto dalla rete Docker.

### Volumi

| Volume | Contenuto |
| --- | --- |
| `mysql_data` | Dati MySQL persistenti |
| `redis_data` | Persistenza Redis/AOF |
| `vendor_data` | Dipendenze Composer condivise da app e worker |
| `node_modules_data` | Dipendenze npm del container Node |

Il repository è bind-mounted in `/var/www`, quindi le modifiche locali sono
immediatamente visibili ai container.

### Variabili principali

Il template completo è in `.env.example`. Le variabili fondamentali sono:

```dotenv
APP_URL=http://localhost:8080

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret

REDIS_HOST=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_QUEUE_RETRY_AFTER=900
REDIS_QUEUE_BLOCK_FOR=5

TRADE_IMPORT_QUEUE=trade-imports
TRADE_IMPORT_WORKERS=4
TRADE_IMPORT_CHUNK_SIZE=1000
TRADE_IMPORT_MAX_UPLOAD_SIZE_KB=524288
```

`TRADE_IMPORT_WORKERS` determina il numero iniziale di repliche Compose.
`REDIS_QUEUE_BLOCK_FOR` abilita una pop Redis bloccante e favorisce la
distribuzione immediata dei chunk tra le repliche. Le credenziali incluse sono
esclusivamente per lo sviluppo locale.

### Comandi operativi

```bash
# Stato dei servizi
docker compose ps

# Log completi
docker compose logs -f

# Log del worker CSV
docker compose logs -f worker

# Stato delle repliche worker
docker compose ps worker

# Scala temporaneamente il pool, per esempio a otto repliche
docker compose up -d --scale worker=8

# Riavvio dei worker dopo modifiche ai job
docker compose exec app php artisan queue:restart

# Elenco route
docker compose exec app php artisan route:list

# Arresto senza eliminare i dati
docker compose stop

# Rimozione dei container, mantenendo i volumi
docker compose down
```

Per eliminare anche MySQL, Redis e le dipendenze installate nei volumi:

```bash
docker compose down -v
```

> Questo comando elimina definitivamente i dati locali persistenti.

## Verifica manuale

### Tramite interfaccia

1. apri <http://localhost:8080>;
2. controlla gli instrument ID mostrati;
3. scarica il CSV demo oppure selezionane uno proprio;
4. premi **Avvia import**;
5. osserva polling, barra di avanzamento, contatori ed eventuali scarti;
6. seleziona uno strumento e applica i filtri della sezione Analytics.

### Tramite CLI

#### 1. Crea un CSV

Prima recupera un ID realmente esistente:

```bash
curl 'http://localhost:8080/api/instruments?per_page=1'
```

```bash
cat > trades.csv <<'CSV'
instrument_id,price,quantity,executed_at
43,18950,25,2026-07-29 10:30:00
43,18975,10,2026-07-29 10:31:00
CSV
```

Sostituisci `43` con l'ID ottenuto dalla prima chiamata.

#### 2. Avvia l'import

```bash
curl -X POST \
  -F "file=@trades.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

La risposta deve essere `202` con un ID import.

#### 3. Interroga lo stato e osserva il pool di worker

```bash
curl http://localhost:8080/api/trade-imports/1
```

```bash
docker compose logs --tail=50 worker
```

Devono apparire `ImportCsvJob` e almeno un `ProcessCsvChunkJob` completati. Con
un file più grande di un chunk, i job possono apparire nei log di repliche
diverse.

#### 4. Verifica il database

```bash
docker compose exec mysql \
  mysql -ularavel -psecret laravel \
  -e "SELECT COUNT(*) AS trades FROM trades; SELECT id,status,total_rows,processed_rows,failed_rows FROM import_processes ORDER BY id DESC LIMIT 1;"
```

## Testing e quality gate

### Backend

Il comando principale è:

```bash
docker compose exec app composer test
```

Esegue, in ordine:

1. pulizia della config cache;
2. Laravel Pint in modalità check;
3. PHPStan/Larastan livello 7 con memory limit dedicato;
4. suite Pest.

La suite Feature impone la connessione SQLite `:memory:` direttamente nel
`TestCase`, oltre alla configurazione di `phpunit.xml`. Questo impedisce che
`RefreshDatabase` possa modificare MySQL anche quando il container espone
variabili `DB_*`.

Copertura funzionale attuale:

- isolamento effettivo del database di test;
- home page;
- paginazione e ricerca strumenti;
- CRUD e route model binding;
- simboli duplicati e normalizzazione;
- analytics, filtri temporali e risoluzioni;
- limite superiore date-only inclusivo;
- import CSV con righe valide e non valide;
- endpoint di polling con progresso parziale, contatori e anteprima errori;
- aggregazione live del progresso dalle ricevute, senza aggiornamenti
  concorrenti della riga padre `import_processes`;
- generazione del CSV demo dagli instrument ID realmente presenti;
- attraversamento lazy oltre il confine di un singolo chunk;
- lettura dei chunk tramite byte range, mantenendo i numeri di riga anche in
  presenza di righe vuote;
- idempotenza di una riconsegna successiva al commit, anche quando il CSV è già
  stato eliminato;
- recupero della sola invalidazione cache dopo un'interruzione post-commit;
- aggregazione incrementale `hour`, `day` e `month`;
- invalidazione della cache analytics dopo ogni chunk;
- persistenza degli errori;
- completamento del batch e rimozione del file;
- rifiuto di header CSV errati.

Stato verificato:

```text
20 test passati
145 asserzioni
PHPStan livello 7: 0 errori
Pint: pass
```

### Frontend

```bash
docker compose exec node npm run lint:check
docker compose exec node npm run format:check
docker compose exec node npm run types:check
docker compose exec node npm run build
```

Stato verificato:

```text
ESLint: pass
Prettier: pass
Vue/TypeScript: pass
Build Vite: pass
```

Sono stati verificati inoltre:

- `composer validate --strict`;
- sintassi PHP 8.4;
- `docker compose config`;
- migration completate su MySQL 8.4 reale;
- health endpoint HTTP `200`;
- import reale di 10.000 trade attraverso Nginx, Redis e un pool di quattro
  worker, con chunk distribuiti tra tutte le repliche, fino al bulk insert
  MySQL, all'upsert incrementale degli aggregati, all'invalidazione della cache
  e alla cancellazione del file temporaneo;
- import concorrente di 100.000 righe in 100 chunk con quattro worker:
  `99.834` trade, `166` scarti, contatori consolidati e nessun nuovo deadlock o
  `failed_job`;
- riconsegna manuale dello stesso chunk su MySQL reale dopo il cleanup del CSV:
  ricevuta, trade, errori, contatori e aggregati sono rimasti invariati;
- smoke test della UI attraverso Nginx: upload multipart, polling fino a
  `completed_with_errors`, anteprima dello scarto e query analytics con risultato
  verificato. I dati temporanei sono stati rimossi al termine.

## Benchmark minimale

È stata eseguita una prova locale indicativa per verificare l'effetto del
parallelismo, mantenendo costanti CSV, chunk size e database. Il dataset
contiene 100.000 righe, suddivise in 100 chunk da 1.000; ogni esecuzione parte da
un database MySQL 8.4 pulito e da worker già avviati e in attesa sulla coda.
Tutte le prove terminano con 99.834 trade validi, 166 scarti e nessun job
fallito.

| Worker concorrenti | Tempo end-to-end | Accelerazione rispetto a 1 worker |
| ---: | ---: | ---: |
| 1 | 9,365 s | 1,00× |
| 2 | 10,394 s | 0,90× |
| 4 | 10,279 s | 0,91× |
| 8 | 12,360 s | 0,76× |

Il numero dei job non cambia: sono sempre 100 chunk job più il loader. Varia
soltanto il numero di worker che può elaborarli contemporaneamente. In questa
esecuzione locale, aumentare il pool non produce benefici e con otto worker il
tempo peggiora di circa il 32%. Più processi producono infatti più transazioni,
connessioni e upsert concorrenti sulle stesse tabelle e, spesso, sugli stessi
bucket analytics: MySQL può diventare il collo di bottiglia prima che la
capacità dei worker possa crescere linearmente.

È stato misurato anche il solo accesso SQL, escludendo HTTP e cache Redis. Dopo
un'esecuzione di riscaldamento, la query giornaliera sulla tabella
`instrument_statistics` ha richiesto una mediana di circa **1 ms**, contro
circa **17 ms** per calcolare gli stessi aggregati direttamente da `trades`.
Il piano della seconda query utilizza l'indice
`(instrument_id, executed_at)`, ma richiede anche tabella temporanea e
ordinamento per il `GROUP BY`; leggere bucket già calcolati evita questo lavoro.

I valori derivano da una singola prova per configurazione sullo stesso ambiente
Docker e non costituiscono un capacity test. Servono a evidenziare due criteri:
il numero di worker deve essere determinato tramite misure e non aumentato
indefinitamente; la tabella aggregata è utile per mantenere prevedibile la
latenza delle letture analytics.

Questo risultato non rende superflua l'architettura a code. Queue e chunk
mantengono la richiesta HTTP asincrona, limitano l'uso di memoria, isolano retry
ed errori e permettono di misurare l'avanzamento. Redis svolge inoltre una
funzione di *backpressure*: può accumulare i chunk mentre un pool limitato di
worker alimenta MySQL alla velocità che il database riesce a sostenere.

La contesa osservata dipende anche dal dataset: più chunk aggiornano in
parallelo gli stessi strumenti e bucket `hour`, `day` e `month`. Il parallelismo
è quindi una capacità da dimensionare fino al punto di saturazione, non un
obiettivo da aumentare senza limiti. Se servisse più throughput, una possibile
evoluzione sarebbe lasciare ai chunk l'inserimento dei trade e dei delta
analytics, consolidando questi ultimi con un job finale o in micro-batch per
ridurre gli upsert concorrenti sugli stessi bucket.

## Ruolo dell'intelligenza artificiale

L'intelligenza artificiale è stata utilizzata come strumento di supporto allo
sviluppo e alla revisione del progetto, in particolare per:

- individuare e correggere bug, incoerenze e problemi di tipizzazione o
  configurazione;
- produrre e organizzare la documentazione tecnica;
- effettuare un'overview finale del codice, verificando la coerenza tra
  controller, Action, Service, Job, modelli, migration e infrastruttura Docker;
- progettare, integrare ed eseguire test automatici e controlli statici;
- verificare il flusso end-to-end dell'import CSV attraverso Nginx, Laravel,
  Redis, worker e MySQL.

Per l'interfaccia Vue, il perimetro dichiarato come realizzato con
l'intelligenza artificiale comprende markup HTML e styling CSS. Resta esclusa
da tale attribuzione la logica applicativa contenuta nel blocco
`<script setup>`—upload, chiamate REST, polling, gestione dello stato e filtri
analytics—che costituisce codice applicativo da comprendere, verificare e
mantenere direttamente.

Il contributo dell'AI non è stato considerato una validazione sufficiente di per
sé: le modifiche suggerite sono state controllate tramite test ripetibili,
analisi statica, linting, build frontend e verifiche reali sull'ambiente Docker.
Le decisioni architetturali e l'approvazione finale delle modifiche restano
responsabilità dello sviluppatore.

## Limiti attuali

- Osservabilità e metriche delle code non sono ancora centralizzate.
- Le API non richiedono autenticazione.
- Docker Compose è configurato per sviluppo/revisione, con credenziali locali e
  debug abilitato; non rappresenta direttamente una configurazione production.

## Miglioramenti futuri

### Supervisione delle code con Laravel Horizon

L'evoluzione operativa principale sarebbe l'introduzione di
[Laravel Horizon](https://laravel.com/docs/13.x/horizon), non inclusa nella
consegna corrente. Redis, job, batch e garanzie applicative resterebbero
invariati; Horizon sostituirebbe l'avvio diretto di `queue:work` con supervisor
configurati in `config/horizon.php` e con il comando `php artisan horizon`.

Per una commissione, il vantaggio rilevante non è soltanto la dashboard:
Horizon rende osservabili throughput, runtime, tempi di attesa e fallimenti,
mantiene attivi i processi e può distribuire un numero limitato di worker tra
più code in base al carico. Separando in futuro la discovery del CSV dai chunk,
si potrebbe assegnare un supervisor piccolo e stabile al loader e un pool
bilanciato ai chunk.

Horizon non risolverebbe però idempotenza, deadlock, contesa sui bucket o
saturazione delle connessioni MySQL. Il benchmark precedente mostra perché
`maxProcesses` dovrebbe avere un limite ricavato da misure reali: l'autoscaling
dei worker non equivale all'autoscaling del database. Andrebbero inoltre
mantenuti coerenti i timeout attuali, configurando il timeout Horizon sopra
quello del job di 600 secondi ma sotto `REDIS_QUEUE_RETRY_AFTER=900`, per evitare
riconsegne premature.

Ulteriori passi naturali sarebbero un benchmark ripetuto su hardware stabile,
metriche MySQL durante gli import, autenticazione delle API e una verifica
dell'indice analytics nell'ordine `(instrument_id, resolution, period)`.
