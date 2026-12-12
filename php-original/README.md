# Avasa Estates — PHP 8 + AJAX + MySQL/SQLite Real Estate Marketplace

A production-ready, deployable real estate platform where **Builders & Brokers** register, authenticate, upload real property images, manage listings, share digital catalog URLs, and track buyer site visits—all powered by **PHP 8 PDO + RESTful AJAX (`fetch`)**.

## Quick Start (Upload & Go — Zero Config)

1. Upload all files in this folder to your web server's `public_html/` (cPanel, Hostinger, GoDaddy, AWS, DigitalOcean, or XAMPP/Laragon).
2. Ensure PHP **8.1+** is enabled with the `pdo_sqlite` (or `pdo_mysql`) and `fileinfo` extensions.
3. Make sure the `storage/` and `uploads/` folders are writable (`chmod 755` or `775`).
4. Visit your domain! On the first page load, Avasa automatically creates `storage/avasa.sqlite` and seeds initial verified listings and demo partner accounts.

### Local Test Command
```bash
php -S localhost:8000
```
Then open `http://localhost:8000` in your browser.

## Switching to MySQL (Recommended for High-Traffic Production)

1. Open **phpMyAdmin** (or MySQL CLI) and import `database/schema.sql`.
2. Open `config/config.php` and change:
   ```php
   define('DB_DRIVER', 'mysql');
   define('MYSQL_HOST', '127.0.0.1');
   define('MYSQL_DATABASE', 'avasa_estates');
   define('MYSQL_USERNAME', 'your_db_user');
   define('MYSQL_PASSWORD', 'your_db_password');
   ```

## Demo Partner Accounts (SQLite Auto-Seed)
- **Builder Login:** `builder@avasaestates.in` / `Demo@1234`
- **Broker Login:** `broker@avasaestates.in` / `Demo@1234`
- Or click **Create Partner Account** inside **Builder & Broker Studio** to register a new agency.

## Security Features Included
- **PDO Prepared Statements** everywhere (SQL injection protection)
- **CSRF Token Validation** (`X-CSRF-Token` header on all state-changing AJAX calls)
- **Secure Password Hashing** (`password_hash` / `password_verify`) and HTTPOnly sessions
- **Strict File Upload Validation** (MIME-type inspection via `finfo`, 5 MB limit, PHP execution blocked inside `uploads/.htaccess`)
- **Direct Directory Protection** via `.htaccess` for `config/`, `storage/`, and `database/`
