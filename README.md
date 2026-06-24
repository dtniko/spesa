# SpesaSmart

Trova il supermercato più conveniente per la tua lista della spesa, confrontando le promozioni attive in tempo reale tramite [PromoQui](https://www.promoqui.it).

![schema](https://img.shields.io/badge/PHP-8.1+-777BB4?logo=php) ![schema](https://img.shields.io/badge/React-18-61DAFB?logo=react) ![schema](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql)

---

## Come funziona

1. Inserisci i prodotti che vuoi comprare (es. *pasta*, *latte*, *pomodori*)
2. L'app recupera le promozioni attive in tutti i supermercati della tua città
3. Abbina ogni prodotto all'offerta migliore di ogni negozio
4. Mostra la classifica: prima i supermercati con più prodotti in offerta, poi il prezzo totale più basso

---

## Requisiti

| Strumento | Versione minima |
|---|---|
| PHP | 8.1 (con estensioni `pdo_pgsql`, `curl`) |
| Docker / Docker Compose | qualsiasi versione recente |
| Node.js | 18+ |

---

## Setup iniziale

```bash
# 1. Avvia il database
docker compose up -d

# 2. Popola il DB con store e offerte (prima volta)
php api/sync.php --city=691

# 3. Avvia il backend PHP (terminale separato)
php -S localhost:8000 -t api

# 4. Avvia il frontend (terminale separato)
cd frontend
npm install
npm run dev
```

Apri `http://localhost:5173`.

---

## Comandi chiave

### Sync database

Scarica store e offerte da PromoQui e li salva in PostgreSQL.

```bash
# Sync della città default (Bolzano, ID 691)
php api/sync.php

# Per nome (il nome viene risolto via API e salvato in DB)
php api/sync.php --city=Bolzano

# Sync forzato: ignora il TTL e richiede tutto da API
php api/sync.php --city=Bolzano --force

# Più città (nome o ID, anche misti)
php api/sync.php --city=Bolzano,Milano,Roma
php api/sync.php --city=691,234,501

# Limita agli N store (utile per testare velocemente)
php api/sync.php --city=Bolzano --max-stores=10

# Tutte le opzioni insieme
php api/sync.php --city=Bolzano --force --max-stores=50
```

Output di esempio:

```
[2026-06-08 14:30:01] SpesaSmart sync avviato
[2026-06-08 14:30:01] Città: 691
[2026-06-08 14:30:01] ────────────────────────────────────────────────────────────
[2026-06-08 14:30:02] Città 691
[2026-06-08 14:30:03]   42 store da sincronizzare
[2026-06-08 14:30:04]   [1/42] Esselunga Via Roma                          187 offerte
[2026-06-08 14:30:05]   [2/42] Conad Centro                                 94 offerte
...
[2026-06-08 14:31:45] ────────────────────────────────────────────────────────────
[2026-06-08 14:31:45] Completato in 103.2s
[2026-06-08 14:31:45] Store: 42 | Offerte totali: 3847 | Errori: 0
```

Il secondo sync è istantaneo perché i dati sono già in DB (TTL: 24h per store, 6h per offerte).

---

### Cron job

Per tenere il database aggiornato automaticamente, aggiungi una riga a `crontab -e`:

```cron
# Aggiorna offerte ogni 6 ore
0 */6 * * * cd /var/www/spesa && php api/sync.php --city=Bolzano >> storage/logs/sync.log 2>&1
```

Su Windows (Task Scheduler) puoi usare questo comando:

```
php C:\www\spesa\api\sync.php --city=691
```

---

### Backend

```bash
# Avvia il server PHP sulla porta 8000
php -S localhost:8000 -t api
```

| Endpoint | Metodo | Descrizione |
|---|---|---|
| `/api/stores?city_id=691` | GET | Lista store (da DB o API se stale) |
| `/api/compare` | POST | `{ city_id, items[] }` → ranking supermercati |

---

### Frontend

```bash
cd frontend
npm run dev      # sviluppo (proxy /api → localhost:8000)
npm run build    # build produzione in frontend/dist/
```

---

## Configurazione database

Le credenziali di default corrispondono al `docker-compose.yml`:

| Variabile | Default |
|---|---|
| `DB_HOST` | `localhost` |
| `DB_PORT` | `5432` |
| `DB_NAME` | `spesa` |
| `DB_USER` | `spesa` |
| `DB_PASS` | `spesa_secret` |

Per personalizzarle copia `api/.env.example` in `api/.env` e modifica i valori.
Le variabili di ambiente della shell hanno priorità sul file `.env`.

---

## Architettura

```
Browser (React + Vite)
        │  /api/compare
        ▼
PHP built-in server (api/)
        │
        ├── PromoQuiConnector
        │       ├── PostgreSQL (store, offerte, brand, categorie)
        │       │       └── sync_log (TTL per ogni entità)
        │       └── FileCache  (solo JWT token)
        │
        └── PromoQui GraphQL API
                https://apiv3.promoqui.it
```

### Tabelle PostgreSQL

| Tabella | Contenuto |
|---|---|
| `cities` | Città scaricate |
| `stores` | Supermercati con coordinate |
| `brands` | Brand delle offerte |
| `categories` | Categorie prodotto |
| `offers` | Promozioni (PK composita `id + store_id`) |
| `sync_log` | Timestamp ultimo sync per entity/id |

---

## Struttura del progetto

```
spesa/
├── docker-compose.yml
├── api/
│   ├── bootstrap.php          # carica .env + require
│   ├── index.php              # router + algoritmo matching
│   ├── sync.php               # CLI populate / cron
│   ├── Database.php           # PDO singleton
│   ├── PromoQuiConnector.php  # GraphQL client + DB persistence
│   ├── FileCache.php          # cache file (solo token)
│   └── db/
│       └── init.sql           # schema
└── frontend/
    ├── src/
    │   ├── App.jsx
    │   ├── App.css
    │   └── components/
    │       ├── ShoppingList.jsx
    │       ├── ResultsView.jsx
    │       └── StoreCard.jsx
    └── vite.config.js
```
