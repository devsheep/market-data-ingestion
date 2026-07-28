# market-data-ingestion

## Database

Per questo progetto ho creato due tabelle principali: `instruments` e `trades`.

- `instruments` include un indice univoco su `symbol` per garantire ricerche rapide per strumento e assicurare l'unicità del ticker.
- `trades` include una chiave esterna `instrument_id` verso `instruments` e un indice composto su `instrument_id` + `executed_at`.

La strategia degli indici è pensata per rendere efficienti le aggregazioni e le query temporali:

- le aggregazioni per strumento (prezzo medio ponderato, min/max, conteggio) possono utilizzare l'indice composto su `instrument_id` e `executed_at` per selezionare rapidamente le righe del trade relative a un singolo strumento.
- le query con filtro temporale (`from`, `to`) e le aggregazioni per periodo (giornaliero, mensile) beneficiano dell'indice su `executed_at`.

Non ho creato pre-aggregazioni o view materializzate direttamente in queste migrazioni, perché la logica di import e query può variare in base ai requisiti di aggiornamento; tuttavia, lo schema è pronto per aggiungere facilmente una tabella di aggregazione separata o una view materializzata in futuro se necessario.

## Avvio Docker

Questo progetto è configurato per eseguire Laravel e MySQL in Docker usando Docker Compose.

- `docker compose up --build`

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
