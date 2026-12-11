# Market Data Ingestion

Market Data Ingestion is a Laravel application designed to ingest large CSV files
containing market trades and provide quick access to aggregated statistics for
each instrument. The intended use case involves files containing hundreds of
thousands, or potentially millions, of rows. For this reason, imports are not
processed during the HTTP request, and the entire file is never loaded into
memory.

The pipeline saves the CSV to storage, streams its contents, and divides the
work into chunks processed concurrently by Laravel workers through a Redis
queue. Valid rows are inserted into MySQL, while rejected rows are retained
along with their error details so that data quality can be assessed without
interrupting the entire import.

The project also separates the bulk write path from the analytics read path.
Statistics are updated incrementally in an aggregation table and served through
a REST API with application-level caching, so queries do not need to scan the
entire trades table each time. A simple Vue interface allows users to test the
import process, track its progress, and view the results.

## Table of contents

- [Technology stack](#technology-stack)
- [Installation instructions](#installation-instructions)
- [System architecture](#system-architecture)
- [Communication between components](#communication-between-components)
- [Code organization](#code-organization)
- [Database](#database)
- [REST API](#rest-api)
- [Web interface for testing](#web-interface-for-testing)
- [Docker environment](#docker-environment)
- [Manual verification](#manual-verification)
- [Testing and quality gates](#testing-and-quality-gates)
- [Minimal benchmark](#minimal-benchmark)
- [Role of artificial intelligence](#role-of-artificial-intelligence)
- [Current limitations](#current-limitations)
- [Future improvements](#future-improvements)

## Technology stack

| Area | Technology |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, PHP-FPM |
| API | JSON REST API, Form Requests, route model binding |
| Import | Laravel Jobs and Bus Batch, streaming CSV reading |
| Database | MySQL 8.4 |
| Queue, cache, and sessions | Redis 8 |
| Web server | Nginx 1.28 |
| Frontend | Vue 3, TypeScript, Vite 8, Tailwind CSS 4 |
| Backend testing | Pest 4, PHPUnit, in-memory SQLite |
| Backend analysis | Larastan/PHPStan level 7, Laravel Pint |
| Frontend analysis | ESLint, Prettier, `vue-tsc` |
| Local runtime | Docker Compose |

## Installation instructions

The following is the recommended sequence for starting and verifying the project
from a clean clone. All commands must be run from the repository root.

> **Testing through the graphical interface:** once the environment is running,
> the project can be tested directly from the Vue dashboard available at
> <http://localhost:8080>. The interface allows users to download a sample CSV,
> start its import, track progress, browse rejected rows with pagination, and
> query analytics using time filters and grouping options. The REST requests
> documented below remain available as an alternative verification method.

### 1. Prerequisites

The officially verified setup uses Docker and requires the following on the host:

- Git;
- Docker Engine or Docker Desktop;
- Docker Compose v2, included in recent versions of Docker Desktop;
- ports `8080` and `5173` available.

PHP, Composer, Node/NPM, MySQL, and Redis are still application prerequisites,
but in the recommended setup they are provided by the containers:

| Component | Project version | Host installation |
| --- | --- | --- |
| PHP | 8.4; locked dependencies require at least `8.4.1` | Not required with Docker |
| Composer | 2 | Not required with Docker |
| Node.js | 22 | Not required with Docker |
| NPM | included in the Node 22 image | Not required with Docker |
| MySQL | 8.4 | Not required with Docker |
| Redis | 8 | Not required with Docker |

For a fully native setup, which is not used in the project's quality gates,
install the same runtimes locally, along with the PHP extensions required by
`composer.json`, MySQL, and Redis, and adjust `DB_HOST` and `REDIS_HOST` in `.env`.

Verify the Docker prerequisites:

```bash
git --version
docker --version
docker compose version
```

### 2. Cloning and configuration

```bash
git clone <repository-url>
cd market-data-ingestion
cp .env.example .env
```

The `.env.example` file is already configured for the Compose network's DNS
names: `mysql` for the database and `redis` for queues, cache, and sessions.
The included credentials are intended exclusively for the local environment.

Expected database configuration for the Docker setup:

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

### 3. Installing dependencies and starting the servers

Build and start the database, Redis, PHP-FPM, and Nginx:

```bash
docker compose up -d --build mysql redis app nginx
```

Explicitly install the backend and frontend dependencies:

```bash
docker compose exec app composer install
docker compose run --rm node npm install --no-audit --no-fund
```

Then start the Vite development server:

```bash
docker compose up -d node
```

The `node` service already runs `npm install` and `npm run dev -- --host 0.0.0.0`
on startup; the preceding installation command nevertheless makes the
installation step explicit and repeatable before starting the service. Nginx
exposes Laravel at <http://localhost:8080>, while Vite exposes the frontend
server at <http://localhost:5173>. With Docker, there is no need to run
`php artisan serve`.

The actual versions can be checked as follows:

```bash
docker compose exec app php --version
docker compose exec app composer --version
docker compose exec node node --version
docker compose exec node npm --version
```

### 4. Application key and database

```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan migrate:status
```

`migrate --seed` creates the schema and inserts the ten sample instruments.
To completely recreate the development database, use:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> `migrate:fresh` deletes all tables and data in the configured database.

### 5. Starting the Redis workers

Start the default pool of four workers on the `trade-imports` queue:

```bash
docker compose up -d --build --scale worker=4 worker
```

The command actually executed by each replica, as declared in
`docker-compose.yml`, is:

```bash
php artisan queue:work --queue=trade-imports --tries=3 --timeout=600
```

To manually start a single worker in the foreground, which is useful for
observing its output during a review:

```bash
docker compose exec app php artisan queue:work \
  --queue=trade-imports --tries=3 --timeout=600
```

Verification commands:

```bash
docker compose ps worker
docker compose logs --tail=50 worker
```

Alternatively, `docker compose up -d --build` starts all services and the four
configured replicas with a single command.

### 6. Server verification and API requests

Health check and instruments created by the seeder:

```bash
curl -i http://localhost:8080/up
curl "http://localhost:8080/api/instruments?per_page=10"
```

Download a 100,000-row CSV generated using the instrument IDs actually present
in the database:

```bash
curl -o trades-demo.csv http://localhost:8080/api/trades/demo-csv
```

Start the import:

```bash
curl -X POST \
  -H "Accept: application/json" \
  -F "file=@trades-demo.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

The HTTP `202` response contains the import ID. In the following example,
replace `1` with the ID returned by the API:

```bash
curl http://localhost:8080/api/trade-imports/1
```

Finally, retrieve the analytics, replacing `1` with one of the instrument IDs
returned by the instrument list:

```bash
curl "http://localhost:8080/api/instruments/1/stats?from=2026-07-01&to=2026-09-30&group_by=day"
```

These `curl` examples cover the end-to-end workflow; no Postman collection is
required. The [REST API](#rest-api) section documents endpoints, parameters,
payloads, and responses, while [Manual verification](#manual-verification)
also demonstrates verification through the Vue interface and the database.

### 7. Automated tests

```bash
docker compose exec app composer test
docker compose exec node npm run lint:check
docker compose exec node npm run format:check
docker compose exec node npm run types:check
docker compose exec node npm run build
```

The verified results and test coverage are described in
[Testing and quality gates](#testing-and-quality-gates).

## System architecture

The local environment contains six Docker service definitions. The `worker`
service starts with four replicas by default, so the complete stack consists
of nine containers. The client communicates only with Nginx and, during
frontend development, with Vite. MySQL and Redis do not expose ports to the host.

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
    Client -.->|HMR and dev assets| Node
    App -->|Eloquent / Query Builder| MySQL
    App -->|queue, cache, sessions| Redis
    Redis -->|queue trade-imports| Workers
    Workers -->|bulk inserts, aggregates, and import status| MySQL
    App -->|save CSV| Storage
    Workers -->|concurrent byte-range reads| Storage
```

### Service responsibilities

| Service | Responsibility |
| --- | --- |
| `nginx` | Exposes `localhost:8080`, serves public files, and forwards PHP requests to `app:9000`. |
| `app` | Runs PHP-FPM and the Laravel application; handles REST requests, validation, batch dispatching, and analytics caching. |
| `worker` | Pool of four replicas by default; each replica runs `queue:work` and competes for jobs on the Redis `trade-imports` queue. |
| `mysql` | Stores application data, import status, errors, and batch metadata. |
| `redis` | Manages queues, cache, sessions, and local AOF persistence. |
| `node` | Installs npm dependencies in a dedicated volume and starts Vite with HMR. |

The containers share the `laravel` Docker network. The names `mysql`, `redis`,
`app`, and `node` are therefore internal DNS hostnames and must not be replaced
with `localhost` in the variables used by the containers. All worker replicas
also share the repository bind mount, which is necessary to read the same
temporary CSV file.

## Communication between components

### Synchronous REST request

A standard request follows this path:

```text
Client
  -> Nginx
  -> PHP-FPM / Laravel Router
  -> Form Request
  -> Controller
  -> Action / Service / Query
  -> Eloquent / MySQL or Redis Cache
  -> JSON Response
```

Controllers remain thin. Validation and conversion of parameters into DTOs
are handled by Form Requests; application logic is distributed across Action,
Service, and Query objects.

### Asynchronous CSV import

`POST /api/trades/import` does not wait for the entire file to be processed:

1. `TradeImportRequest` validates the file type and maximum size.
2. `ImportTradesAction` validates the header before creating persistent data.
3. The CSV is saved to the configured Laravel disk, and an `ImportProcess`
   with status `pending` is created.
4. Laravel creates a batch containing `ImportCsvJob` and dispatches it to the
   dedicated Redis `trade-imports` queue.
5. The API immediately returns HTTP `202`.
6. A worker replica executes `ImportCsvJob`, changes the status to `processing`,
   and streams the CSV through a `LazyCollection`: the complete file is never
   loaded into memory.
7. The collection is divided into configurable chunks of 1,000 rows by default.
   For each chunk, the loader adds a `ProcessCsvChunkJob` to the same batch,
   containing only the start and end offsets within the file, not the CSV rows.
   Redis payloads therefore remain small even with very large files.
8. Available replicas consume chunks concurrently from the same queue. Each job
   reopens the shared file, seeks to its offset using `fseek()`, and reads only
   its assigned byte range.
9. Each chunk:
   - normalizes and validates the rows;
   - checks for existing instruments with one query per chunk;
   - records an idempotency receipt in `import_chunks`;
   - bulk inserts valid trades;
   - aggregates trades by instrument and by `hour`, `day`, and `month` resolution;
   - atomically updates `instrument_statistics` with an incremental upsert;
   - stores invalid rows in `import_errors`;
   - invalidates the analytics cache for affected instruments through versioning.
10. During polling, processed rows, rejected rows, and completed chunks are
    aggregated directly from `import_chunks` receipts. Workers do not update
    the same `import_processes` row, avoiding a lock contention hotspot.
11. Once the batch finishes, a single callback consolidates the counters in
    `import_processes` and sets the status to `completed`,
    `completed_with_errors`, or `failed`.
12. The final callback deletes the CSV from disk.

`ImportCsvJob` and the chunk jobs belong to the same Laravel Batch and the
same queue. The loader remains a pending batch job while adding chunks, so
the final callbacks cannot run until both discovery and processing are
complete. Redis uses a blocking pop, allowing newly dispatched jobs to be
assigned to workers that are already waiting rather than being monopolized
by the loader.

Example with a 2,500-row file, 1,000-row chunks, and four workers:

| Element | Count | Behavior |
| --- | ---: | --- |
| Import/batch | 1 | Coordinates status, errors, and file cleanup. |
| `ImportCsvJob` | 1 | Scans the file and produces three ranges. |
| `ProcessCsvChunkJob` | 3 | Process 1,000, 1,000, and 500 rows, respectively. |
| Worker | 4 | One initially runs the loader; available replicas begin processing chunks immediately. |

With 10,000 data rows and a chunk size of 1,000, exactly ten
`ProcessCsvChunkJob` jobs are produced, in addition to the single loader.
All eleven jobs belong to the same batch and are dispatched to the same
`trade-imports` queue: there is no separate queue per chunk or per worker.

```text
10,000 rows
    -> 10 byte ranges
    -> 10 ProcessCsvChunkJob
    -> 1 queue Redis: trade-imports
    -> concurrent worker pool
```

Each worker executes only one job at a time. When it finishes, it reserves the
next available job from the queue it is already listening to; it does not look
for a different "first available queue." With four workers, at most four
chunks can be processed simultaneously. During discovery, one of the four may
still be occupied by the loader, initially leaving three consumers for chunks;
once scanning finishes, the loader worker resumes consuming chunks as well.

Parallelism is dynamic: Redis assigns the next job to the first available
replica. There is no fixed relationship between the number of chunks and the
number of workers. The Laravel disk used for imports must be shared between
replicas and provide seekable streams; the `local` disk included in the stack
satisfies both requirements.

### Chunk idempotency and retries

The Redis queue provides *at-least-once* delivery: a worker may complete the
MySQL commit and stop before acknowledging the job. To prevent a subsequent
redelivery from inserting the same rows again, each chunk is uniquely
identified by:

```text
import_process_id + start_offset + end_offset
```

The corresponding row in `import_chunks` is created in the same transaction
as the trades, errors, and statistics. The database's unique constraint
ensures that even two concurrent executions of the same job can commit the
byte range only once. If the receipt already exists, the job does not need the
CSV and skips all application writes.

`import_chunks` already contains `processed_rows` and `failed_rows` for each
range. It therefore also serves as the source of live progress information.
This design prevents all workers, after inserting a child receipt, from
simultaneously attempting to upgrade the shared lock on the same parent
`import_processes` row to an exclusive lock: this was a contention point that
could cause deadlocks with many concurrent chunks. The chunk transaction also
allows up to five immediate retries for transient deadlocks that may still
occur on analytics aggregates. The three job attempts with backoff remain the
outer recovery mechanism.

Redis invalidation must occur after the MySQL commit. The receipt therefore
stores the affected instruments and `cache_invalidated_at`: if the worker
stops between the commit and invalidation, the retry completes only this step.
A possible double increment of the cache version is harmless, while trades
and aggregates are never duplicated.

`ProcessCsvChunkJob` allows three attempts in total, with delays of 5 and 30
seconds after the first two failures. A validation error on an individual row
does not trigger a retry: the row is saved in `import_errors` and chunk
processing continues. `REDIS_QUEUE_RETRY_AFTER=900` instead applies to a worker
that has disappeared without releasing the job and remains greater than the
worker timeout of 600 seconds. After a definitive failure, the batch is
cancelled: the loader stops producing new chunks, and chunks that have not yet
started exit without performing writes. A chunk that has already been
committed may still complete any pending cache invalidation.

The possible import states are therefore:

```text
pending -> processing -> completed
                      -> completed_with_errors
                      -> failed
```

### Analytics reads

`GET /api/instruments/{instrument}/stats` follows an optimized read path:

1. the Form Request validates the time range and resolution;
2. `InstrumentsStatsAction` generates a deterministic key based on the
   instrument, cache version, `from`, `to`, and `group_by`;
3. Redis returns the response if it is cached;
4. on a cache miss, `InstrumentsStatsService` queries `instrument_statistics`,
   applying the filters directly in SQL;
5. the result is transformed by calculating the VWAP and cached for ten minutes.

VWAP is calculated as:

```text
price_volume_sum / total_volume
```

## Code organization

| Path | Role |
| --- | --- |
| `routes/api.php` | REST route definitions. |
| `app/Http/Controllers/Api` | HTTP adaptation and JSON response construction. |
| `app/Http/Requests` | Authorization, validation, and DTO creation. |
| `app/DTO` | Immutable objects for transferring validated filters. |
| `app/Actions` | Orchestration of use cases, batches, and caching. |
| `app/Services` | Reusable application logic. |
| `app/Queries` | Construction of search queries. |
| `app/Jobs` | CSV loader and chunk processing. |
| `app/Models` | Eloquent models, casts, and relationships. |
| `database/migrations` | Database schema and indexes. |
| `database/seeders` | Idempotent initial data. |
| `database/factories` | Test data generation. |
| `tests/Feature` | HTTP, CRUD, analytics, and import tests. |
| `resources/js/pages/MarketDataDashboard.vue` | Main Vue page and panel coordination. |
| `resources/js/components` | Separate panels for CSV imports and analytics. |
| `resources/js/types` | TypeScript contracts for API responses and frontend state. |
| `resources/css/pages` | Shared dashboard styles. |

## Database

### Domain tables

#### `instruments`

Master data for financial instruments.

| Field | Notes |
| --- | --- |
| `id` | Primary key. |
| `symbol` | Unique ticker symbol. |
| `name` | Descriptive name. |
| `currency` | Currency code. |
| timestamp | `created_at`, `updated_at`. |

Indexes:

- unique index on `symbol`;
- index on `currency`.

The `Instrument` model exposes the `trades()` and `statistics()` relationships.

#### `trades`

Contains valid rows imported from CSV files.

| Field | Notes |
| --- | --- |
| `instrument_id` | Foreign key referencing `instruments`, with cascading deletion. |
| `price` | `unsignedBigInteger`. |
| `quantity` | `unsignedBigInteger`. |
| `executed_at` | Execution date and time. |
| timestamp | `created_at`, `updated_at`. |

`price` and `quantity` are integers: the project does not use floating-point
numbers for persisted data. The CSV producer must apply a consistent price
scale, such as minor currency units.

Indexes:

- composite index on `instrument_id, executed_at`, used for instrument and
  time-period queries;
- single-column index on `executed_at`, useful for time-based scans across
  instruments.

#### `import_processes`

Tracks the lifecycle of each import:

- optional user;
- CSV disk and path;
- status;
- total, successfully processed, and failed rows;
- timestamps.

#### `import_errors`

Contains the following for each rejected row:

- reference to the import;
- original row number;
- errors in JSON;
- raw data in JSON.

Deleting an `ImportProcess` also deletes its associated errors through a
cascade.

#### `import_chunks`

Stores idempotency receipts for completed byte ranges:

- unique identity consisting of the import, start offset, and end offset;
- first row and number of rows included in the chunk;
- counts of valid and invalid rows;
- instruments whose cache must be invalidated;
- MySQL completion and Redis invalidation timestamps.

The receipt is committed atomically with the chunk data. Deleting an
`ImportProcess` also deletes its associated receipts through a cascade.

#### `instrument_statistics`

Aggregation table queried by the analytics endpoint.

The logical key is unique across:

```text
instrument_id + period + resolution
```

Supported resolutions are `hour`, `day`, and `month`. For each bucket, the
following values are stored:

- trade count;
- total volume;
- sum of `price * volume`;
- minimum price;
- maximum price.

MySQL does not provide native materialized views: in this project, the table
acts as an application-managed materialization. `InstrumentStatisticsUpdater`
updates it within the same transaction that inserts the chunk's trades:
increments, minimums, and maximums are handled using an atomic upsert, allowing
multiple workers to update the same bucket without overwriting each other's
changes.

### Infrastructure tables

Laravel migrations also create:

- `users`, `password_reset_tokens`, `sessions`;
- `cache`, `cache_locks`, available as a fallback;
- `jobs`, `failed_jobs`;
- `job_batches`, used by Laravel to coordinate batches even when the actual
  queue is Redis.

### Migrations, seeders, and factories

Migrations are ordered to respect all foreign keys and are compatible with
both MySQL 8.4 and the SQLite database used in tests.

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan migrate:status
```

The main seeder creates a test user and ten instruments. Seeding is idempotent
and can be run again:

```bash
docker compose exec app php artisan db:seed
```

To completely recreate the database:

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> `migrate:fresh` deletes all tables and all data in the configured database.
> Do not use it in an environment containing data that must be retained.

## REST API

Local base URL:

```text
http://localhost:8080/api
```

The APIs currently do not require authentication. They are suitable for a
development or review environment, not for public exposure without additional
controls.

### Endpoints

| Method | Endpoint | Description | Success |
| --- | --- | --- | --- |
| `GET` | `/instruments` | Paginated, filterable list. | `200` |
| `POST` | `/instruments` | Creates an instrument. | `201` |
| `GET` | `/instruments/{instrument}` | Retrieves details through model binding. | `200` |
| `PUT/PATCH` | `/instruments/{instrument}` | Updates an instrument. | `200` |
| `DELETE` | `/instruments/{instrument}` | Deletes an instrument and related data. | `204` |
| `POST` | `/trades/import` | Starts an asynchronous CSV import. | `202` |
| `GET` | `/trades/demo-csv` | Generates a sample CSV with the current instrument IDs. | `200` |
| `GET` | `/trade-imports/{importProcess}` | Returns import status, progress, and errors. | `200` |
| `GET` | `/instruments/{instrument}/stats` | Retrieves pre-aggregated analytics. | `200` |

Validation errors return `422`; a resource that cannot be found returns `404`.

### Searching instruments

Available parameters for `GET /instruments`:

| Parameter | Constraints | Default |
| --- | --- | --- |
| `search` | string, maximum 100 characters; searches `symbol` and `name` | none |
| `per_page` | integer between 1 and 100 | `15` |
| `order_by` | `id`, `symbol`, `name`, `created_at` | database order |
| `direction` | `asc`, `desc` | `asc` if `order_by` is present |

Example:

```bash
curl "http://localhost:8080/api/instruments?search=Apple&per_page=10&order_by=symbol&direction=asc"
```

### Creating and updating instruments

Creation payload:

```json
{
  "symbol": "AAPL",
  "name": "Apple Inc.",
  "currency": "USD"
}
```

`symbol` and `currency` are normalized to uppercase. `symbol` is validated for
uniqueness. Updates accept partial subsets of the same fields with `PATCH`.

### Trade import

The request is `multipart/form-data` and must contain the `file` field.

Constraints:

- CSV or TXT file extension/MIME type;
- default maximum size of 512 MB;
- exact header in the same order:

```csv
instrument_id,price,quantity,executed_at
```

Valid example:

```csv
instrument_id,price,quantity,executed_at
43,18950,25,2026-07-29 10:30:00
43,18975,10,2026-07-29 10:31:00
```

`instrument_id`, `price`, and `quantity` must be positive integers, and the
instrument must exist. An invalid row does not block the other rows in the
same file: it is stored in `import_errors`. The ID `43` here is only an example:
always use one of the IDs returned by `GET /api/instruments`, since an
auto-incrementing ID is not a stable identifier across different databases.

Example request:

```bash
curl -X POST \
  -F "file=@trades.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

Initial response:

```json
{
  "id": 1,
  "status": "pending",
  "message": "Trade import initiated successfully"
}
```

Maximum size, job granularity, and parallelism can be configured in `.env`:

```dotenv
TRADE_IMPORT_MAX_UPLOAD_SIZE_KB=524288
TRADE_IMPORT_CHUNK_SIZE=1000
TRADE_IMPORT_QUEUE=trade-imports
TRADE_IMPORT_WORKERS=4
REDIS_QUEUE_BLOCK_FOR=5
```

Nginx and PHP-FPM accept up to 512 MB in the included Docker configuration.
If the Laravel limit is increased further, `client_max_body_size`,
`upload_max_filesize`, and `post_max_size` must also be adjusted.

The import completes in the background. Its status is persisted in
`import_processes` and can be retrieved through:

```bash
curl http://localhost:8080/api/trade-imports/1
```

Example during processing:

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

During initial discovery, `total_rows` is not yet final and `progress` may
be `null`; in this case, the frontend displays an indeterminate progress bar.
The endpoint returns at most the first 25 `ImportError` records to avoid
transferring an increasing amount of data with each poll. `errors_truncated`
indicates whether additional rejected rows exist. The UI table is not limited
to this preview: it retrieves errors 20 at a time through the dedicated
paginated endpoint:

```bash
curl "http://localhost:8080/api/trade-imports/1/errors?page=1&per_page=20"
```

`page` must be at least `1`; `per_page` can range from `1` to `100`. The
response contains rows in `data` and the metadata `current_page`, `last_page`,
`per_page`, `total`, `from`, and `to` in `meta`. An index on
`(import_process_id, row_number, id)` supports filtering and ordering without
scanning errors belonging to other imports.

Live values are not read from the consolidated `import_processes` counters:
a query aggregates `processed_rows`, `failed_rows`, and the number of receipts
in `import_chunks`. The process row is updated only once, in the batch's
terminal callback.

`POST /trades/import` is rate-limited to a maximum of five requests per minute
per client.

### Analytics

Parameters for `GET /instruments/{instrument}/stats`:

| Parameter | Constraints | Default |
| --- | --- | --- |
| `from` | date or datetime | no lower bound |
| `to` | date or datetime, greater than or equal to `from` | no upper bound |
| `group_by` | `hour`, `day`, `month` | `day` |

For a date without a time component, `from` represents the beginning of the
day and `to` represents the end of the day.

Example:

```bash
curl "http://localhost:8080/api/instruments/1/stats?from=2026-07-01&to=2026-07-31&group_by=day"
```

Example response:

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

Before an instrument's first import, `statistics` is an empty array.
Subsequent imports automatically create or update the affected buckets.

## Web interface for testing

The Vue home page at <http://localhost:8080> provides a complete, deliberately
simple manual testing workflow:

1. displays the IDs and symbols of instruments present in the database;
2. accepts a CSV file through a multipart upload;
3. starts the asynchronous import;
4. polls `GET /api/trade-imports/{id}` every second;
5. displays status, percentage, valid rows, rejected rows, and completed chunks;
6. displays rows recorded in `import_errors` with pagination;
7. refreshes the analytics dashboard when the import completes;
8. allows filtering by instrument, `from`, `to`, and `hour`, `day`, or `month`
   grouping.

The **Download demo CSV** link (labeled **Scarica CSV demo** in the Italian
interface) calls:

```text
GET /api/trades/demo-csv
```

The file is generated on demand using the instrument IDs actually present in
the database. It therefore does not assume that the seeder IDs are `1–10`:
it continues to work after previous insertions, deletions, or reseeding.
The dataset contains 100,000 trades and produces 100 chunks with the default
configuration. It intentionally includes:

- 100 occurrences of an ID immediately following the highest existing ID;
- 66 negative quantities.

The import must therefore finish with status `completed_with_errors`, retaining
valid trades and displaying 166 rejected rows in the UI. With a chunk size of
1,000, the expected result is 99,834 valid trades across 100 `import_chunks`
receipts.

To generate a local copy using the same criteria:

```bash
docker compose exec app php scripts/generate-trades-demo.php \
  public/samples/trades-demo.csv 100000
```

The script also queries the current database. The generated file is excluded
from Git because it is reproducible and is several megabytes in size.

## Docker environment

### Exposed ports

| Host port | Service | Purpose |
| --- | --- | --- |
| `8080` | Nginx | Application and API |
| `5173` | Node/Vite | HMR and development assets |

MySQL, Redis, and PHP-FPM are accessible only from the Docker network.

### Volumes

| Volume | Contents |
| --- | --- |
| `mysql_data` | Persistent MySQL data |
| `redis_data` | Redis/AOF persistence |
| `vendor_data` | Composer dependencies shared by app and workers |
| `node_modules_data` | npm dependencies for the Node container |

The repository is bind-mounted at `/var/www`, so local changes are immediately
visible to the containers.

### Main environment variables

The complete template is available in `.env.example`. The key variables are:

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

`TRADE_IMPORT_WORKERS` determines the initial number of Compose replicas.
`REDIS_QUEUE_BLOCK_FOR` enables a blocking Redis pop and promotes immediate
chunk distribution across replicas. The included credentials are intended
exclusively for local development.

### Operational commands

```bash
# Service status
docker compose ps

# Full logs
docker compose logs -f

# CSV worker logs
docker compose logs -f worker

# Worker replica status
docker compose ps worker

# Temporarily scale the pool, for example to eight replicas
docker compose up -d --scale worker=8

# Restart workers after job changes
docker compose exec app php artisan queue:restart

# List routes
docker compose exec app php artisan route:list

# Stop without deleting data
docker compose stop

# Remove containers while retaining volumes
docker compose down
```

To also remove MySQL, Redis, and the dependencies installed in the volumes:

```bash
docker compose down -v
```

> This command permanently deletes persistent local data.

## Manual verification

### Through the web interface

1. open <http://localhost:8080>;
2. check the displayed instrument IDs;
3. download the demo CSV or select your own;
4. click **Start import** (labeled **Avvia import** in the Italian interface);
5. observe polling, the progress bar, counters, and any rejected rows;
6. select an instrument and apply the filters in the Analytics section.

### Through the CLI

#### 1. Create a CSV file

First retrieve an existing instrument ID:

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

Replace `43` with the ID obtained from the first request.

#### 2. Start the import

```bash
curl -X POST \
  -F "file=@trades.csv;type=text/csv" \
  http://localhost:8080/api/trades/import
```

The response must be `202` with an import ID.

#### 3. Poll the status and observe the worker pool

```bash
curl http://localhost:8080/api/trade-imports/1
```

```bash
docker compose logs --tail=50 worker
```

`ImportCsvJob` and at least one `ProcessCsvChunkJob` should appear as completed.
With a file larger than a single chunk, jobs may appear in the logs of
multiple replicas.

#### 4. Verify the database

```bash
docker compose exec mysql \
  mysql -ularavel -psecret laravel \
  -e "SELECT COUNT(*) AS trades FROM trades; SELECT id,status,total_rows,processed_rows,failed_rows FROM import_processes ORDER BY id DESC LIMIT 1;"
```

## Testing and quality gates

### Backend

The main command is:

```bash
docker compose exec app composer test
```

It runs the following in order:

1. clears the configuration cache;
2. runs Laravel Pint in check mode;
3. runs PHPStan/Larastan at level 7 with a dedicated memory limit;
4. runs the Pest test suite.

The Feature test suite enforces the SQLite `:memory:` connection directly in
`TestCase`, in addition to the configuration in `phpunit.xml`. This prevents
`RefreshDatabase` from modifying MySQL even when the container exposes `DB_*`
variables.

Current functional coverage:

- effective isolation of the test database;
- home page;
- instrument pagination and search;
- CRUD and route model binding;
- duplicate symbols and normalization;
- analytics, time filters, and resolutions;
- inclusive date-only upper bound;
- CSV imports with valid and invalid rows;
- polling endpoint with partial progress, counters, and error preview;
- live progress aggregation from receipts, without concurrent updates to the
  parent `import_processes` row;
- generation of the demo CSV using instrument IDs actually present in the database;
- lazy iteration beyond the boundary of a single chunk;
- chunk reading using byte ranges, preserving row numbers even when empty
  rows are present;
- idempotency of redelivery after commit, even when the CSV has already been
  deleted;
- recovery of cache invalidation alone after a post-commit interruption;
- incremental aggregation at `hour`, `day`, and `month` resolutions;
- analytics cache invalidation after each chunk;
- error persistence;
- batch completion and file removal;
- rejection of incorrect CSV headers.

Verified results:

```text
20 tests passed
145 assertions
PHPStan level 7: 0 errors
Pint: pass
```

### Frontend

```bash
docker compose exec node npm run lint:check
docker compose exec node npm run format:check
docker compose exec node npm run types:check
docker compose exec node npm run build
```

Verified results:

```text
ESLint: pass
Prettier: pass
Vue/TypeScript: pass
Vite build: pass
```

The following checks have also been performed:

- `composer validate --strict`;
- PHP 8.4 syntax;
- `docker compose config`;
- migrations completed on a real MySQL 8.4 instance;
- health endpoint returning HTTP `200`;
- actual import of 10,000 trades through Nginx, Redis, and a pool of four
  workers, with chunks distributed across all replicas, through to MySQL bulk
  inserts, incremental aggregate upserts, cache invalidation, and temporary
  file deletion;
- concurrent import of 100,000 rows in 100 chunks with four workers:
  `99,834` trades, `166` rejected rows, consolidated counters, and no new
  deadlocks or `failed_job` records;
- manual redelivery of the same chunk on a real MySQL instance after CSV
  cleanup: the receipt, trades, errors, counters, and aggregates remained
  unchanged;
- UI smoke test through Nginx: multipart upload, polling until
  `completed_with_errors`, preview of a rejected row, and an analytics query
  with a verified result. Temporary data was removed afterward.

## Minimal benchmark

An indicative local benchmark was performed to evaluate the effect of
parallelism while keeping the CSV file, chunk size, and database constant.
The dataset contains 100,000 rows, divided into 100 chunks of 1,000 rows;
each run starts with a clean MySQL 8.4 database and workers already running
and waiting on the queue. All runs finish with 99,834 valid trades, 166
rejected rows, and no failed jobs.

| Concurrent workers | End-to-end time | Speedup relative to 1 worker |
| ---: | ---: | ---: |
| 1 | 9.365 s | 1.00× |
| 2 | 10.394 s | 0.90× |
| 4 | 10.279 s | 0.91× |
| 8 | 12.360 s | 0.76× |

The number of jobs does not change: there are always 100 chunk jobs plus the
loader. Only the number of workers available to process them concurrently
varies. In this local test, increasing the pool size provides no benefit,
and with eight workers the execution time increases by approximately 32%.
More processes result in more concurrent transactions, connections, and
upserts on the same tables and often on the same analytics buckets: MySQL can
become the bottleneck before worker capacity can scale linearly.

SQL access alone was also measured, excluding HTTP and the Redis cache.
After a warm-up run, the daily query against `instrument_statistics` took a
median of approximately **1 ms**, compared with approximately **17 ms** to
calculate the same aggregates directly from `trades`. The execution plan for
the latter query uses the `(instrument_id, executed_at)` index, but also
requires a temporary table and sorting for the `GROUP BY`; reading
precomputed buckets avoids this work.

These figures are based on a single run per configuration in the same Docker
environment and do not constitute a capacity test. They illustrate two
principles: the number of workers should be determined through measurements
rather than increased indefinitely; the aggregation table helps keep
analytics read latency predictable.

This result does not make the queue-based architecture redundant. Queues and
chunks keep HTTP requests asynchronous, limit memory usage, isolate retries
and errors, and make progress measurable. Redis also provides
*backpressure*: it can accumulate chunks while a limited worker pool feeds
MySQL at a rate the database can sustain.

The observed contention also depends on the dataset: multiple chunks update
the same instruments and `hour`, `day`, and `month` buckets concurrently.
Parallelism is therefore a capacity that should be tuned up to the point of
saturation, not an objective to maximize without limits. If higher throughput
were required, one possible improvement would be to let chunks insert trades
and analytics deltas, consolidating the latter through a final job or in
micro-batches to reduce concurrent upserts on the same buckets.

## Role of artificial intelligence

Artificial intelligence was used as a supporting tool for project development
and review, particularly to:

- identify and fix bugs, inconsistencies, and typing or configuration issues;
- produce and organize the technical documentation;
- conduct a final code review, checking consistency across controllers,
  Actions, Services, Jobs, models, migrations, and Docker infrastructure;
- design, integrate, and run automated tests and static checks;
- verify the end-to-end CSV import workflow through Nginx, Laravel, Redis,
  workers, and MySQL.

For the Vue interface, the scope explicitly attributed to artificial
intelligence includes HTML markup and CSS styling. This attribution excludes
the application logic contained in the `<script setup>` block—uploads, REST
calls, polling, state management, and analytics filters—which constitutes
application code that must be understood, verified, and maintained directly.

AI contributions were not considered sufficient validation in themselves:
suggested changes were checked through repeatable tests, static analysis,
linting, frontend builds, and actual verification in the Docker environment.
Architectural decisions and final approval of changes remain the developer's
responsibility.

## Current limitations

- Queue observability and metrics have not yet been implemented.
- The APIs do not require authentication.
- Docker Compose is configured for development and review, with local
  credentials and debugging enabled; it is not directly a production-ready
  configuration.

## Future improvements

### Queue supervision with Laravel Horizon

The main operational improvement would be the introduction of
[Laravel Horizon](https://laravel.com/docs/13.x/horizon), which is not included
in the current deliverable. Redis, jobs, batches, and application-level
guarantees would remain unchanged; Horizon would replace the direct execution
of `queue:work` with supervisors configured in `config/horizon.php` and the
`php artisan horizon` command.

For a review committee, the relevant advantage is not just the dashboard:
Horizon makes throughput, execution times, waiting times, and failures
observable, keeps processes running, and can distribute a limited number of
workers across multiple queues according to load. By separating CSV discovery
from chunk processing in the future, a small, stable supervisor could be
assigned to the loader and a balanced pool to the chunks.

Horizon would not, however, resolve idempotency, deadlocks, bucket contention,
or MySQL connection saturation. The preceding benchmark shows why
`maxProcesses` should have a limit derived from actual measurements: worker
autoscaling is not equivalent to database autoscaling. The existing timeouts
should also remain consistent, with Horizon's timeout configured above the
job timeout of 600 seconds but below `REDIS_QUEUE_RETRY_AFTER=900` to avoid
premature redelivery.

Further natural steps would include repeated benchmarking on stable hardware,
MySQL metrics during imports, API authentication, and verification of the
analytics index with the column order `(instrument_id, resolution, period)`.
