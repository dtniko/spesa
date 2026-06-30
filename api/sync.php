#!/usr/bin/env php
<?php
/**
 * SpesaSmart – DB sync
 *
 * Popola (o aggiorna) PostgreSQL con stores e offerte da PromoQui.
 * Può essere eseguito manualmente o schedulato come cron job.
 *
 * --city accetta sia ID numerici che nomi di città:
 *   php api/sync.php --city=691
 *   php api/sync.php --city=Bolzano
 *   php api/sync.php --city=Bolzano,Milano,Roma
 *
 * Exit code: 0 = successo, 1 = uno o più errori non fatali, 2 = errore fatale
 */

require_once __DIR__ . '/bootstrap.php';

// ── CLI helpers ──────────────────────────────────────────────────────────────

function out(string $msg): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

function abort(string $msg, int $code = 2): never {
    out("ERRORE FATALE: {$msg}");
    exit($code);
}

// ── Help ─────────────────────────────────────────────────────────────────────

// Pattern regex per identificare supermercati alimentari.
// Usano \b (word boundary) per evitare falsi positivi (es. "spar" ≠ "sparkasse").
const GROCERY_PATTERNS = [
    '/\bspar\b/',           // Spar (non Sparkasse)
    '/\beurospar\b/',
    '/\bdespar\b/',
    '/\binterspar\b/',
    '/\blidl\b/',
    '/\baldi\b/',           // Aldi (non Rinaldi, Grimaldi…)
    '/\beurospin\b/',
    '/\bpenny\s+market\b/', // Penny Market (non Penny Black)
    '/\bconad\b/',
    '/\bcoop\b/',
    '/\bipercoop\b/',
    '/\bunicoop\b/',
    '/\besselunga\b/',
    '/\bcarrefour\b/',
    '/\bauchan\b/',
    '/\bbennet\b/',
    '/\bpam\b/',
    '/\biperal\b/',
    '/\bsigma\b/',
    '/\bsimply\b/',
    '/\bfamila\b/',
    '/\bmigross\b/',
    '/\bnaturasì\b/',
    '/\bnaturasi\b/',
    '/\bprix\b/',
    '/\bmpreis\b/',
    '/\btodis\b/',
    '/\btuodì\b/',
    '/\btuodi\b/',
    '/\bmd\s+super/i',
    '/supermercato/i',
    '/\balimentari\b/i',
];

function isGroceryStore(string $name): bool {
    foreach (GROCERY_PATTERNS as $pattern) {
        if (preg_match($pattern, mb_strtolower($name))) return true;
    }
    return false;
}

$opts = getopt('', ['city:', 'force', 'max-stores:', 'grocery-only', 'help']);

if (isset($opts['help'])) {
    echo <<<HELP
SpesaSmart – sync PromoQui → PostgreSQL

Uso:  php api/sync.php [opzioni]

Opzioni:
  --city=NOME_O_ID[,...]  Città (nome o ID). Default: 691 (Bolzano)
  --force                 Ignora il TTL e forza il refresh da API
  --grocery-only          Sincronizza solo i supermercati alimentari
  --max-stores=N          Limita il numero di store per città (utile per test)
  --help                  Mostra questo messaggio

Esempi:
  php api/sync.php
  php api/sync.php --city=Bolzano --grocery-only
  php api/sync.php --city=Bolzano --force --grocery-only
  php api/sync.php --city=Bolzano,Milano,Roma --max-stores=50
  php api/sync.php --city=691,234

Cron (ogni 6 ore):
  0 */6 * * * cd /var/www/spesa && php api/sync.php --city=Bolzano --grocery-only >> storage/logs/sync.log 2>&1

HELP;
    exit(0);
}

// ── Connessione DB ───────────────────────────────────────────────────────────

try {
    $db        = Database::getInstance();
    $connector = new PromoQuiConnector();
} catch (\Exception $e) {
    abort('Impossibile connettersi al database: ' . $e->getMessage());
}

// ── Risoluzione città (nome → ID) ────────────────────────────────────────────

$force       = isset($opts['force']);
$groceryOnly = isset($opts['grocery-only']);
$maxStores   = isset($opts['max-stores']) ? (int)$opts['max-stores'] : PHP_INT_MAX;
$cityArgs  = array_map('trim', explode(',', $opts['city'] ?? '691'));

$cities = []; // [['id' => int, 'name' => string], ...]

foreach ($cityArgs as $arg) {
    if (ctype_digit($arg)) {
        // ID numerico: cerca il nome in DB, se non c'è usa l'ID come etichetta
        $row = $db->prepare("SELECT id, name FROM cities WHERE id = ?");
        $row->execute([(int)$arg]);
        $found = $row->fetch();
        $cities[] = $found ?: ['id' => (int)$arg, 'name' => "ID {$arg}"];
    } else {
        // Nome: cerca in PromoQui e salva in DB (searchCities persiste automaticamente)
        out("Ricerca città \"{$arg}\"…");
        $results = $connector->searchCities($arg);

        if (empty($results)) {
            abort("Nessuna città trovata per \"{$arg}\". Controlla il nome o usa l'ID numerico.");
        }

        // Preferisci match esatto, altrimenti prendi il primo risultato
        $match = null;
        foreach ($results as $r) {
            if (mb_strtolower($r['name']) === mb_strtolower($arg)) {
                $match = $r;
                break;
            }
        }
        $match = $match ?? $results[0];

        if (mb_strtolower($match['name']) !== mb_strtolower($arg)) {
            out("  Nessun match esatto — uso \"{$match['name']}\" (ID {$match['id']})");
            out("  Risultati disponibili: " . implode(', ', array_column($results, 'name')));
        }

        $cities[] = $match;
    }
}

// ── Main sync ────────────────────────────────────────────────────────────────

$startTime   = microtime(true);
$totalStores = 0;
$totalOffers = 0;
$errors      = [];

$cityLabels = array_map(fn($c) => "{$c['name']} (ID {$c['id']})", $cities);
out('SpesaSmart sync avviato');
$flags = array_filter(['--force' => $force, '--grocery-only' => $groceryOnly], fn($v) => $v);
out('Città: ' . implode(', ', $cityLabels) . ($flags ? ' [' . implode(' ', array_keys($flags)) . ']' : ''));
out(str_repeat('─', 60));

foreach ($cities as $city) {
    $cityId   = $city['id'];
    $cityName = $city['name'];

    out("{$cityName} (ID {$cityId})");

    if ($force) {
        $db->prepare("DELETE FROM sync_log WHERE entity = 'stores' AND entity_id = ?")->execute([$cityId]);

        $stmt = $db->prepare("SELECT id FROM stores WHERE city_id = ?");
        $stmt->execute([$cityId]);
        $existingIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($existingIds)) {
            $ph = implode(',', array_fill(0, count($existingIds), '?'));
            $db->prepare("DELETE FROM sync_log WHERE entity = 'offers' AND entity_id IN ({$ph})")
               ->execute($existingIds);
        }
        out('  Cache invalidata (--force)');
    }

    try {
        $stores = $connector->getStoresByCity($cityId);
    } catch (\Exception $e) {
        $msg      = "Impossibile ottenere gli store: " . $e->getMessage();
        $errors[] = "[{$cityName}] {$msg}";
        out("  [ERRORE] {$msg}");
        continue;
    }

    if ($groceryOnly) {
        $before = count($stores);
        $stores = array_values(array_filter($stores, fn($s) => isGroceryStore($s['name'])));
        out(sprintf('  Filtro grocery: %d → %d store', $before, count($stores)));
    }

    $stores       = array_slice($stores, 0, $maxStores);
    $totalStores += count($stores);
    out(sprintf('  %d store da sincronizzare', count($stores)));

    foreach ($stores as $i => $store) {
        $label = sprintf('[%d/%d] %-45s', $i + 1, count($stores), mb_substr($store['name'], 0, 45));

        if ($force) {
            $db->prepare("DELETE FROM sync_log WHERE entity = 'offers' AND entity_id = ?")
               ->execute([$store['id']]);
        }

        try {
            $offers       = $connector->getOffersForStore($store['id']);
            $totalOffers += count($offers);
            out(sprintf('  %s %4d offerte', $label, count($offers)));
        } catch (\Exception $e) {
            $msg      = "Store {$store['id']} ({$store['name']}): " . $e->getMessage();
            $errors[] = $msg;
            out("  {$label} [ERRORE] " . $e->getMessage());
        }
    }
}

// ── Summary ──────────────────────────────────────────────────────────────────

$elapsed = round(microtime(true) - $startTime, 1);

out(str_repeat('─', 60));
out("Completato in {$elapsed}s");
out("Store: {$totalStores} | Offerte: {$totalOffers} | Errori: " . count($errors));

if (!empty($errors)) {
    out('Errori rilevati:');
    foreach ($errors as $err) {
        out("  • {$err}");
    }
    exit(1);
}

exit(0);
