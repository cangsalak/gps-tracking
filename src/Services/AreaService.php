<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\AuditService;
use PDO;

class AreaService
{
    private static bool $schemaChecked = false;

    private static function ensureTacticalColumns(PDO $pdo): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        if (Database::isPostgreSQL()) {
            $pdo->exec("ALTER TABLE training_areas ADD COLUMN IF NOT EXISTS training_session_id INTEGER");
            $pdo->exec("ALTER TABLE training_areas ADD COLUMN IF NOT EXISTS style_json TEXT");
            return;
        }
        $cols = $pdo->query("PRAGMA table_info(training_areas)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('training_session_id', $cols, true)) {
            $pdo->exec("ALTER TABLE training_areas ADD COLUMN training_session_id INTEGER");
        }
        if (!in_array('style_json', $cols, true)) {
            $pdo->exec("ALTER TABLE training_areas ADD COLUMN style_json TEXT");
        }
    }

    public static function listAreas(?string $status = null, ?int $sessionId = null, bool $includeGlobal = false): array
    {
        $pdo = Database::getConnection();
        self::ensureTacticalColumns($pdo);
        $isPgsql = Database::isPostgreSQL();
        $geomCol = $isPgsql ? 'ST_AsGeoJSON(geom) as geojson' : 'geojson_text as geojson';

        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = "status = :st";
            $params['st'] = $status;
        }
        if ($sessionId !== null && $sessionId > 0) {
            if ($includeGlobal) {
                $where[] = "(training_session_id = :sid OR training_session_id IS NULL)";
            } else {
                $where[] = "training_session_id = :sid";
            }
            $params['sid'] = $sessionId;
        }

        $whereSql = !empty($where) ? (' WHERE ' . implode(' AND ', $where)) : '';
        $sql = "
            SELECT 
                id, training_session_id, area_name, area_code, area_type, min_elevation, max_elevation, description, style_json, status,
                {$geomCol},
                created_at
            FROM training_areas
            {$whereSql}
            ORDER BY id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['geometry'] = json_decode((string)$r['geojson'], true);
            $r['style'] = !empty($r['style_json']) ? json_decode((string)$r['style_json'], true) : null;
            unset($r['geojson'], $r['style_json']);
        }
        return $rows;
    }

    public static function createArea(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        self::ensureTacticalColumns($pdo);
        $name = trim($data['area_name'] ?? '');
        $code = trim($data['area_code'] ?? 'AREA-' . time());
        $type = $data['area_type'] ?? 'TRAINING_GROUND';
        $minElev = isset($data['min_elevation']) && $data['min_elevation'] !== '' ? (float)$data['min_elevation'] : null;
        $maxElev = isset($data['max_elevation']) && $data['max_elevation'] !== '' ? (float)$data['max_elevation'] : null;
        $desc = trim($data['description'] ?? '');
        $sessionId = !empty($data['training_session_id']) ? (int)$data['training_session_id'] : null;
        $styleJson = !empty($data['style'])
            ? (is_string($data['style']) ? $data['style'] : json_encode($data['style'], JSON_UNESCAPED_UNICODE))
            : null;

        $isPgsql = Database::isPostgreSQL();
        if (!$isPgsql) {
            $geomJson = !empty($data['geojson'])
                ? (is_string($data['geojson']) ? $data['geojson'] : json_encode($data['geojson']))
                : json_encode(['type' => 'Polygon', 'wkt' => $data['wkt'] ?? '']);
            $stmt = $pdo->prepare("
                INSERT INTO training_areas (training_session_id, area_name, area_code, area_type, geojson_text, min_elevation, max_elevation, description, style_json, status, created_by)
                VALUES (:sid, :name, :code, :type, :geom_json, :min_el, :max_el, :desc, :style_json, 'ACTIVE', :created_by)
            ");
            $stmt->execute([
                'sid' => $sessionId,
                'name' => $name, 'code' => $code, 'type' => $type, 'geom_json' => $geomJson,
                'min_el' => $minElev, 'max_el' => $maxElev, 'desc' => $desc, 'style_json' => $styleJson, 'created_by' => $actorId
            ]);
            $id = (int)$pdo->lastInsertId();
            AuditService::log('AREA_CREATE', 'training_areas', $id, null, ['area_name' => $name, 'area_code' => $code, 'training_session_id' => $sessionId], $actorId);
            self::syncPolygonToGeofence($sessionId, $name, $data['geojson'] ?? null, $actorId);
            return $id;
        }

        // Support GeoJSON geometry or WKT (PostGIS)
        $geomSql = null;
        if (!empty($data['geojson'])) {
            $geomJson = is_string($data['geojson']) ? $data['geojson'] : json_encode($data['geojson']);
            $geomSql = "ST_SetSRID(ST_GeomFromGeoJSON(:geom_json), 4326)";
        } elseif (!empty($data['wkt'])) {
            $geomSql = "ST_GeomFromText(:wkt, 4326)";
        } else {
            throw new \InvalidArgumentException("ข้อมูลพิกัดขอบเขตพื้นที่ไม่ถูกต้อง");
        }

        $stmt = $pdo->prepare("
            INSERT INTO training_areas (training_session_id, area_name, area_code, area_type, geom, min_elevation, max_elevation, description, style_json, status, created_by)
            VALUES (:sid, :name, :code, :type, {$geomSql}, :min_el, :max_el, :desc, :style_json, 'ACTIVE', :created_by)
            RETURNING id
        ");

        $params = [
            'sid' => $sessionId,
            'name' => $name,
            'code' => $code,
            'type' => $type,
            'min_el' => $minElev,
            'max_el' => $maxElev,
            'desc' => $desc,
            'style_json' => $styleJson,
            'created_by' => $actorId
        ];
        if (!empty($data['geojson'])) {
            $params['geom_json'] = is_string($data['geojson']) ? $data['geojson'] : json_encode($data['geojson']);
        } else {
            $params['wkt'] = $data['wkt'];
        }

        $stmt->execute($params);
        $newId = (int)$stmt->fetchColumn();

        AuditService::log('AREA_CREATE', 'training_areas', $newId, null, [
            'area_name' => $name,
            'area_code' => $code,
            'area_type' => $type
        ], $actorId);
        self::syncPolygonToGeofence($sessionId, $name, $data['geojson'] ?? null, $actorId);

        return $newId;
    }

    private static function syncPolygonToGeofence(?int $sessionId, string $name, mixed $geojson, int $actorId): void
    {
        if (!$sessionId || $sessionId <= 0 || !$geojson) {
            return;
        }
        $geom = is_string($geojson) ? json_decode($geojson, true) : $geojson;
        if (!is_array($geom) || ($geom['type'] ?? '') !== 'Polygon' || empty($geom['coordinates'][0])) {
            return;
        }
        $ring = array_map(static fn($pt) => [(float)$pt[1], (float)$pt[0]], $geom['coordinates'][0]);
        if (count($ring) >= 4 && $ring[0] === $ring[count($ring) - 1]) {
            array_pop($ring);
        }
        if (count($ring) < 3) {
            return;
        }
        try {
            GeofenceService::createGeofence([
                'training_session_id' => $sessionId,
                'name' => $name,
                'geometry_type' => 'POLYGON',
                'geometry_data' => $ring,
                'radius' => null,
            ], $actorId);
        } catch (\Throwable $e) {
            error_log('[AREA_GF_SYNC_WARN] ' . $e->getMessage());
        }
    }

    public static function extractKmlFromUpload(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException('ขนาดไฟล์ต้องอยู่ระหว่าง 1 ไบต์ ถึง 10 MB');
        }
        $tmpPath = (string)($file['tmp_name'] ?? '');
        $origName = strtolower((string)($file['name'] ?? ''));

        if (str_ends_with($origName, '.kml')) {
            $content = file_get_contents($tmpPath);
            if ($content === false || trim($content) === '') {
                throw new \InvalidArgumentException('ไม่สามารถอ่านเนื้อหาไฟล์ KML ได้');
            }
            return $content;
        }

        if (str_ends_with($origName, '.kmz')) {
            if (!class_exists(\ZipArchive::class)) {
                throw new \RuntimeException('เซิร์ฟเวอร์ไม่รองรับการแตกไฟล์ KMZ (ZipArchive)');
            }
            $zip = new \ZipArchive();
            if ($zip->open($tmpPath) !== true) {
                throw new \InvalidArgumentException('ไฟล์ KMZ เสียหายหรือไม่ใช่รูปแบบ ZIP ที่ถูกต้อง');
            }
            $kmlContent = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string)$zip->getNameIndex($i);
                if (str_ends_with(strtolower($entryName), '.kml')) {
                    if (strtolower(basename($entryName)) === 'doc.kml' || $kmlContent === null) {
                        $kmlContent = $zip->getFromIndex($i);
                        if (strtolower(basename($entryName)) === 'doc.kml') {
                            break;
                        }
                    }
                }
            }
            $zip->close();
            if (!is_string($kmlContent) || trim($kmlContent) === '') {
                throw new \InvalidArgumentException('ไม่พบไฟล์ .kml ภายในไฟล์ KMZ');
            }
            return $kmlContent;
        }

        throw new \InvalidArgumentException('รองรับเฉพาะไฟล์ .kml และ .kmz เท่านั้น');
    }

    public static function parseKmlFeatures(string $kmlXml): array
    {
        $prevUseErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($kmlXml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (!$loaded) {
            throw new \InvalidArgumentException('รูปแบบ XML ของไฟล์ KML ไม่ถูกต้อง');
        }

        $parseCoords = static function (string $text): array {
            $coords = [];
            $elevs = [];
            $tokens = preg_split('/\s+/', trim($text)) ?: [];
            foreach ($tokens as $tok) {
                if ($tok === '') continue;
                $parts = explode(',', $tok);
                if (count($parts) >= 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                    $coords[] = [(float)$parts[0], (float)$parts[1]];
                    if (isset($parts[2]) && is_numeric($parts[2])) {
                        $elevs[] = (float)$parts[2];
                    }
                }
            }
            return [$coords, $elevs];
        };

        $xpath = new \DOMXPath($dom);
        $placemarks = $xpath->query('//*[local-name()="Placemark"]');
        $features = [];

        if ($placemarks === false) {
            return [];
        }

        foreach ($placemarks as $pm) {
            $nameNode = $xpath->query('./*[local-name()="name"]', $pm)?->item(0);
            $descNode = $xpath->query('./*[local-name()="description"]', $pm)?->item(0);
            $pmName = trim((string)($nameNode?->textContent ?? ''));
            $pmDesc = trim(strip_tags((string)($descNode?->textContent ?? '')));

            $allElevs = [];
            $geometry = null;

            $polyNode = $xpath->query('.//*[local-name()="Polygon"]', $pm)?->item(0);
            if ($polyNode) {
                $outerNode = $xpath->query('.//*[local-name()="outerBoundaryIs"]//*[local-name()="coordinates"]', $polyNode)?->item(0);
                if ($outerNode) {
                    [$outerCoords, $elevs] = $parseCoords((string)$outerNode->textContent);
                    $allElevs = array_merge($allElevs, $elevs);
                    if (count($outerCoords) >= 3) {
                        if ($outerCoords[0] !== $outerCoords[count($outerCoords) - 1]) {
                            $outerCoords[] = $outerCoords[0];
                        }
                        $rings = [$outerCoords];
                        $innerNodes = $xpath->query('.//*[local-name()="innerBoundaryIs"]//*[local-name()="coordinates"]', $polyNode);
                        if ($innerNodes) {
                            foreach ($innerNodes as $inNode) {
                                [$inCoords, $inElevs] = $parseCoords((string)$inNode->textContent);
                                $allElevs = array_merge($allElevs, $inElevs);
                                if (count($inCoords) >= 3) {
                                    if ($inCoords[0] !== $inCoords[count($inCoords) - 1]) {
                                        $inCoords[] = $inCoords[0];
                                    }
                                    $rings[] = $inCoords;
                                }
                            }
                        }
                        $geometry = ['type' => 'Polygon', 'coordinates' => $rings];
                    }
                }
            }

            if ($geometry === null) {
                $lineNode = $xpath->query('.//*[local-name()="LineString"]//*[local-name()="coordinates"]', $pm)?->item(0);
                if ($lineNode) {
                    [$lineCoords, $elevs] = $parseCoords((string)$lineNode->textContent);
                    $allElevs = array_merge($allElevs, $elevs);
                    if (count($lineCoords) >= 2) {
                        $geometry = ['type' => 'LineString', 'coordinates' => $lineCoords];
                    }
                }
            }

            if ($geometry === null) {
                $ptNode = $xpath->query('.//*[local-name()="Point"]//*[local-name()="coordinates"]', $pm)?->item(0);
                if ($ptNode) {
                    [$ptCoords, $elevs] = $parseCoords((string)$ptNode->textContent);
                    $allElevs = array_merge($allElevs, $elevs);
                    if (count($ptCoords) >= 1) {
                        $geometry = ['type' => 'Point', 'coordinates' => $ptCoords[0]];
                    }
                }
            }

            if ($geometry !== null) {
                $features[] = [
                    'name' => $pmName !== '' ? $pmName : 'พื้นที่นำเข้า KML/KMZ',
                    'description' => $pmDesc,
                    'geometry' => $geometry,
                    'min_elevation' => !empty($allElevs) ? min($allElevs) : null,
                    'max_elevation' => !empty($allElevs) ? max($allElevs) : null,
                ];
            }
        }

        if (empty($features)) {
            throw new \InvalidArgumentException('ไม่พบข้อมูลพิกัดพื้นที่ (Polygon, LineString หรือ Point) ในไฟล์ KML/KMZ');
        }
        return $features;
    }

    public static function deleteArea(int $id, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM training_areas WHERE id = :id");
        $stmt->execute(['id' => $id]);
        AuditService::log('AREA_DELETE', 'training_areas', $id, null, null, $actorId);
        return true;
    }

    public static function exportGeoJson(): array
    {
        $areas = self::listAreas('ACTIVE');
        $features = [];

        foreach ($areas as $a) {
            $features[] = [
                'type' => 'Feature',
                'properties' => [
                    'id' => $a['id'],
                    'area_name' => $a['area_name'],
                    'area_code' => $a['area_code'],
                    'area_type' => $a['area_type'],
                    'description' => $a['description'],
                    'min_elevation' => $a['min_elevation'],
                    'max_elevation' => $a['max_elevation']
                ],
                'geometry' => $a['geometry']
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'urn:ogc:def:crs:OGC:1.3:CRS84']
            ],
            'features' => $features
        ];
    }
}
