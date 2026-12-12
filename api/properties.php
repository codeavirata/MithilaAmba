<?php
/**
 * Avasa Estates — AJAX Properties REST API
 *
 * GET    api/properties.php              (Search, filter, sort, or fetch single ?id=X or ?partner=slug or ?mine=1)
 * POST   api/properties.php              (Authenticated partner creates listing; supports multipart file upload)
 * POST   api/properties.php?action=update (Authenticated partner updates listing)
 * PATCH  api/properties.php              (Authenticated partner updates status: Active / Under Offer / Sold)
 * DELETE api/properties.php?id=X         (Authenticated partner deletes own listing)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

startSecureSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = getDB();

function formatPropertyRow(array $row): array
{
    $amenities = json_decode((string)($row['amenities_json'] ?? '[]'), true);
    if (!is_array($amenities)) {
        $amenities = [];
    }

    return [
        'id'           => (int)$row['id'],
        'partnerId'    => (int)$row['partner_id'],
        'title'        => $row['title'],
        'intent'       => $row['intent'],
        'type'         => $row['type'],
        'city'         => $row['city'],
        'locality'     => $row['locality'],
        'priceLakhs'   => (float)$row['price_lakhs'],
        'priceMonthly' => (int)$row['price_monthly'],
        'area'         => (int)$row['area'],
        'bhk'          => (int)$row['bhk'],
        'baths'        => (int)$row['baths'],
        'possession'   => $row['possession'],
        'facing'       => $row['facing'],
        'reraId'       => $row['rera_id'],
        'status'       => $row['status'],
        'featured'     => (bool)$row['featured'],
        'views'        => (int)$row['views'],
        'image'        => $row['image_url'],
        'amenities'    => $amenities,
        'description'  => $row['description'],
        'createdAt'    => $row['created_at'],
        'sellerRole'   => $row['seller_role'],
        'sellerName'   => $row['seller_name'],
        'sellerSlug'   => $row['seller_slug'],
        'sellerPhone'  => $row['seller_phone'],
        'rating'       => (float)$row['seller_rating'],
        'leadCount'    => isset($row['lead_count']) ? (int)$row['lead_count'] : 0,
    ];
}

try {
    // =========================================================================
    // GET: List, Search, Filter, or Single Property View
    // =========================================================================
    if ($method === 'GET') {
        $baseSql = "
            SELECT
                p.*,
                pt.role AS seller_role,
                pt.agency_name AS seller_name,
                pt.slug AS seller_slug,
                pt.phone AS seller_phone,
                pt.rating AS seller_rating,
                (SELECT COUNT(*) FROM inquiries iq WHERE iq.property_id = p.id) AS lead_count
            FROM properties p
            INNER JOIN partners pt ON pt.id = p.partner_id
        ";

        // Single property fetch (also increments views atomically)
        if (!empty($_GET['id'])) {
            $id = (int)$_GET['id'];
            $pdo->prepare('UPDATE properties SET views = views + 1 WHERE id = ?')->execute([$id]);
            $stmt = $pdo->prepare($baseSql . ' WHERE p.id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                jsonResponse(['ok' => false, 'error' => 'Property not found.'], 404);
            }
            jsonResponse(['ok' => true, 'property' => formatPropertyRow($row)]);
        }

        $where = [];
        $params = [];

        if (!empty($_GET['mine'])) {
            $partner = requirePartnerAuth();
            $where[] = 'p.partner_id = ?';
            $params[] = $partner['id'];
        }

        if (!empty($_GET['partner'])) {
            $where[] = 'pt.slug = ?';
            $params[] = trim((string)$_GET['partner']);
        }

        if (!empty($_GET['intent']) && $_GET['intent'] !== 'All') {
            $where[] = 'p.intent = ?';
            $params[] = $_GET['intent'];
        }

        if (!empty($_GET['type']) && $_GET['type'] !== 'All') {
            $where[] = 'p.type = ?';
            $params[] = $_GET['type'];
        }

        if (!empty($_GET['sellerRole']) && $_GET['sellerRole'] !== 'All') {
            $where[] = 'pt.role = ?';
            $params[] = $_GET['sellerRole'];
        }

        if (!empty($_GET['city']) && $_GET['city'] !== 'All') {
            $where[] = 'p.city = ?';
            $params[] = $_GET['city'];
        }

        if (!empty($_GET['readyOnly']) && $_GET['readyOnly'] === '1') {
            $where[] = "p.possession IN ('Ready to Move', 'Immediate')";
        }

        if (!empty($_GET['bhk']) && $_GET['bhk'] !== 'All') {
            $bhk = (int)$_GET['bhk'];
            if ($bhk >= 4) {
                $where[] = 'p.bhk >= 4';
            } else {
                $where[] = 'p.bhk = ?';
                $params[] = $bhk;
            }
        }

        if (!empty($_GET['amenity'])) {
            $where[] = 'p.amenities_json LIKE ?';
            $params[] = '%"' . str_replace(['%', '_'], '', (string)$_GET['amenity']) . '"%';
        }

        if (!empty($_GET['q'])) {
            $q = '%' . trim((string)$_GET['q']) . '%';
            $where[] = '(p.title LIKE ? OR p.city LIKE ? OR p.locality LIKE ? OR pt.agency_name LIKE ? OR p.rera_id LIKE ?)';
            array_push($params, $q, $q, $q, $q, $q);
        }

        $sql = $baseSql;
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sort = $_GET['sort'] ?? 'featured';
        $orderMap = [
            'featured'   => 'p.featured DESC, p.id DESC',
            'newest'     => 'p.id DESC',
            'price-asc'  => '(CASE WHEN p.intent = "Rent" THEN p.price_monthly ELSE p.price_lakhs * 100000 END) ASC',
            'price-desc' => '(CASE WHEN p.intent = "Rent" THEN p.price_monthly ELSE p.price_lakhs * 100000 END) DESC',
            'area-desc'  => 'p.area DESC',
        ];
        $sql .= ' ORDER BY ' . ($orderMap[$sort] ?? $orderMap['featured']);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $properties = array_map('formatPropertyRow', $rows);

        jsonResponse([
            'ok'         => true,
            'count'      => count($properties),
            'properties' => $properties,
        ]);
    }

    // =========================================================================
    // POST: Create or Update Property (Multipart form-data or JSON)
    // =========================================================================
    if ($method === 'POST') {
        verifyCsrfOrFail();
        $partner = requirePartnerAuth();

        $isUpdate = ($_GET['action'] ?? '') === 'update';
        $data = !empty($_POST) ? $_POST : readJsonInput();

        $title       = trim((string)($data['title'] ?? ''));
        $intent      = in_array($data['intent'] ?? '', ['Sale', 'Rent', 'New Launch'], true) ? $data['intent'] : 'Sale';
        $type        = in_array($data['type'] ?? '', ['Apartment', 'Villa', 'Penthouse', 'Commercial'], true) ? $data['type'] : 'Apartment';
        $city        = trim((string)($data['city'] ?? ''));
        $locality    = trim((string)($data['locality'] ?? ''));
        $priceInput  = (float)($data['price'] ?? 0);
        $area        = max(100, (int)($data['area'] ?? 0));
        $bhk         = max(0, (int)($data['bhk'] ?? 0));
        $baths       = max(1, (int)($data['baths'] ?? 2));
        $possession  = trim((string)($data['possession'] ?? 'Ready to Move'));
        $facing      = trim((string)($data['facing'] ?? 'East (Vastu Compliant)'));
        $reraId      = trim((string)($data['rera_id'] ?? $partner['rera_id']));
        $description = trim((string)($data['description'] ?? ''));

        if ($title === '' || $city === '' || $locality === '' || $priceInput <= 0 || $description === '') {
            jsonResponse(['ok' => false, 'error' => 'Title, city, locality, price, and description are required.'], 422);
        }

        $priceLakhs   = $intent === 'Rent' ? 0.0 : $priceInput;
        $priceMonthly = $intent === 'Rent' ? (int)round($priceInput) : 0;

        // Parse amenities array
        $amenitiesRaw = $data['amenities'] ?? [];
        if (is_string($amenitiesRaw)) {
            $decodedAm = json_decode($amenitiesRaw, true);
            $amenities = is_array($decodedAm) ? $decodedAm : [];
        } elseif (is_array($amenitiesRaw)) {
            $amenities = $amenitiesRaw;
        } else {
            $amenities = [];
        }
        $amenitiesJson = json_encode(array_values($amenities), JSON_UNESCAPED_UNICODE);

        // Handle image upload or preset image path
        $allowedPresets = [
            'assets/images/opt_villa.jpg',
            'assets/images/opt_penthouse.jpg',
            'assets/images/opt_towers.jpg',
            'assets/images/opt_apartment.jpg',
            'assets/images/opt_commercial.jpg',
            'assets/images/opt_hero.jpg',
        ];
        $imageUrl = (string)($data['preset_image'] ?? $allowedPresets[0]);
        if (!in_array($imageUrl, $allowedPresets, true) && !str_starts_with($imageUrl, 'uploads/')) {
            $imageUrl = $allowedPresets[0];
        }

        if (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $imageUrl = handleImageUpload($_FILES['photo']);
        }

        if ($isUpdate) {
            $propId = (int)($data['id'] ?? 0);
            $own = $pdo->prepare('SELECT id, image_url FROM properties WHERE id = ? AND partner_id = ?');
            $own->execute([$propId, $partner['id']]);
            $existing = $own->fetch();
            if (!$existing) {
                jsonResponse(['ok' => false, 'error' => 'Listing not found or unauthorized.'], 403);
            }

            $stmt = $pdo->prepare('
                UPDATE properties SET
                    title = ?, intent = ?, type = ?, city = ?, locality = ?,
                    price_lakhs = ?, price_monthly = ?, area = ?, bhk = ?, baths = ?,
                    possession = ?, facing = ?, rera_id = ?, image_url = ?,
                    amenities_json = ?, description = ?
                WHERE id = ? AND partner_id = ?
            ');
            $stmt->execute([
                $title, $intent, $type, $city, $locality,
                $priceLakhs, $priceMonthly, $area, $bhk, $baths,
                $possession, $facing, $reraId, $imageUrl,
                $amenitiesJson, $description, $propId, $partner['id']
            ]);

            jsonResponse(['ok' => true, 'id' => $propId, 'message' => 'Property updated successfully.']);
        }

        $stmt = $pdo->prepare('
            INSERT INTO properties (
                partner_id, title, intent, type, city, locality,
                price_lakhs, price_monthly, area, bhk, baths,
                possession, facing, rera_id, status, featured, views,
                image_url, amenities_json, description
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Active", 1, 1, ?, ?, ?)
        ');
        $stmt->execute([
            $partner['id'], $title, $intent, $type, $city, $locality,
            $priceLakhs, $priceMonthly, $area, $bhk, $baths,
            $possession, $facing, $reraId, $imageUrl, $amenitiesJson, $description
        ]);

        jsonResponse(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Property published to live marketplace.'], 201);
    }

    // =========================================================================
    // PATCH: Update Property Status (Active / Under Offer / Sold)
    // =========================================================================
    if ($method === 'PATCH') {
        verifyCsrfOrFail();
        $partner = requirePartnerAuth();
        $data = readJsonInput();

        $propId = (int)($data['id'] ?? 0);
        $status = (string)($data['status'] ?? '');
        if (!in_array($status, ['Active', 'Under Offer', 'Sold'], true)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid status value.'], 422);
        }

        $stmt = $pdo->prepare('UPDATE properties SET status = ? WHERE id = ? AND partner_id = ?');
        $stmt->execute([$status, $propId, $partner['id']]);
        if ($stmt->rowCount() === 0) {
            jsonResponse(['ok' => false, 'error' => 'Property not found or unauthorized.'], 403);
        }

        jsonResponse(['ok' => true, 'status' => $status]);
    }

    // =========================================================================
    // DELETE: Remove Listing
    // =========================================================================
    if ($method === 'DELETE') {
        verifyCsrfOrFail();
        $partner = requirePartnerAuth();
        $propId = (int)($_GET['id'] ?? 0);

        $stmt = $pdo->prepare('DELETE FROM properties WHERE id = ? AND partner_id = ?');
        $stmt->execute([$propId, $partner['id']]);
        if ($stmt->rowCount() === 0) {
            jsonResponse(['ok' => false, 'error' => 'Property not found or unauthorized.'], 403);
        }

        jsonResponse(['ok' => true, 'deleted_id' => $propId]);
    }

    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    $msg = APP_ENV === 'development' ? $e->getMessage() : 'Server error while processing property request.';
    jsonResponse(['ok' => false, 'error' => $msg], 500);
}
