# market-data-ingestion

## Start del progetto

1. Clona il repository

2. Copia il file di configurazione
cp .env.example .env

3. Avvia i container
docker compose up -d --build

4. Installa le dipendenze PHP
docker compose exec app composer install

5. Genera la chiave di Laravel
docker compose exec app php artisan key:generate

6. Esegui le migration
docker compose exec app php artisan migrate

7. Popola il database con i dati iniziali
docker compose exec app php artisan db:seed

8. (Oppure, in un unico comando)
docker compose exec app php artisan migrate:fresh --seed

9. Avvia il queue worker
docker compose exec app php artisan queue:work

10. L'app è pronta
Frontend: http://localhost:8080, 
Backend API: http://localhost:8000

## Database

Per questo progetto ho creato due tabelle principali: `instruments` e `trades`.

- `instruments` include un indice univoco su `symbol` per garantire ricerche rapide per strumento e assicurare l'unicità del ticker.
- `trades` include una chiave esterna `instrument_id` verso `instruments` e un indice composto su `instrument_id` + `executed_at`.

La strategia degli indici è pensata per rendere efficienti le aggregazioni e le query temporali:

- le aggregazioni per strumento (prezzo medio ponderato, min/max, conteggio) possono utilizzare l'indice composto su `instrument_id` e `executed_at` per selezionare rapidamente le righe del trade relative a un singolo strumento.
- le query con filtro temporale (`from`, `to`) e le aggregazioni per periodo (giornaliero, mensile) beneficiano dell'indice su `executed_at`.

Non ho creato pre-aggregazioni o view materializzate direttamente in queste migrazioni, perché la logica di import e query può variare in base ai requisiti di aggiornamento; tuttavia, lo schema è pronto per aggiungere facilmente una tabella di aggregazione separata o una view materializzata in futuro se necessario.

# Quick Start Guide

## Requisiti

Assicurarsi di avere installato:

* Docker
* Docker Compose

Verificare:

```bash
docker --version
docker compose version
```

---


# Primo avvio progetto


## 1. Clonare il repository

```bash
git clone <repository-url>

cd <project-folder>
```

---

## 2. Configurare ambiente Laravel

Creare il file `.env`:

```bash
cp .env.example .env
```

Configurare le variabili principali:

```env
DB_HOST=mysql
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret

REDIS_HOST=redis
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
```

---

## 3. Build dei container

```bash
docker compose build
```

---

## 4. Avviare l'ambiente

```bash
docker compose up -d
```

Controllare lo stato:

```bash
docker compose ps
```

---

## 5. Installare dipendenze PHP

```bash
docker compose exec app composer install
```

---

## 6. Generare chiave Laravel

```bash
docker compose exec app php artisan key:generate
```

---

## 7. Creare database

```bash
docker compose exec app php artisan migrate
```

---

## 8. Installare dipendenze frontend

```bash
docker compose exec node npm install
```

---

## 9. Avviare Vue/Vite

```bash
docker compose exec node npm run dev
```

---

# Accesso applicazione

Backend/API:

```
http://localhost:8080
```

API:

```
http://localhost:8080/api
```

Frontend Vite:

```
http://localhost:5173
```

---

# Sviluppo

Avviare il progetto:

```bash
docker compose up -d
```

Avviare frontend:

```bash
docker compose exec node npm run dev
```

Visualizzare i log:

```bash
docker compose logs -f
```

Terminare:

```bash
docker compose stop
```

---

# Reset completo ambiente

⚠️ Cancella database e dati Redis.

```bash
docker compose down -v

docker compose build --no-cache

docker compose up -d
```

Poi ripetere:

```bash
docker compose exec app composer install

docker compose exec app php artisan migrate

docker compose exec node npm install
```

---

# Container principali

| Container | Responsabilità         |
| --------- | ---------------------- |
| app       | Laravel + PHP 8.4      |
| nginx     | Web server             |
| mysql     | Database               |
| redis     | Cache, sessioni e code |
| worker    | Laravel Queue Worker   |
| node      | Vue.js + Vite          |

---

## Troubleshooting rapido

Vedere container attivi:

```bash
docker compose ps
```

Log Laravel:

```bash
docker compose logs -f app
```

Log Queue Worker:

```bash
docker compose logs -f worker
```

Entrare nel container Laravel:

```bash
docker compose exec app bash
```


L'app Laravel sarà disponibile su:

- `http://localhost:8000`

Il servizio API è esposto tramite il prefisso `/api`, ad esempio:

- `GET http://localhost:8000/api/instruments`
- `POST http://localhost:8000/api/instruments`
- `GET http://localhost:8000/api/instruments/{id}`
- `PATCH http://localhost:8000/api/instruments/{id}`
- `DELETE http://localhost:8000/api/instruments/{id}`
- `POST http://localhost:8000/api/trades/import`
- `GET http://localhost:8000/api/instruments/{id}/stats`

## Testare con Postman

Per Postman usa l'URL base `http://localhost:8000/api` e imposta `Accept: application/json`.

Per `POST /api/trades/import` invia un form-data con chiave `file` e il file CSV come valore.
