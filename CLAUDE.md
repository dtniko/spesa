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
| Backend | PHP 8.1+ standalone (Docker), nessun framework |
| Database | PostgreSQL 16 (Docker) |
| Dati | PromoQui GraphQL API (`https://apiv3.promoqui.it`) |

## Struttura file

```
spesa/
├── docker-compose.yml          # PostgreSQL + backend PHP + frontend Vite
├── api/
│   ├── bootstrap.php           # carica .env + require di FileCache, Database, PromoQuiConnector
│   ├── index.php               # router HTTP + logica di confronto + funzioni matching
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
    │   ├── utils/
    │   │   └── image.js        # helper offerImageUrl() per CDN PromoQui
    │   └── components/
    │       ├── ShoppingList.jsx  # input + autocomplete live + chip lista (esporta anche ProductThumb)
    │       ├── ResultsView.jsx   # wrapper risultati + banner best store
    │       ├── StoreCard.jsx     # card espandibile per store + selezione alternative
    │       └── CitySearch.jsx    # autocomplete città
    ├── vite.config.js          # proxy /api → http://backend:8000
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
| GET | `/api/cities?q=...` | Autocomplete città (DB-first, fallback PromoQui) |
| GET | `/api/stores?city_id=691` | Lista store da DB (o fetch se stale) |
| GET | `/api/search?q=...&city_id=...` | Ricerca offerte per autocomplete prodotti (raggruppate per categoria, ordinate per categoria + prezzo) |
| POST | `/api/compare` | `{ city_id, items[], max_stores? }` → ranking store con candidati alternativi |

## Algoritmo di matching (index.php)

`matchScore(searchTerm, offer)` → `float 0..1`

1. Tokenizza entrambi (minuscolo, rimozione accenti, split su spazi/trattini, filtro stopword italiane)
2. Per ogni parola del termine di ricerca, cerca una corrispondenza nei token di `title + brand + description`
3. Match esatto **o** Levenshtein ≤ 1 (gestisce singolare/plurale: `pomodoro↔pomodori`) **o** prefisso ≥ 4 char
4. Score = parole_matchate / parole_cercate
5. Soglia minima: 0.5 (almeno metà delle parole deve corrispondere)

`findTopOffers(item, offers[], limit=5)` → top N offerte ordinate per score desc, poi prezzo asc.
`findBestOffer` è un alias di `findTopOffers(..., 1)`.

### Item di categoria
Gli item nella forma `[NomeCategoria]` (es. `[Latte]`) usano `findTopForCategory` invece del text-matching:
filtra le offerte per corrispondenza su `category.name` (normalizzata) e ordina per prezzo crescente.
Questo permette all'utente di cercare "il latte più economico" senza specificare un prodotto preciso.

### Risposta `/api/compare`
Ogni elemento `matched[]` include:
```json
{ "item": "pasta", "offer": { /* migliore */ }, "candidates": [ /* fino a 4 alternative */ ] }
```

## Immagini prodotti (CDN PromoQui)

- Campo DB: `images_path` = `"https://data.promoqui.it"`, `image` = `"offers/images/NNN/NNN/NNN/:FORMAT/filename.ext?ts"`
- `:FORMAT` va sostituito con `"thumb"` per i thumbnail
- Helper: `frontend/src/utils/image.js` → `offerImageUrl(imagesPath, image)`
- Le immagini possono restituire 403 da localhost; l'`onError` sul `<img>` mostra un placeholder grigio

## UI – funzionalità chiave

### Lista della spesa (ShoppingList.jsx)
- **Città prima**: il selettore città è in cima al form, prima della lista
- **Autocomplete live**: digita ≥2 char con città selezionata → fetch `/api/search` con debounce 300ms
- **Dropdown raggruppato**: risultati raggruppati per categoria (intestazione sticky verde cliccabile)
- **Due tipi di item**:
  - Prodotto specifico: chip verde pieno, aggiunto cliccando il prodotto nel dropdown
  - Categoria generica (`[Latte]`): chip bianco con bordo tratteggiato e icona 📂, aggiunto cliccando l'intestazione categoria
- **Fallback**: senza città o premendo Invio si aggiunge testo libero (text-matching normale)

### StoreCard.jsx
- Thumbnail prodotto (38px) accanto a ogni offerta trovata
- Bottone "N alt. ▼" se esistono candidati alternativi per quell'item
- Cliccando un'alternativa: si aggiorna l'offerta mostrata e il totale viene ricalcolato localmente (stato React, non re-fetch)
- Item di categoria mostrati con icona 📂 nella lista matched/unmatched

## Comandi principali

```bash
# Avvia tutto (DB + backend + frontend)
docker compose up -d

# Popola DB — accetta nome o ID
docker compose exec backend php /app/api/sync.php --city=Bolzano --force
docker compose exec backend php /app/api/sync.php --city=691 --force

# Accesso diretto al DB
docker compose exec postgres psql -U spesa -d spesa
```

App disponibile su `http://localhost:5555` (frontend) e `http://localhost:8000` (backend API).

## Avvertenze / decisioni di design

- **Non usare Yii2**: il progetto è PHP standalone. Il connector originale Yii2 è stato adattato e `Yii::$app->cache` è sostituito da `FileCache` (token) e PostgreSQL (dati).
- **Non aggiungere un framework PHP**: l'index.php fa routing manuale. Quattro route non giustificano una dipendenza.
- **Non spostare il matching nel frontend**: rimane PHP per poter essere condiviso con eventuali job batch futuri.
- **Cities GraphQL query**: il parametro di ricerca è `text` (non `search`). Es: `Cities(text: "Bolzano", limit: 20)`. Scoperto tramite introspection `__type(name: "Query")`. Bolzano = ID 691.
- **SSL disabilitato su cURL** (`CURLOPT_SSL_VERIFYPEER => false`): PromoQui non richiede verifica certificato lato client. Non cambiare senza testare prima.
- **`max_stores` default = 40**: fare 40 chiamate GraphQL (con cache) è accettabile. Alzarlo aumenta la latenza della prima chiamata.
- **`DISTINCT ON` nel `/api/search`**: la deduplicazione per titolo è nell'inner query; il sort esterno per categoria+prezzo avviene dopo. Non semplificare in una query sola — rompe l'ordinamento.
- **Item categoria `[NomeCategoria]`**: la parentesi quadra è il protocollo frontend↔backend. Non cambiare il formato senza aggiornare sia `ShoppingList.jsx` (helper `isCategoryItem`) che `index.php` (regex `preg_match('/^\[(.+)\]$/')`).
