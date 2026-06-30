<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

$path   = preg_replace('#^/api#', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$path   = rtrim($path, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET' && $path === '/cities') {
        $q         = trim($_GET['q'] ?? '');
        $connector = new PromoQuiConnector();
        $cities    = $connector->searchCities($q);
        echo json_encode(['cities' => $cities]);

    } elseif ($method === 'GET' && $path === '/stores') {
        $cityId    = (int)($_GET['city_id'] ?? 691);
        $connector = new PromoQuiConnector();
        $stores    = $connector->getStoresByCity($cityId);
        echo json_encode(['success' => true, 'stores' => $stores, 'count' => count($stores)]);

    } elseif ($method === 'GET' && $path === '/search') {
        $q      = trim($_GET['q'] ?? '');
        $cityId = (int)($_GET['city_id'] ?? 0);

        if (mb_strlen($q) < 2 || !$cityId) {
            echo json_encode(['results' => []]);
            exit;
        }

        $db   = Database::getInstance();
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';

        $stmt = $db->prepare("
            SELECT id, title, price, images_path, image, brand_name, category_name
            FROM (
                SELECT DISTINCT ON (LOWER(o.title))
                    o.id, o.title, o.price::TEXT, o.images_path, o.image,
                    b.name AS brand_name,
                    c.name AS category_name
                FROM   offers o
                LEFT JOIN brands     b ON b.id = o.brand_id
                LEFT JOIN categories c ON c.id = o.category_id
                WHERE  o.store_id IN (SELECT id FROM stores WHERE city_id = ?)
                  AND  (o.title ILIKE ? OR o.brand_id IN (SELECT id FROM brands WHERE name ILIKE ?))
                  AND  (o.state IS NULL OR o.state != 'expired')
                  AND  (o.expiration_date IS NULL OR o.expiration_date >= CURRENT_DATE)
                ORDER  BY LOWER(o.title), o.price ASC NULLS LAST
            ) t
            ORDER BY t.category_name ASC NULLS LAST, t.price::NUMERIC ASC NULLS LAST
            LIMIT  12
        ");
        $stmt->execute([$cityId, $like, $like]);
        $rows = $stmt->fetchAll();

        echo json_encode(['results' => $rows]);

    } elseif ($method === 'POST' && $path === '/sync') {
        $script = 'php ' . escapeshellarg(__DIR__ . '/sync.php');
        exec("$script --city=691 --force --grocery-only > /tmp/spesa_sync.log 2>&1 &");

        echo json_encode([
            'success' => true,
            'message' => 'Sincronizzazione avviata in background.',
        ]);

    } elseif ($method === 'POST' && $path === '/compare') {
        $body      = json_decode(file_get_contents('php://input'), true) ?? [];
        $cityId    = (int)($body['city_id'] ?? 691);
        $maxStores = min((int)($body['max_stores'] ?? 40), 60);
        $items     = array_values(array_filter(
            array_map('trim', $body['items'] ?? []),
            fn($i) => mb_strlen($i) >= 2
        ));

        if (empty($items)) {
            http_response_code(400);
            echo json_encode(['error' => 'Inserisci almeno un prodotto nella lista della spesa']);
            exit;
        }

        $connector = new PromoQuiConnector();
        $stores    = array_slice($connector->getStoresByCity($cityId), 0, $maxStores);

        $results = [];
        foreach ($stores as $store) {
            $offers       = $connector->getOffersForStore($store['id'], dbOnly: true);
            $activeOffers = filterActiveOffers($offers);

            $matched   = [];
            $unmatched = [];

            foreach ($items as $item) {
                if (preg_match('/^\[(.+)\]$/', $item, $m)) {
                    $top = findTopForCategory($m[1], $activeOffers, 5);
                } else {
                    $top = findTopOffers($item, $activeOffers, 5);
                }
                if (!empty($top)) {
                    $matched[] = ['item' => $item, 'offer' => $top[0], 'candidates' => array_slice($top, 1)];
                } else {
                    $unmatched[] = $item;
                }
            }

            if (empty($matched)) continue;

            $totalPrice = array_sum(array_map(fn($m) => (float)($m['offer']['price'] ?? 0), $matched));

            $results[] = [
                'store'            => $store,
                'matched_count'    => count($matched),
                'total_items'      => count($items),
                'total_price'      => round($totalPrice, 2),
                'coverage_percent' => round(count($matched) / count($items) * 100),
                'matched'          => $matched,
                'unmatched'        => $unmatched,
            ];
        }

        usort($results, function ($a, $b) {
            if ($a['matched_count'] !== $b['matched_count']) {
                return $b['matched_count'] - $a['matched_count'];
            }
            return $a['total_price'] <=> $b['total_price'];
        });

        echo json_encode([
            'success'              => true,
            'results'              => $results,
            'total_stores_checked' => count($stores),
            'items_count'          => count($items),
        ]);

    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint non trovato']);
    }

} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// ---------------------------------------------------------------------------
// Matching helpers
// ---------------------------------------------------------------------------

function filterActiveOffers(array $offers): array {
    $today = date('Y-m-d');
    return array_values(array_filter($offers, function ($offer) use ($today) {
        if (isset($offer['state']) && $offer['state'] === 'expired') return false;
        if (!empty($offer['expiration_date']) && $offer['expiration_date'] < $today) return false;
        return true;
    }));
}

function normalizeText(string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    $from = ['à','è','é','ì','ò','ù','á','ê','î','ô','û','ä','ö','ü'];
    $to   = ['a','e','e','i','o','u','a','e','i','o','u','a','o','u'];
    return str_replace($from, $to, $text);
}

function tokenize(string $text): array {
    $text      = normalizeText($text);
    $words     = preg_split('/[\s\-\/\,\.\'\"\(\)]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $stopwords = ['di','il','la','le','lo','gli','i','un','una','uno','e','a','in',
                  'con','su','per','del','della','dei','delle','degli','dal','dalla',
                  'dai','dalle','dagli','al','alla','ai','alle','agli','nel','nella',
                  'nei','nelle','negli','da','gr','ml','kg','lt','cl','pz','cf','x'];
    return array_values(array_filter($words, fn($w) => mb_strlen($w) >= 2 && !in_array($w, $stopwords)));
}

function wordsMatch(string $a, string $b): bool {
    if ($a === $b) return true;
    $la = mb_strlen($a);
    $lb = mb_strlen($b);
    if ($la < 3 || $lb < 3) return false;
    // Levenshtein ≤ 1 solo per parole ≥ 5 char (evita "pane"↔"pate", "sale"↔"vale")
    if ($la >= 5 && $lb >= 5 && abs($la - $lb) <= 1 && levenshtein($a, $b) <= 1) return true;
    // Prefix match: "pasta" matches "pastasciutta" (min 5 char per evitare falsi positivi)
    $minLen = min($la, $lb);
    if ($minLen >= 5 && (str_starts_with($a, substr($b, 0, $minLen)) || str_starts_with($b, substr($a, 0, $minLen)))) {
        return true;
    }
    return false;
}

function matchScore(string $searchTerm, array $offer): float {
    $searchTokens = tokenize($searchTerm);
    if (empty($searchTokens)) return 0.0;

    $offerText   = ($offer['title'] ?? '') . ' '
                 . ($offer['brand']['name'] ?? '') . ' '
                 . ($offer['description'] ?? '');
    $offerTokens = tokenize($offerText);

    $matches = 0;
    foreach ($searchTokens as $sw) {
        foreach ($offerTokens as $ow) {
            if (wordsMatch($sw, $ow)) {
                $matches++;
                break;
            }
        }
    }

    return $matches / count($searchTokens);
}

function findBestOffer(string $item, array $offers): ?array {
    $top = findTopOffers($item, $offers, 1);
    return $top[0] ?? null;
}

function findTopForCategory(string $categoryName, array $offers, int $limit = 5): array {
    $norm = normalizeText($categoryName);
    $candidates = array_filter($offers, function ($offer) use ($norm) {
        $offerCat = normalizeText($offer['category']['name'] ?? '');
        return $offerCat === $norm
            || str_starts_with($offerCat, $norm)
            || str_starts_with($norm, $offerCat);
    });

    usort($candidates, fn($a, $b) =>
        ($a['price'] ?? PHP_FLOAT_MAX) <=> ($b['price'] ?? PHP_FLOAT_MAX)
    );

    return array_slice(array_values($candidates), 0, $limit);
}

function findTopOffers(string $item, array $offers, int $limit = 5): array {
    $candidates = [];

    foreach ($offers as $offer) {
        $score = matchScore($item, $offer);
        if ($score >= 0.5) {
            $candidates[] = array_merge($offer, ['_score' => round($score, 2)]);
        }
    }

    usort($candidates, function ($a, $b) {
        if ($a['_score'] !== $b['_score']) return $b['_score'] <=> $a['_score'];
        return ($a['price'] ?? PHP_FLOAT_MAX) <=> ($b['price'] ?? PHP_FLOAT_MAX);
    });

    return array_slice($candidates, 0, $limit);
}
