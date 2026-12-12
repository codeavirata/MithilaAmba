<?php
/**
 * Avasa Estates — AJAX Inquiries & Site Visit Booking API
 *
 * POST  api/inquiries.php (Public buyer books a site visit or video tour)
 * GET   api/inquiries.php (Authenticated partner fetches incoming leads)
 * PATCH api/inquiries.php (Authenticated partner updates lead status)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

startSecureSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = getDB();

try {
    if ($method === 'GET') {
        $partner = requirePartnerAuth();
        $stmt = $pdo->prepare('
            SELECT
                iq.*,
                p.title AS property_title,
                p.city AS property_city,
                p.locality AS property_locality
            FROM inquiries iq
            INNER JOIN properties p ON p.id = iq.property_id
            WHERE iq.partner_id = ?
            ORDER BY iq.id DESC
        ');
        $stmt->execute([$partner['id']]);
        $leads = $stmt->fetchAll();

        jsonResponse(['ok' => true, 'inquiries' => $leads]);
    }

    if ($method === 'POST') {
        verifyCsrfOrFail();
        $data = readJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        $propertyId   = (int)($data['property_id'] ?? 0);
        $buyerName    = trim((string)($data['buyer_name'] ?? ''));
        $buyerContact = trim((string)($data['buyer_contact'] ?? ''));
        $visitDate    = trim((string)($data['visit_date'] ?? ''));
        $visitType    = in_array($data['visit_type'] ?? '', ['In-Person Site Visit', 'Live Video Tour'], true)
            ? $data['visit_type']
            : 'In-Person Site Visit';
        $message      = trim((string)($data['message'] ?? ''));

        if ($propertyId <= 0 || $buyerName === '' || $buyerContact === '' || $visitDate === '') {
            jsonResponse(['ok' => false, 'error' => 'Please enter your name, phone/email, and preferred visit date.'], 422);
        }

        $propStmt = $pdo->prepare('SELECT id, partner_id, title FROM properties WHERE id = ? LIMIT 1');
        $propStmt->execute([$propertyId]);
        $prop = $propStmt->fetch();
        if (!$prop) {
            jsonResponse(['ok' => false, 'error' => 'Selected property was not found.'], 404);
        }

        $stmt = $pdo->prepare('
            INSERT INTO inquiries (property_id, partner_id, buyer_name, buyer_contact, visit_date, visit_type, message, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, "New")
        ');
        $stmt->execute([
            $prop['id'],
            $prop['partner_id'],
            $buyerName,
            $buyerContact,
            $visitDate,
            $visitType,
            $message,
        ]);

        jsonResponse([
            'ok'      => true,
            'id'      => (int)$pdo->lastInsertId(),
            'message' => 'Site visit request submitted successfully.',
        ], 201);
    }

    if ($method === 'PATCH') {
        verifyCsrfOrFail();
        $partner = requirePartnerAuth();
        $data = readJsonInput();

        $inquiryId = (int)($data['id'] ?? 0);
        $status    = (string)($data['status'] ?? '');
        if (!in_array($status, ['New', 'Confirmed', 'Completed'], true)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid lead status.'], 422);
        }

        $stmt = $pdo->prepare('UPDATE inquiries SET status = ? WHERE id = ? AND partner_id = ?');
        $stmt->execute([$status, $inquiryId, $partner['id']]);
        if ($stmt->rowCount() === 0) {
            jsonResponse(['ok' => false, 'error' => 'Lead not found or unauthorized.'], 403);
        }

        jsonResponse(['ok' => true, 'status' => $status]);
    }

    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    $msg = APP_ENV === 'development' ? $e->getMessage() : 'Could not process inquiry request.';
    jsonResponse(['ok' => false, 'error' => $msg], 500);
}
