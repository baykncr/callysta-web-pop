<?php

namespace App\Services;

use App\Models\Kelurahan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PDO;
use Throwable;

class WilayahLookupService
{
    private const PHOTON_API_URL = 'https://photon.komoot.io/api/';

    /**
     * Purwokerto / Banyumas center coordinates for geo-biasing POI search results.
     */
    private const BIAS_LAT = -7.4244;

    private const BIAS_LON = 109.2396;

    /**
     * Cached read-only PDO connection to the full Indonesia Kemendagri SQLite database.
     */
    private static ?PDO $sqlite = null;

    /**
     * Fallback in-memory cache of legacy JSON records when SQLite dataset is unavailable.
     *
     * @var list<array{id: string, kelurahan: string, kecamatan: string, kota_kabupaten: string, provinsi: string}>|null
     */
    private static ?array $fallbackRecords = null;

    /**
     * Search locations based on category:
     * - kelurahan: full Indonesia Kemendagri SQLite FTS5 dataset (38 provinces, 83,762 villages, offline)
     * - sekolah/kantor/perumahan/lainnya: live OpenStreetMap Photon POI search (nationwide ID, geo-biased to Banyumas)
     *   with Kemendagri cross-matching for accurate kecamatan/kabupaten.
     *
     * @return array<string, string>
     */
    public function search(string $query, string $category = Kelurahan::CATEGORY_KELURAHAN, int $limit = 20): array
    {
        $trimmed = trim($query);
        if (mb_strlen($trimmed) < 2) {
            return [];
        }

        if ($category === Kelurahan::CATEGORY_KELURAHAN) {
            return $this->searchLocalVillages($trimmed, $limit);
        }

        $poiResults = $this->searchPointsOfInterest($trimmed, $category, $limit);
        if ($poiResults !== []) {
            return $poiResults;
        }

        return $this->searchLocalVillages($trimmed, 10);
    }

    /**
     * Find a location record by ID (supports both Kemendagri village IDs and cached Photon POI IDs).
     *
     * @return array{id: string, name: string, kelurahan: string, kecamatan: string, kota_kabupaten: string, provinsi?: string, address?: ?string, is_poi: bool}|null
     */
    public function findById(string $id): ?array
    {
        if (str_starts_with($id, 'poi:')) {
            $cached = Cache::get("wilayah:poi:{$id}");

            return is_array($cached) ? $cached : null;
        }

        $pdo = $this->sqliteConnection();
        if ($pdo !== null) {
            $stmt = $pdo->prepare('
                SELECT id, kelurahan, kecamatan, kota_kabupaten, provinsi
                FROM villages
                WHERE id = ?
                LIMIT 1
            ');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (is_array($row)) {
                return [
                    'id' => (string) $row['id'],
                    'name' => (string) $row['kelurahan'],
                    'kelurahan' => (string) $row['kelurahan'],
                    'kecamatan' => (string) $row['kecamatan'],
                    'kota_kabupaten' => (string) $row['kota_kabupaten'],
                    'provinsi' => (string) ($row['provinsi'] ?? ''),
                    'address' => null,
                    'is_poi' => false,
                ];
            }

            return null;
        }

        foreach ($this->fallbackJsonRecords() as $record) {
            if ($record['id'] === $id) {
                return [
                    'id' => $record['id'],
                    'name' => $record['kelurahan'],
                    'kelurahan' => $record['kelurahan'],
                    'kecamatan' => $record['kecamatan'],
                    'kota_kabupaten' => $record['kota_kabupaten'],
                    'provinsi' => $record['provinsi'],
                    'address' => null,
                    'is_poi' => false,
                ];
            }
        }

        return null;
    }

    /**
     * Format display label for a selected option ID.
     */
    public function labelFor(string $id): ?string
    {
        $record = $this->findById($id);
        if ($record === null) {
            return null;
        }

        if ($record['is_poi']) {
            return $this->formatPoiLabel($record);
        }

        return $this->formatVillageLabel($record);
    }

    /**
     * Search full Indonesia Kemendagri dataset (multi-keyword supported, prioritizes exact match & Banyumas).
     *
     * @return array<string, string>
     */
    private function searchLocalVillages(string $query, int $limit): array
    {
        $tokens = array_values(array_filter(
            preg_split('/\s+/', mb_strtolower($query)) ?: [],
            static fn (string $token): bool => $token !== '',
        ));

        if ($tokens === []) {
            return [];
        }

        $pdo = $this->sqliteConnection();
        if ($pdo !== null) {
            return $this->searchSqliteVillages($pdo, $tokens, $limit);
        }

        return $this->searchFallbackJsonVillages($tokens, $limit);
    }

    /**
     * Fast sub-millisecond SQLite FTS5 query across all 83,762 Indonesian villages, with substring fallback.
     *
     * @param  list<string>  $tokens
     * @return array<string, string>
     */
    private function searchSqliteVillages(PDO $pdo, array $tokens, int $limit): array
    {
        $firstToken = $tokens[0];
        $rows = [];

        // 1) Primary: FTS5 prefix search (< 1 ms)
        $safeFtsTokens = [];
        foreach ($tokens as $token) {
            $cleaned = preg_replace('/[^\p{L}\p{N}]+/u', '', $token) ?? '';
            if ($cleaned !== '') {
                $safeFtsTokens[] = '"'.$cleaned.'"*';
            }
        }

        if ($safeFtsTokens !== []) {
            try {
                $ftsQuery = implode(' AND ', $safeFtsTokens);
                $stmt = $pdo->prepare('
                    SELECT v.id, v.kelurahan, v.kecamatan, v.kota_kabupaten, v.provinsi
                    FROM villages_fts f
                    JOIN villages v ON v.id = f.id
                    WHERE villages_fts MATCH ?
                    ORDER BY
                        v.is_banyumas DESC,
                        (v.kelurahan_lower = ?) DESC,
                        (v.kelurahan_lower LIKE ?) DESC,
                        v.kelurahan ASC
                    LIMIT ?
                ');
                $stmt->bindValue(1, $ftsQuery, PDO::PARAM_STR);
                $stmt->bindValue(2, $firstToken, PDO::PARAM_STR);
                $stmt->bindValue(3, $firstToken.'%', PDO::PARAM_STR);
                $stmt->bindValue(4, $limit, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable) {
                $rows = [];
            }
        }

        // 2) Fallback: substring LIKE search (handles middle-of-word queries like "tengah" or "nangka")
        if ($rows === []) {
            $whereParts = [];
            $params = [];
            foreach ($tokens as $token) {
                $whereParts[] = 'search_text LIKE ?';
                $params[] = '%'.$token.'%';
            }

            $sql = '
                SELECT id, kelurahan, kecamatan, kota_kabupaten, provinsi
                FROM villages
                WHERE '.implode(' AND ', $whereParts).'
                ORDER BY
                    is_banyumas DESC,
                    (kelurahan_lower = ?) DESC,
                    (kelurahan_lower LIKE ?) DESC,
                    kelurahan ASC
                LIMIT ?
            ';
            $stmt = $pdo->prepare($sql);
            $idx = 1;
            foreach ($params as $param) {
                $stmt->bindValue($idx++, $param, PDO::PARAM_STR);
            }
            $stmt->bindValue($idx++, $firstToken, PDO::PARAM_STR);
            $stmt->bindValue($idx++, $firstToken.'%', PDO::PARAM_STR);
            $stmt->bindValue($idx, $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $results = [];
        foreach ($rows as $row) {
            $results[(string) $row['id']] = $this->formatVillageLabel([
                'kelurahan' => (string) $row['kelurahan'],
                'kecamatan' => (string) $row['kecamatan'],
                'kota_kabupaten' => (string) $row['kota_kabupaten'],
                'provinsi' => (string) ($row['provinsi'] ?? ''),
            ]);
        }

        return $results;
    }

    /**
     * Search live OpenStreetMap Photon API for schools, campuses, offices, housing complexes, etc.
     *
     * @return array<string, string>
     */
    private function searchPointsOfInterest(string $query, string $category, int $limit): array
    {
        $cacheKey = 'wilayah:photon:'.md5(mb_strtolower($category.'|'.$query));

        /** @var list<array{id: string, name: string, kelurahan: string, kecamatan: string, kota_kabupaten: string, address: ?string, is_poi: bool}> $items */
        $items = Cache::remember($cacheKey, 300, function () use ($query, $limit): array {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'CallystaPopWeb/1.0 (PT Callysta Total Solusindo)',
                ])
                    ->acceptJson()
                    ->connectTimeout(4)
                    ->timeout(6)
                    ->get(self::PHOTON_API_URL, [
                        'q' => $query,
                        'lat' => self::BIAS_LAT,
                        'lon' => self::BIAS_LON,
                        'limit' => min(15, max(5, $limit)),
                    ]);

                if (! $response->successful()) {
                    return [];
                }

                $features = $response->json('features');
                if (! is_array($features)) {
                    return [];
                }

                $parsed = [];
                $seenKeys = [];

                foreach ($features as $feature) {
                    $props = $feature['properties'] ?? null;
                    if (! is_array($props)) {
                        continue;
                    }

                    $countryCode = strtoupper((string) ($props['countrycode'] ?? ''));
                    if ($countryCode !== '' && $countryCode !== 'ID') {
                        continue;
                    }

                    $name = trim((string) ($props['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }

                    $osmType = (string) ($props['osm_type'] ?? 'X');
                    $osmId = (string) ($props['osm_id'] ?? md5($name.json_encode($props)));
                    $id = "poi:{$osmType}{$osmId}";

                    $rawDistrict = trim((string) ($props['district'] ?? $props['locality'] ?? ''));
                    $rawCity = trim((string) ($props['city'] ?? ''));
                    $rawCounty = trim((string) ($props['county'] ?? ''));
                    $street = trim((string) ($props['street'] ?? ''));

                    [$kecamatan, $kotaKabupaten] = $this->resolveAdminFromPoi($rawDistrict, $rawCity, $rawCounty);

                    $dedupeKey = mb_strtolower($name.'|'.$kecamatan.'|'.$kotaKabupaten);
                    if (isset($seenKeys[$dedupeKey])) {
                        continue;
                    }
                    $seenKeys[$dedupeKey] = true;

                    $addressParts = array_values(array_filter([
                        $street !== '' ? $street : null,
                        $rawDistrict !== '' ? $rawDistrict : null,
                        $rawCity !== '' && mb_strtolower($rawCity) !== mb_strtolower($rawDistrict) ? $rawCity : null,
                    ]));

                    $record = [
                        'id' => $id,
                        'name' => $name,
                        'kelurahan' => $name,
                        'kecamatan' => $kecamatan,
                        'kota_kabupaten' => $kotaKabupaten,
                        'address' => $addressParts !== [] ? implode(', ', $addressParts) : null,
                        'is_poi' => true,
                    ];

                    Cache::put("wilayah:poi:{$id}", $record, 1800);
                    $parsed[] = $record;
                }

                return $parsed;
            } catch (Throwable) {
                return [];
            }
        });

        $results = [];
        foreach ($items as $record) {
            Cache::put("wilayah:poi:{$record['id']}", $record, 1800);
            $results[$record['id']] = $this->formatPoiLabel($record);
        }

        return $results;
    }

    /**
     * Cross-match Photon district/city/county against Kemendagri records for accurate kecamatan & kabupaten.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveAdminFromPoi(string $district, string $city, string $county): array
    {
        $pdo = $this->sqliteConnection();

        foreach ([$district, $city] as $candidate) {
            if ($candidate === '') {
                continue;
            }

            $candLower = mb_strtolower($candidate);

            if ($pdo !== null) {
                $stmt = $pdo->prepare('
                    SELECT kecamatan, kota_kabupaten
                    FROM villages
                    WHERE kelurahan_lower = ?
                    ORDER BY is_banyumas DESC
                ');
                $stmt->execute([$candLower]);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $kab = (string) $row['kota_kabupaten'];
                    if ($county === '' || str_contains(mb_strtolower($kab), mb_strtolower($county))) {
                        return [(string) $row['kecamatan'], $kab];
                    }
                }
            } else {
                foreach ($this->fallbackJsonRecords() as $rec) {
                    if (mb_strtolower($rec['kelurahan']) === $candLower) {
                        if ($county === '' || str_contains(mb_strtolower($rec['kota_kabupaten']), mb_strtolower($county))) {
                            return [$rec['kecamatan'], $rec['kota_kabupaten']];
                        }
                    }
                }
            }
        }

        $kecamatan = $district !== '' ? $district : $city;
        $kotaKabupaten = $county !== ''
            ? (str_starts_with(mb_strtolower($county), 'kabupaten') || str_starts_with(mb_strtolower($county), 'kota')
                ? $county
                : "Kabupaten {$county}")
            : $city;

        return [$kecamatan, $kotaKabupaten];
    }

    /**
     * @param  array{kelurahan: string, kecamatan: string, kota_kabupaten: string, provinsi?: string}  $record
     */
    private function formatVillageLabel(array $record): string
    {
        $prov = trim((string) ($record['provinsi'] ?? ''));

        return $prov !== ''
            ? "{$record['kelurahan']} — Kec. {$record['kecamatan']}, {$record['kota_kabupaten']}, {$prov}"
            : "{$record['kelurahan']} — Kec. {$record['kecamatan']}, {$record['kota_kabupaten']}";
    }

    /**
     * @param  array{name: string, kecamatan: string, kota_kabupaten: string, address?: ?string}  $record
     */
    private function formatPoiLabel(array $record): string
    {
        $parts = array_values(array_filter([
            $record['address'] ?? null,
            $record['kecamatan'] !== '' ? "Kec. {$record['kecamatan']}" : null,
            $record['kota_kabupaten'] !== '' ? $record['kota_kabupaten'] : null,
        ]));

        return $parts !== []
            ? "{$record['name']} — ".implode(', ', $parts)
            : $record['name'];
    }

    private function sqliteConnection(): ?PDO
    {
        if (self::$sqlite !== null) {
            return self::$sqlite;
        }

        $path = database_path('data/wilayah-indonesia.sqlite');
        if (! is_file($path)) {
            return null;
        }

        try {
            $pdo = new PDO('sqlite:'.$path);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('PRAGMA query_only = ON;');

            return self::$sqlite = $pdo;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Legacy fallback search if wilayah-indonesia.sqlite is missing.
     *
     * @param  list<string>  $tokens
     * @return array<string, string>
     */
    private function searchFallbackJsonVillages(array $tokens, int $limit): array
    {
        $firstToken = $tokens[0];
        $scored = [];

        foreach ($this->fallbackJsonRecords() as $record) {
            $kelLower = mb_strtolower($record['kelurahan']);
            $kecLower = mb_strtolower($record['kecamatan']);
            $kabLower = mb_strtolower($record['kota_kabupaten']);
            $haystack = "{$kelLower} {$kecLower} {$kabLower}";

            $allMatch = true;
            foreach ($tokens as $token) {
                if (! str_contains($haystack, $token)) {
                    $allMatch = false;

                    break;
                }
            }

            if (! $allMatch) {
                continue;
            }

            $score = match (true) {
                $kelLower === $firstToken => 100,
                str_starts_with($kelLower, $firstToken) => 60,
                str_contains($kelLower, $firstToken) => 35,
                default => 10,
            };

            if (str_contains($kabLower, 'banyumas')) {
                $score += 25;
            }

            $scored[] = ['score' => $score, 'record' => $record];
        }

        usort($scored, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strcmp($a['record']['kelurahan'], $b['record']['kelurahan']));

        $results = [];
        foreach (array_slice($scored, 0, $limit) as $entry) {
            $results[$entry['record']['id']] = $this->formatVillageLabel($entry['record']);
        }

        return $results;
    }

    /**
     * @return list<array{id: string, kelurahan: string, kecamatan: string, kota_kabupaten: string, provinsi: string}>
     */
    private function fallbackJsonRecords(): array
    {
        if (self::$fallbackRecords !== null) {
            return self::$fallbackRecords;
        }

        $path = database_path('data/wilayah-jateng.json');
        if (! is_file($path)) {
            return self::$fallbackRecords = [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return self::$fallbackRecords = [];
        }

        $normalized = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }

            $id = isset($item['id']) ? (string) $item['id'] : '';
            $kel = isset($item['kelurahan']) ? trim((string) $item['kelurahan']) : '';
            if ($id !== '' && $kel !== '') {
                $normalized[] = [
                    'id' => $id,
                    'kelurahan' => $kel,
                    'kecamatan' => trim((string) ($item['kecamatan'] ?? '')),
                    'kota_kabupaten' => trim((string) ($item['kota_kabupaten'] ?? '')),
                    'provinsi' => trim((string) ($item['provinsi'] ?? '')),
                ];
            }
        }

        return self::$fallbackRecords = $normalized;
    }
}
