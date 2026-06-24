# SpesaSmart – CLAUDE.md

Guida per Claude Code. Leggi questo file prima di toccare qualsiasi altro.

## Cos'è il progetto

App web che aiuta l'utente a trovare il supermercato più conveniente data una lista della spesa.
Confronta le promozioni attive (da PromoQui) in tutti i supermercati di una città e calcola
quale negozio copre più prodotti e al prezzo totale più basso.

## Stack

| Layer | Tecnologia |
|---|---|
| Frontend | React 18 + Vite 5, CSS plain (niente Tailwind) |
| Backend | PHP 8.1+ standalone (`php -S`), nessun framework |
| Database | PostgreSQL 16 (Docker) |
| Dati | PromoQui GraphQL API (`https://apiv3.promoqui.it`) |

## Struttura file

```
spesa/
├── docker-compose.yml          # PostgreSQL 16-alpine, porta 5432
├── api/
│   ├── bootstrap.php           # carica .env + require di FileCache, Database, PromoQuiConnector
│   ├── index.php               # router HTTP + logica di confronto (funzioni matchScore, findBestOffer…)
│   ├── sync.php                # CLI: popola/aggiorna il DB da PromoQui API (usato anche come cron)
│   ├── Database.php            # singleton PDO (legge DB_* da env, default = valori docker-compose)
│   ├── PromoQuiConnector.php   # wrapper GraphQL con persistenza su PostgreSQL
│   ├── FileCache.php           # cache su file – usata SOLO per il JWT token PromoQui
│   ├── db/
│   │   └── init.sql            # schema PostgreSQL (montato automaticamente nel container)
│   └── .env.example            # template credenziali DB
└── frontend/
    ├── src/
    │   ├── App.jsx             # stato globale, fetch /api/compare
    │   ├── App.css             # tutti gli stili (no framework CSS)
    │   └── components/
    │       ├── ShoppingList.jsx  # input lista + chip rimuovibili
    │       ├── ResultsView.jsx   # wrapper risultati + banner best store
    │       └── StoreCard.jsx     # card espandibile per store (accordeon)
    ├── vite.config.js          # proxy /api → http://localhost:8000
    └── package.json
```

## Flusso dati

```
Utente → React → POST /api/compare
                     │
                     ▼
              PromoQuiConnector
                  │         │
          DB fresco?        No → GraphQL API → upsert DB
                  │
                  ▼
         Matching algorithm
         (index.php, funzioni globali)
                  │
                  ▼
         JSON ranked results → React
```

## Database schema (chiave)

- **`sync_log`** – sostituisce il file cache per stores e offers. Ogni riga ha `(entity, entity_id, synced_at)`. `PromoQuiConnector::isStale()` confronta `synced_at` con il TTL.
- **`offers`** – PK composita `(id, store_id)`. La stessa offerta (stesso `id`) può apparire in più store della stessa catena. Una PK semplice su `id` causerebbe conflitti.
- **`brands` / `categories`** – entità globali, condivise tra store.
- **`FileCache`** – usata SOLO per il JWT token PromoQui (dura minuti, non vale la pena metterlo in DB).

### TTL
| Entità | TTL |
|---|---|
| Stores per città | 24h |
| Offers per store | 6h |

## API endpoints (backend PHP)

| Metodo | Path | Descrizione |
|---|---|---|
| GET | `/api/stores?city_id=691` | Lista store da DB (o fetch se stale) |
| POST | `/api/compare` | `{ city_id, items[], max_stores? }` → ranking store |

## Algoritmo di matching (index.php)

`matchScore(searchTerm, offer)` → `float 0..1`

1. Tokenizza entrambi (minuscolo, rimozione accenti, split su spazi/trattini, filtro stopword italiane)
2. Per ogni parola del termine di ricerca, cerca una corrispondenza nei token di `title + brand + description`
3. Match esatto **o** Levenshtein ≤ 1 (gestisce singolare/plurale: `pomodoro↔pomodori`) **o** prefisso ≥ 4 char
4. Score = parole_matchate / parole_cercate
5. Soglia minima: 0.5 (almeno metà delle parole deve corrispondere)

`findBestOffer(item, offers[])` → offerta con score massimo; a parità di score, vince il prezzo più basso.

## Comandi principali

```bash
# Avvia DB
docker compose up -d

# Popola DB — accetta nome o ID
php api/sync.php --city=Bolzano --force
php api/sync.php --city=691 --force

# Backend
php -S localhost:8000 -t api

# Frontend dev
cd frontend && npm run dev
```

## Avvertenze / decisioni di design

- **Non usare Yii2**: il progetto è PHP standalone. Il connector originale Yii2 è stato adattato e `Yii::$app->cache` è sostituito da `FileCache` (token) e PostgreSQL (dati).
- **Non aggiungere un framework PHP**: l'index.php fa routing manuale. Tre route non giustificano una dipendenza.
- **Non spostare il matching nel frontend**: rimane PHP per poter essere condiviso con eventuali job batch futuri.
- **Cities GraphQL query**: il parametro di ricerca è `text` (non `search`). Es: `Cities(text: "Bolzano", limit: 20)`. Scoperto tramite introspection `__type(name: "Query")`. Bolzano = ID 691.
- **SSL disabilitato su cURL** (`CURLOPT_SSL_VERIFYPEER => false`): PromoQui non richiede verifica certificato lato client. Non cambiare senza testare prima.
- **`max_stores` default = 40**: fare 40 chiamate GraphQL (con cache) è accettabile. Alzarlo aumenta la latenza della prima chiamata.
