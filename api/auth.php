<?php
/**
 * Avasa Estates — AJAX Partner Authentication Endpoint
 *
 * GET  api/auth.php?action=me
 * POST api/auth.php?action=register
 * POST api/auth.php?action=login
 * POST api/auth.php?action=logout
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

startSecureSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET' && $action === 'me') {
        jsonResponse([
            'ok'         => true,
            'csrf_token' => getCsrfToken(),
            'partner'    => getCurrentPartner(),
        ]);
    }

    if ($method !== 'POST') {
        jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
    }

    verifyCsrfOrFail();
    $data = readJsonInput();
    if (empty($data)) {
        $data = $_POST;
    }

    $pdo = getDB();

    if ($action === 'register') {
        $role       = in_array($data['role'] ?? '', ['Builder', 'Broker'], true) ? $data['role'] : 'Broker';
        $agencyName = trim((string)($data['agency_name'] ?? ''));
        $email      = strtolower(trim((string)($data['email'] ?? '')));
        $phone      = trim((string)($data['phone'] ?? ''));
        $reraId     = trim((string)($data['rera_id'] ?? ''));
        $password   = (string)($data['password'] ?? '');

        if ($agencyName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $reraId === '') {
            jsonResponse(['ok' => false, 'error' => 'Please complete Agency Name, valid Email, Phone/WhatsApp, and RERA ID.'], 422);
        }
        if (strlen($password) < 6) {
            jsonResponse(['ok' => false, 'error' => 'Password must be at least 6 characters long.'], 422);
        }

        // Check existing email
        $check = $pdo->prepare('SELECT id FROM partners WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            jsonResponse(['ok' => false, 'error' => 'An account with this email already exists. Please sign in.'], 409);
        }

        // Ensure unique slug
        $baseSlug = slugify($agencyName);
        $slug = $baseSlug;
        $suffix = 1;
        while (true) {
            $sCheck = $pdo->prepare('SELECT id FROM partners WHERE slug = ?');
            $sCheck->execute([$slug]);
            if (!$sCheck->fetch()) {
                break;
            }
            $slug = $baseSlug . '-' . (++$suffix);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('
            INSERT INTO partners (role, agency_name, slug, email, phone, rera_id, password_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$role, $agencyName, $slug, $email, $phone, $reraId, $hash]);
        $partnerId = (int)$pdo->lastInsertId();

        $partner = [
            'id'          => $partnerId,
            'role'        => $role,
            'agency_name' => $agencyName,
            'slug'        => $slug,
            'email'       => $email,
            'phone'       => $phone,
            'rera_id'     => $reraId,
            'rating'      => 4.9,
        ];

        session_regenerate_id(true);
        $_SESSION['partner'] = $partner;

        jsonResponse(['ok' => true, 'partner' => $partner], 201);
    }

    if ($action === 'login') {
        $email    = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');

        if ($email === '' || $password === '') {
            jsonResponse(['ok' => false, 'error' => 'Email and password are required.'], 422);
        }

        $stmt = $pdo->prepare('SELECT * FROM partners WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            jsonResponse(['ok' => false, 'error' => 'Invalid email or password.'], 401);
        }

        $partner = [
            'id'          => (int)$row['id'],
            'role'        => $row['role'],
            'agency_name' => $row['agency_name'],
            'slug'        => $row['slug'],
            'email'       => $row['email'],
            'phone'       => $row['phone'],
            'rera_id'     => $row['rera_id'],
            'rating'      => (float)$row['rating'],
        ];

        session_regenerate_id(true);
        $_SESSION['partner'] = $partner;

        jsonResponse(['ok' => true, 'partner' => $partner]);
    }

    if ($action === 'logout') {
        unset($_SESSION['partner']);
        session_regenerate_id(true);
        jsonResponse(['ok' => true]);
    }

    jsonResponse(['ok' => false, 'error' => 'Unknown auth action.'], 400);
} catch (Throwable $e) {
    $msg = APP_ENV === 'development' ? $e->getMessage() : 'Authentication service error.';
    jsonResponse(['ok' => false, 'error' => $msg], 500);
}
