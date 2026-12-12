<?php
/**
 * Avasa Estates — PDO Database Connection & Auto-Bootstrap
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (DB_DRIVER === 'mysql') {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            MYSQL_HOST,
            MYSQL_PORT,
            MYSQL_DATABASE,
            MYSQL_CHARSET
        );
        $pdo = new PDO($dsn, MYSQL_USERNAME, MYSQL_PASSWORD, $options);
    } else {
        $storageDir = dirname(SQLITE_PATH);
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0755, true);
        }
        $isNew = !file_exists(SQLITE_PATH);
        $pdo = new PDO('sqlite:' . SQLITE_PATH, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        if ($isNew) {
            bootstrapSQLite($pdo);
        }
    }

    return $pdo;
}

/**
 * Automatically creates tables and seeds initial verified listings on first run (SQLite).
 */
function bootstrapSQLite(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS partners (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            role TEXT NOT NULL CHECK(role IN ('Builder', 'Broker')),
            agency_name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL UNIQUE,
            phone TEXT NOT NULL,
            rera_id TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            rating REAL NOT NULL DEFAULT 4.8,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS properties (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            partner_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            intent TEXT NOT NULL CHECK(intent IN ('Sale', 'Rent', 'New Launch')),
            type TEXT NOT NULL CHECK(type IN ('Apartment', 'Villa', 'Penthouse', 'Commercial')),
            city TEXT NOT NULL,
            locality TEXT NOT NULL,
            price_lakhs REAL NOT NULL DEFAULT 0,
            price_monthly INTEGER NOT NULL DEFAULT 0,
            area INTEGER NOT NULL,
            bhk INTEGER NOT NULL DEFAULT 0,
            baths INTEGER NOT NULL DEFAULT 2,
            possession TEXT NOT NULL DEFAULT 'Ready to Move',
            facing TEXT NOT NULL DEFAULT 'East (Vastu Compliant)',
            rera_id TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'Active' CHECK(status IN ('Active', 'Under Offer', 'Sold')),
            featured INTEGER NOT NULL DEFAULT 0,
            views INTEGER NOT NULL DEFAULT 0,
            image_url TEXT NOT NULL,
            amenities_json TEXT NOT NULL DEFAULT '[]',
            description TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS inquiries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            property_id INTEGER NOT NULL,
            partner_id INTEGER NOT NULL,
            buyer_name TEXT NOT NULL,
            buyer_contact TEXT NOT NULL,
            visit_date TEXT NOT NULL,
            visit_type TEXT NOT NULL DEFAULT 'In-Person Site Visit',
            message TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'New' CHECK(status IN ('New', 'Confirmed', 'Completed')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
            FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
        );
    ");

    // Seed Demo Partners (Password for both demo accounts: Demo@1234)
    $demoHash = password_hash('Demo@1234', PASSWORD_DEFAULT);

    $partners = [
        ['Builder', 'Surya Heritage Developers', 'surya-heritage-developers', 'builder@avasaestates.in', '+919829011223', 'RAJ/P/2025/1942', $demoHash, 4.9],
        ['Broker',  'Mehta & Kapoor Luxury Advisory', 'mehta-kapoor-luxury-advisory', 'broker@avasaestates.in', '+919820144556', 'A51900018422', $demoHash, 4.8],
        ['Builder', 'Aaranya Urban Spaces', 'aaranya-urban-spaces', 'aaranya@avasaestates.in', '+919845077889', 'PRM/KA/RERA/1251/446/2026', $demoHash, 4.9],
        ['Broker',  'Crestline Realtors NCR', 'crestline-realtors-ncr', 'crestline@avasaestates.in', '+919811033445', 'RC/REP/HARERA/GGM/612', $demoHash, 4.7],
        ['Builder', 'Vanguard Commercial Corp', 'vanguard-commercial-corp', 'vanguard@avasaestates.in', '+919822055667', 'P52100049218', $demoHash, 4.8],
    ];

    $stmtP = $pdo->prepare("
        INSERT INTO partners (role, agency_name, slug, email, phone, rera_id, password_hash, rating)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($partners as $p) {
        $stmtP->execute($p);
    }

    // Seed Properties
    $properties = [
        [
            1, 'The Amer Sandstone Courtyard Villa', 'Sale', 'Villa', 'Jaipur', 'Civil Lines',
            485, 0, 4850, 5, 5, 'Ready to Move', 'East (Vastu Compliant)', 'RAJ/P/2025/1942',
            'Active', 1, 1420, 'assets/images/opt_villa.jpg',
            json_encode(['Infinity Pool', 'Landscaped Gardens', 'Smart Home', 'Solar Power', 'Biometric Security', 'EV Charging']),
            'An architectural masterpiece blending hand-dressed Dholpur sandstone with expansive floor-to-ceiling glazing. Centered around a tranquil reflecting pool and shaded palm courtyard, this Vastu-aligned 5BHK estate offers complete privacy in Jaipur’s most coveted enclave.'
        ],
        [
            2, 'Celestia Sky Penthouse — 48th Floor', 'Sale', 'Penthouse', 'Mumbai', 'Worli Sea Face',
            1250, 0, 4200, 4, 5, 'Ready to Move', 'West Skyline', 'A51900018422',
            'Active', 1, 2180, 'assets/images/opt_penthouse.jpg',
            json_encode(['24/7 Concierge', 'Sky Lounge', 'Private Terrace', 'Smart Home', 'Valet Parking', 'Biometric Security']),
            'Commanding uninterrupted 270-degree views of the Arabian Sea and Mumbai skyline. Finished in book-matched Statuario marble with a private elevator lobby, acoustic double-glazing, and bespoke Italian modular kitchen.'
        ],
        [
            3, 'Verdant Heights Tiered Sky Residences', 'New Launch', 'Apartment', 'Bengaluru', 'Indiranagar 100ft Road',
            265, 0, 2480, 3, 3, 'Dec 2027', 'North-East', 'PRM/KA/RERA/1251/446/2026',
            'Active', 1, 1845, 'assets/images/opt_towers.jpg',
            json_encode(['Clubhouse & Spa', 'EV Charging', 'Landscaped Gardens', 'Fitness Studio', 'Sky Lounge', 'Solar Power']),
            'Biophilic twin towers featuring cantilevered sky gardens on every third level and a 4-acre central park. Engineered for natural cross-ventilation with IGBC Platinum pre-certification.'
        ],
        [
            4, 'Oakwood Sunlit 3BHK Designer Residence', 'Rent', 'Apartment', 'Gurugram', 'Golf Course Road, DLF Phase 5',
            0, 165000, 2350, 3, 3, 'Immediate', 'East (Vastu Compliant)', 'RC/REP/HARERA/GGM/612',
            'Active', 0, 960, 'assets/images/opt_apartment.jpg',
            json_encode(['Smart Home', 'Clubhouse & Spa', 'Fitness Studio', 'Biometric Security', 'Private Terrace']),
            'Fully furnished, sunlit corner residence styled in warm European white oak and natural linen. Features a wrap-around deck overlooking manicured greens, Miele appliances, and dedicated two-car basement parking.'
        ],
        [
            5, 'Solstice Grade-A Tech & Retail Atrium', 'Sale', 'Commercial', 'Pune', 'Baner High Street',
            340, 0, 3100, 0, 2, 'Ready to Move', 'North', 'P52100049218',
            'Active', 0, 740, 'assets/images/opt_commercial.jpg',
            json_encode(['EV Charging', '24/7 Concierge', 'Valet Parking', 'Biometric Security', 'Solar Power']),
            'LEED Gold-certified Grade-A commercial suite overlooking a cascading water plaza. Ideal for corporate headquarters, boutique wealth advisory offices, or flagship experience centers.'
        ],
        [
            1, 'Aravalli Horizon Twilight Estate', 'New Launch', 'Villa', 'Udaipur', 'Fateh Sagar Enclave',
            620, 0, 5400, 4, 5, 'Jun 2028', 'North-East', 'RAJ/P/2026/3104',
            'Active', 1, 1630, 'assets/images/opt_hero.jpg',
            json_encode(['Infinity Pool', 'Private Terrace', 'Landscaped Gardens', 'Smart Home', '24/7 Concierge', 'Solar Power']),
            'Limited-edition collection of 12 hillside contemporary villas with cantilevered infinity pools and sunken fire-pit lounges framing sunset views over the Aravalli range.'
        ],
    ];

    $stmtProp = $pdo->prepare("
        INSERT INTO properties (
            partner_id, title, intent, type, city, locality,
            price_lakhs, price_monthly, area, bhk, baths, possession,
            facing, rera_id, status, featured, views, image_url,
            amenities_json, description
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($properties as $prop) {
        $stmtProp->execute($prop);
    }

    // Seed sample inquiry
    $stmtInq = $pdo->prepare("
        INSERT INTO inquiries (property_id, partner_id, buyer_name, buyer_contact, visit_date, visit_type, message, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtInq->execute([1, 1, 'Raghavendra Rathore', '+91 98290 44120', '2026-12-18', 'In-Person Site Visit', 'Interested in the corner east-facing plot and floor plan.', 'Confirmed']);
    $stmtInq->execute([2, 2, 'Ananya Deshmukh', 'ananya.d@example.com', '2026-12-19', 'Live Video Tour', 'Would like a sunset walkthrough of the sea-facing deck.', 'New']);
}
