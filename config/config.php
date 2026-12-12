<?php
/**
 * Avasa Estates — Server Configuration
 *
 * Out of the box, DB_DRIVER is set to 'sqlite' so the site works immediately
 * on any PHP 8+ server without manual database setup.
 *
 * For high-traffic production on cPanel / VPS, import database/schema.sql
 * into MySQL, set DB_DRIVER to 'mysql', and update the credentials below.
 */

declare(strict_types=1);

define('APP_NAME', 'Avasa Estates');
define('APP_ENV', 'production'); // 'development' or 'production'

// Database driver: 'sqlite' (zero-config default) or 'mysql' (production cPanel/VPS)
define('DB_DRIVER', 'sqlite');

// SQLite path (used when DB_DRIVER === 'sqlite')
define('SQLITE_PATH', __DIR__ . '/../storage/avasa.sqlite');

// MySQL credentials (used when DB_DRIVER === 'mysql')
define('MYSQL_HOST', '127.0.0.1');
define('MYSQL_PORT', '3306');
define('MYSQL_DATABASE', 'avasa_estates');
define('MYSQL_USERNAME', 'root');
define('MYSQL_PASSWORD', '');
define('MYSQL_CHARSET', 'utf8mb4');

// File upload limits
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_PUBLIC_PATH', 'uploads/');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_IMAGE_MIMES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
]);
