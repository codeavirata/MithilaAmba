<?php
/**
 * Avasa Estates — Security, Session, CSRF, JSON & Upload Helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        session_set_cookie_params([
            'lifetime' => 86400 * 7,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function getCsrfToken(): string
{
    startSecureSession();
    return $_SESSION['csrf_token'];
}

function verifyCsrfOrFail(): void
{
    startSecureSession();
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!is_string($headerToken) || !hash_equals($_SESSION['csrf_token'], $headerToken)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid or expired security token. Please refresh the page.'], 403);
    }
}

function getCurrentPartner(): ?array
{
    startSecureSession();
    return $_SESSION['partner'] ?? null;
}

function requirePartnerAuth(): array
{
    $partner = getCurrentPartner();
    if (!$partner) {
        jsonResponse(['ok' => false, 'error' => 'Authentication required. Please sign in to Builder & Broker Studio.'], 401);
    }
    return $partner;
}

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'partner';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'partner';
}

/**
 * Safely validates and stores an uploaded image file on the server.
 */
function handleImageUpload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'error' => 'Image upload failed. Please try a smaller JPG, PNG, or WebP file.'], 400);
    }

    if (($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        jsonResponse(['ok' => false, 'error' => 'Image exceeds the 5 MB upload limit.'], 400);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!isset(ALLOWED_IMAGE_MIMES[$mime])) {
        jsonResponse(['ok' => false, 'error' => 'Only JPG, PNG, and WebP images are permitted.'], 400);
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    $ext = ALLOWED_IMAGE_MIMES[$mime];
    $filename = 'prop_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destination = UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        jsonResponse(['ok' => false, 'error' => 'Could not save uploaded image. Check folder permissions on uploads/.'], 500);
    }

    return UPLOAD_PUBLIC_PATH . $filename;
}
