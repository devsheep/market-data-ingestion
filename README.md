# Market Data Ingestion

Applicazione Laravel per importare file CSV di trade in modo asincrono e
consultare analytics pre-aggregate per strumento.

Il progetto è pensato come esercizio backend/data-intensive: separa il percorso
di scrittura massiva dei trade dal percorso di lettura delle statistiche,
utilizzando batch, code Redis, inserimenti SQL per chunk, una tabella di
aggregazione e cache applicativa.

> **Stato della tabella analytics**
>
> `instrument_statistics` è presente ed è già utilizzata dalle API di lettura,
> ma il suo aggiornamento dopo un import non è ancora implementato. Di
> conseguenza un CSV aggiorna `trades`, non gli aggregati né la relativa cache.
> Questa è l'unica parte intenzionalmente lasciata come evoluzione futura.

## Indice

- [Stack tecnologico](#stack-tecnologico)
- [Architettura generale](#architettura-generale)
- [Comunicazione tra i componenti](#comunicazione-tra-i-componenti)
- [Organizzazione del codice](#organizzazione-del-codice)
- [Database](#database)
- [API REST](#api-rest)
- [Ambiente Docker](#ambiente-docker)
- [Avvio da zero](#avvio-da-zero)
- [Verifica manuale](#verifica-manuale)
- [Testing e quality gate](#testing-e-quality-gate)
- [Ruolo dell'intelligenza artificiale](#ruolo-dellintelligenza-artificiale)
- [Limiti attuali](#limiti-attuali)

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

## Architettura generale

L'ambiente locale è composto da sei servizi Docker. Il client comunica soltanto
con Nginx e, durante lo sviluppo frontend, con Vite. MySQL e Redis non espongono
porte verso l'host.

```mermaid
flowchart LR
    Client[Browser / API client]
    Nginx[Nginx :8080]
    App[Laravel / PHP-FPM :9000]
    Node[Vite :5173]
    Redis[(Redis)]
    Worker[Laravel queue worker]
    MySQL[(MySQL 8.4)]
    Storage[(Shared local storage)]

    Client -->|HTTP| Nginx
    Nginx -->|FastCGI| App
    Client -.->|HMR e asset dev| Node
    App -->|Eloquent / Query Builder| MySQL
    App -->|queue, cache, sessioni| Redis
    Redis -->|job disponibili| Worker
    Worker -->|bulk insert e stato import| MySQL
    App -->|salva CSV| Storage
    Worker -->|legge ed elimina CSV| Storage
```

### Responsabilità dei servizi

| Servizio | Responsabilità |
| --- | --- |
| `nginx` | Espone `localhost:8080`, serve i file pubblici e inoltra PHP a `app:9000`. |
| `app` | Esegue PHP-FPM e l'applicazione Laravel; gestisce richieste REST, validazione, dispatch dei batch e cache analytics. |
| `worker` | Esegue `php artisan queue:work`; consuma da Redis i job del loader CSV e dei chunk. |
| `mysql` | Conserva dati applicativi, stato degli import, errori e metadati dei batch. |
| `redis` | Gestisce queue, cache, sessioni e persistenza AOF locale. |
| `node` | Installa le dipendenze npm nel volume dedicato e avvia Vite con HMR. |

I container condividono la rete Docker `laravel`. I nomi `mysql`, `redis`,
`app` e `node` sono quindi hostname DNS interni; non devono essere sostituiti con
`localhost` nelle variabili usate dai container.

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
   Redis.
5. L'API restituisce immediatamente HTTP `202`.
6. Il worker esegue `ImportCsvJob`, porta lo stato a `processing` e legge il CSV
   come stream: il file completo non viene caricato in memoria.
7. Ogni 1.000 righe il loader aggiunge allo stesso batch un
   `ProcessCsvChunkJob`.
8. Ogni chunk:
   - normalizza e valida le righe;
   - verifica gli strumenti esistenti con una query per chunk;
   - inserisce in blocco i trade validi;
   - salva le righe non valide in `import_errors`;
   - incrementa atomicamente `processed_rows` e `failed_rows`.
9. Al termine del batch lo stato diventa `completed`,
   `completed_with_errors` oppure `failed`.
10. La callback finale elimina il CSV dal disco.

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
   strumento, `from`, `to` e `group_by`;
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
| `resources/js` | Frontend Vue/TypeScript minimale. |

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
ruolo di materializzazione applicativa.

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
- dimensione massima 50 MB;
- header esatto e nello stesso ordine:

```csv
instrument_id,price,quantity,executed_at
```

Esempio valido:

```csv
instrument_id,price,quantity,executed_at
1,18950,25,2026-07-29 10:30:00
1,18975,10,2026-07-29 10:31:00
```

`instrument_id`, `price` e `quantity` devono essere interi positivi e lo
strumento deve esistere. Una riga invalida non blocca le altre righe dello
stesso file: viene salvata in `import_errors`.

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

Il completamento avviene in background. Lo stato è persistito in
`import_processes`; non è ancora esposto un endpoint REST di polling.

La route è protetta da rate limit: massimo cinque richieste al minuto per
client.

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

Se `instrument_statistics` non è stata popolata, `statistics` è un array vuoto:
è il comportamento previsto nello stato attuale del progetto.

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
```

Le credenziali incluse sono esclusivamente per lo sviluppo locale.

### Comandi operativi

```bash
# Stato dei servizi
docker compose ps

# Log completi
docker compose logs -f

# Log del worker CSV
docker compose logs -f worker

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

## Avvio da zero

### Prerequisiti

- Git;
- Docker Engine/Desktop;
- Docker Compose v2;
- porte `8080` e `5173` libere.

Non è necessario installare PHP, Composer, MySQL, Redis o Node sull'host.

Verifica iniziale:

```bash
docker --version
docker compose version
```

### Procedura completa

```bash
# 1. Clona ed entra nel repository
git clone <repository-url>
cd market-data-ingestion

# 2. Crea la configurazione locale
cp .env.example .env

# 3. Costruisci e avvia tutti i servizi
docker compose up -d --build

# 4. Installa anche le dipendenze PHP di sviluppo
docker compose exec app composer install

# 5. Genera APP_KEY
docker compose exec app php artisan key:generate

# 6. Crea lo schema e i dati iniziali
docker compose exec app php artisan migrate --seed

# 7. Controlla lo stato
docker compose ps
```

Il container `node` esegue automaticamente `npm install` nel volume dedicato e
avvia Vite. Il container `worker` parte automaticamente e rimane in ascolto
della queue Redis.

### Controlli dopo l'avvio

```bash
# Health check Laravel: deve rispondere HTTP 200
curl -i http://localhost:8080/up

# Dieci strumenti creati dal seeder
curl "http://localhost:8080/api/instruments?per_page=10"

# Stato migration
docker compose exec app php artisan migrate:status

# Il worker deve risultare in esecuzione
docker compose logs --tail=20 worker
```

Interfacce:

- applicazione: <http://localhost:8080>
- API: <http://localhost:8080/api>
- Vite: <http://localhost:5173>

## Verifica manuale

### 1. Crea un CSV

```bash
cat > trades.csv <<'CSV'
instrument_id,price,quantity,executed_at
1,18950,25,2026-07-29 10:30:00
1,18975,10,2026-07-29 10:31:00
CSV
```

### 2. Avvia l'import

```bash
curl -X POST \
  -F "file=@trades.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

La risposta deve essere `202` con un ID import.

### 3. Osserva il worker

```bash
docker compose logs --tail=50 worker
```

Devono apparire `ImportCsvJob` e almeno un `ProcessCsvChunkJob` completati.

### 4. Verifica il database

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
- persistenza degli errori;
- completamento del batch e rimozione del file;
- rifiuto di header CSV errati.

Stato verificato:

```text
12 test passati
40 assertion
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
- import reale attraverso Nginx, Redis e worker, fino al bulk insert MySQL e
  alla cancellazione del file temporaneo.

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

Il contributo dell'AI non è stato considerato una validazione sufficiente di per
sé: le modifiche suggerite sono state controllate tramite test ripetibili,
analisi statica, linting, build frontend e verifiche reali sull'ambiente Docker.
Le decisioni architetturali e l'approvazione finale delle modifiche restano
responsabilità dello sviluppatore.

## Limiti attuali

- L'import non aggiorna ancora `instrument_statistics`.
- La cache analytics non viene quindi invalidata dopo l'import.
- Non esiste ancora un endpoint REST per consultare lo stato di un import.
- Le API non richiedono autenticazione.
- Docker Compose è configurato per sviluppo/revisione, con credenziali locali e
  debug abilitato; non rappresenta direttamente una configurazione production.
