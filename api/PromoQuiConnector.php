<?php

require_once __DIR__ . '/FileCache.php';
require_once __DIR__ . '/Database.php';

class PromoQuiConnector {
    private const BASE_URL = 'https://apiv3.promoqui.it';
    private const API_KEY  = '32d985869c12f71f1421eb47bda1b5543a337c13da8397775b677832e49698fa';
    private const CACHE_KEY_TOKEN = 'promoqui.token';

    // Staleness TTLs in seconds
    private const TTL_STORES = 86400;  // 24h
    private const TTL_OFFERS = 21600;  // 6h

    private static array $defaultHeaders = [
        'Accept-Language' => 'it-IT,it;q=0.8,en-US;q=0.5,en;q=0.3',
        'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:109.0) Gecko/20100101 Firefox/109.0',
        'Content-Type'    => 'application/json',
    ];

    private FileCache $fileCache; // used only for the JWT token
    private PDO $db;

    public function __construct() {
        $this->fileCache = new FileCache();
        $this->db        = Database::getInstance();
    }

    // ── Public API ──────────────────────────────────────────────────

    public function getStoresByCity(int $cityId = 691): array {
        if (!$this->isStale('stores', $cityId, self::TTL_STORES)) {
            return $this->loadStoresFromDb($cityId);
        }

        $stores = $this->fetchStoresFromApi($cityId);
        $this->saveStores($stores, $cityId);
        $this->updateSyncLog('stores', $cityId, count($stores));

        return $stores;
    }

    /**
     * Cerca città per nome, prima in DB poi sull'API PromoQui.
     */
    public function searchCities(string $query): array {
        if (mb_strlen($query) < 2) return [];

        // DB-first: cerca tra le città già scaricate
        $stmt = $this->db->prepare("
            SELECT id, name FROM cities
            WHERE name IS NOT NULL AND name ILIKE ?
            ORDER BY name
            LIMIT 15
        ");
        $stmt->execute(['%' . $query . '%']);
        $cached = $stmt->fetchAll();
        if (!empty($cached)) return $cached;

        // Fallback: chiedi all'API PromoQui
        $safe = str_replace(['"', '\\'], '', $query);
        $gql  = <<<GRAPHQL
        {
            Cities(text: "$safe", limit: 20) {
                data {
                    id
                    name
                }
            }
        }
        GRAPHQL;

        try {
            $response = $this->executeQuery($gql);
            $cities   = $this->pick($response, 'data.Cities.data', []);
        } catch (\Exception) {
            return [];
        }

        if (!empty($cities)) {
            $stmt = $this->db->prepare("
                INSERT INTO cities (id, name)
                VALUES (?, ?)
                ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, fetched_at = NOW()
            ");
            foreach ($cities as $c) {
                $stmt->execute([$c['id'], $c['name'] ?? null]);
            }
        }

        return $cities;
    }

    /**
     * @param bool $dbOnly  true = usa solo il DB (non chiama mai l'API).
     *                      Usato dall'endpoint compare; false = sync.php.
     */
    public function getOffersForStore(int $storeId, bool $dbOnly = false): array {
        if ($dbOnly || !$this->isStale('offers', $storeId, self::TTL_OFFERS)) {
            return $this->loadOffersFromDb($storeId);
        }

        $offers = $this->fetchOffersFromApi($storeId);
        $this->saveOffers($offers, $storeId);
        $this->updateSyncLog('offers', $storeId, count($offers));

        return $offers;
    }

    // ── DB read ─────────────────────────────────────────────────────

    private function loadStoresFromDb(int $cityId): array {
        $stmt = $this->db->prepare('
            SELECT id, city_id, name, address, phone,
                   latitude::TEXT  AS latitude,
                   longitude::TEXT AS longitude,
                   images_path, image
            FROM stores
            WHERE city_id = ?
            ORDER BY name
        ');
        $stmt->execute([$cityId]);
        return $stmt->fetchAll();
    }

    private function loadOffersFromDb(int $storeId): array {
        $stmt = $this->db->prepare('
            SELECT o.id, o.title,
                   o.price::TEXT            AS price,
                   o.expiration_date::TEXT  AS expiration_date,
                   o.state, o.description, o.images_path, o.image,
                   b.id   AS brand_id,    b.name AS brand_name,
                   c.id   AS category_id, c.name AS category_name
            FROM   offers o
            LEFT JOIN brands     b ON b.id = o.brand_id
            LEFT JOIN categories c ON c.id = o.category_id
            WHERE  o.store_id = ?
        ');
        $stmt->execute([$storeId]);

        return array_map(function (array $row): array {
            return [
                'id'              => $row['id'],
                'title'           => $row['title'],
                'price'           => $row['price'],
                'expiration_date' => $row['expiration_date'],
                'state'           => $row['state'],
                'description'     => $row['description'],
                'images_path'     => $row['images_path'],
                'image'           => $row['image'],
                'brand'           => $row['brand_id']
                    ? ['id' => (int)$row['brand_id'], 'name' => $row['brand_name']]
                    : null,
                'category'        => $row['category_id']
                    ? ['id' => (int)$row['category_id'], 'name' => $row['category_name']]
                    : null,
            ];
        }, $stmt->fetchAll());
    }

    // ── DB write ────────────────────────────────────────────────────

    private function saveStores(array $stores, int $cityId): void {
        $this->db->beginTransaction();
        try {
            // Preserva il nome se già presente; non sovrascrivere con NULL
            $this->db->prepare("
                INSERT INTO cities (id) VALUES (?)
                ON CONFLICT (id) DO UPDATE SET fetched_at = NOW()
            ")->execute([$cityId]);

            $stmt = $this->db->prepare('
                INSERT INTO stores
                    (id, city_id, name, address, phone, latitude, longitude, images_path, image, updated_at)
                VALUES
                    (:id, :city_id, :name, :address, :phone, :latitude, :longitude, :images_path, :image, NOW())
                ON CONFLICT (id) DO UPDATE SET
                    city_id     = EXCLUDED.city_id,
                    name        = EXCLUDED.name,
                    address     = EXCLUDED.address,
                    phone       = EXCLUDED.phone,
                    latitude    = EXCLUDED.latitude,
                    longitude   = EXCLUDED.longitude,
                    images_path = EXCLUDED.images_path,
                    image       = EXCLUDED.image,
                    updated_at  = NOW()
            ');

            foreach ($stores as $s) {
                $stmt->execute([
                    'id'          => $s['id'],
                    'city_id'     => $cityId,
                    'name'        => $s['name'],
                    'address'     => $s['address']     ?? null,
                    'phone'       => $s['phone']       ?? null,
                    'latitude'    => $s['latitude']    ?? null,
                    'longitude'   => $s['longitude']   ?? null,
                    'images_path' => $s['images_path'] ?? null,
                    'image'       => $s['image']       ?? null,
                ]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function saveOffers(array $offers, int $storeId): void {
        $this->db->beginTransaction();
        try {
            $brandStmt = $this->db->prepare('
                INSERT INTO brands (id, name) VALUES (?, ?)
                ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name
            ');

            $catStmt = $this->db->prepare('
                INSERT INTO categories (id, name, main_category_id, main_category_name)
                VALUES (?, ?, ?, ?)
                ON CONFLICT (id) DO UPDATE SET
                    name               = EXCLUDED.name,
                    main_category_id   = EXCLUDED.main_category_id,
                    main_category_name = EXCLUDED.main_category_name
            ');

            $offerStmt = $this->db->prepare('
                INSERT INTO offers
                    (id, store_id, title, price, expiration_date, state,
                     description, images_path, image, brand_id, category_id, updated_at)
                VALUES
                    (:id, :store_id, :title, :price, :expiration_date, :state,
                     :description, :images_path, :image, :brand_id, :category_id, NOW())
                ON CONFLICT (id, store_id) DO UPDATE SET
                    title           = EXCLUDED.title,
                    price           = EXCLUDED.price,
                    expiration_date = EXCLUDED.expiration_date,
                    state           = EXCLUDED.state,
                    description     = EXCLUDED.description,
                    images_path     = EXCLUDED.images_path,
                    image           = EXCLUDED.image,
                    brand_id        = EXCLUDED.brand_id,
                    category_id     = EXCLUDED.category_id,
                    updated_at      = NOW()
            ');

            $currentIds = [];

            foreach ($offers as $o) {
                $brandId = null;
                if (!empty($o['brand']['id'])) {
                    $brandStmt->execute([$o['brand']['id'], $o['brand']['name']]);
                    $brandId = $o['brand']['id'];
                }

                $categoryId = null;
                if (!empty($o['category']['id'])) {
                    $catStmt->execute([
                        $o['category']['id'],
                        $o['category']['name'],
                        $o['category']['main_category']['id']   ?? null,
                        $o['category']['main_category']['name'] ?? null,
                    ]);
                    $categoryId = $o['category']['id'];
                }

                $price = (isset($o['price']) && $o['price'] !== '') ? (float)$o['price'] : null;
                $expirationDate = (!empty($o['expiration_date'])) ? $o['expiration_date'] : null;

                $offerStmt->execute([
                    'id'              => $o['id'],
                    'store_id'        => $storeId,
                    'title'           => $o['title'],
                    'price'           => $price,
                    'expiration_date' => $expirationDate,
                    'state'           => $o['state']       ?? null,
                    'description'     => $o['description'] ?? null,
                    'images_path'     => $o['images_path'] ?? null,
                    'image'           => $o['image']       ?? null,
                    'brand_id'        => $brandId,
                    'category_id'     => $categoryId,
                ]);

                $currentIds[] = (int)$o['id'];
            }

            // Remove offers no longer present in the API response
            if (!empty($currentIds)) {
                $placeholders = implode(',', array_fill(0, count($currentIds), '?'));
                $this->db->prepare("
                    DELETE FROM offers
                    WHERE store_id = ? AND id NOT IN ({$placeholders})
                ")->execute(array_merge([$storeId], $currentIds));
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // ── Sync log ────────────────────────────────────────────────────

    private function isStale(string $entity, int $entityId, int $ttl): bool {
        $stmt = $this->db->prepare('
            SELECT EXTRACT(EPOCH FROM (NOW() - synced_at))::INT AS age
            FROM sync_log
            WHERE entity = ? AND entity_id = ?
        ');
        $stmt->execute([$entity, $entityId]);
        $row = $stmt->fetch();
        return !$row || $row['age'] > $ttl;
    }

    private function updateSyncLog(string $entity, int $entityId, int $itemCount): void {
        $this->db->prepare('
            INSERT INTO sync_log (entity, entity_id, item_count)
            VALUES (?, ?, ?)
            ON CONFLICT (entity, entity_id)
            DO UPDATE SET synced_at = NOW(), item_count = EXCLUDED.item_count
        ')->execute([$entity, $entityId, $itemCount]);
    }

    // ── API fetch ───────────────────────────────────────────────────

    private function fetchStoresFromApi(int $cityId): array {
        $all  = [];
        $page = 1;

        do {
            $query = <<<GRAPHQL
            {
                Stores(limit: 200, page: $page, city_id: $cityId) {
                    has_more_pages
                    data {
                        id name address phone
                        latitude longitude images_path image
                    }
                }
            }
            GRAPHQL;

            $response = $this->executeQuery($query);
            $data     = $this->pick($response, 'data.Stores', []);
            $all      = array_merge($all, $data['data'] ?? []);
            $hasMore  = $data['has_more_pages'] ?? false;
            $page++;
        } while ($hasMore && $page <= 5);

        return $all;
    }

    private function fetchOffersFromApi(int $storeId): array {
        $all  = [];
        $page = 1;

        do {
            $query = <<<GRAPHQL
            {
                Offers(limit: 200, page: $page, store_ids: [$storeId]) {
                    has_more_pages
                    data {
                        id title price expiration_date state description
                        images_path image
                        brand    { id name }
                        category { id name main_category { id name } }
                    }
                }
            }
            GRAPHQL;

            $response = $this->executeQuery($query);
            $data     = $this->pick($response, 'data.Offers', []);
            $all      = array_merge($all, $data['data'] ?? []);
            $hasMore  = $data['has_more_pages'] ?? false;
            $page++;
        } while ($hasMore && $page <= 8);

        return $all;
    }

    // ── Auth ─────────────────────────────────────────────────────────

    private function getToken(): string {
        $token = $this->fileCache->get(self::CACHE_KEY_TOKEN);
        if ($token !== false) return $token;

        $mutation = <<<GRAPHQL
        mutation Token_get(\$apiKey: String!, \$device: allowedAppEnum) {
            token: AppAuth(api_key: \$apiKey, device: \$device) {
                jwt_token
                jwt_token_expires
            }
        }
        GRAPHQL;

        $response = $this->executeRequest([
            'operationName' => 'Token_get',
            'query'         => $mutation,
            'variables'     => ['apiKey' => self::API_KEY, 'device' => 'PROMOQUI_WEB'],
        ], '/graphql/appauth');

        $token    = $this->pick($response, 'data.token.jwt_token');
        $duration = $this->pick($response, 'data.token.jwt_token_expires');

        if (!$token) throw new \Exception('Impossibile ottenere il token di autenticazione');

        $this->fileCache->set(self::CACHE_KEY_TOKEN, $token, $duration);
        return $token;
    }

    // ── HTTP helpers ─────────────────────────────────────────────────

    private function executeQuery(string $query, array $variables = [], bool $retried = false): array {
        try {
            return $this->executeRequest(array_filter([
                'query'     => $query,
                'variables' => $variables ?: null,
            ]));
        } catch (\Exception $e) {
            if (!$retried && str_contains($e->getMessage(), 'token_expired')) {
                $this->fileCache->delete(self::CACHE_KEY_TOKEN);
                return $this->executeQuery($query, $variables, true);
            }
            throw $e;
        }
    }

    private function executeRequest(array $payload, string $endpoint = '/graphql'): array {
        $headers = self::$defaultHeaders;
        if ($endpoint === '/graphql') {
            $headers['Authorization'] = 'Bearer ' . $this->getToken();
        }

        $formatted   = array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers);
        $jsonPayload = json_encode($payload);

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => self::BASE_URL . $endpoint,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array_merge($formatted, ['Content-Length: ' . strlen($jsonPayload)]),
            CURLOPT_POSTFIELDS     => $jsonPayload,
        ]);

        $response   = curl_exec($curl);
        $error      = curl_error($curl);
        $statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($response === '["token_expired"]') {
            $this->fileCache->delete(self::CACHE_KEY_TOKEN);
            throw new \Exception('token_expired');
        }

        if ($error || $statusCode !== 200) {
            throw new \Exception("Richiesta API fallita (HTTP {$statusCode}): {$error}");
        }

        $decoded = json_decode($response, true);
        if (isset($decoded['errors'])) {
            throw new \Exception('GraphQL error: ' . json_encode($decoded['errors']));
        }

        return $decoded;
    }

    private function pick(array $arr, string $path, mixed $default = null): mixed {
        foreach (explode('.', $path) as $key) {
            if (!is_array($arr) || !array_key_exists($key, $arr)) return $default;
            $arr = $arr[$key];
        }
        return $arr;
    }
}
