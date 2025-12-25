<?php
declare(strict_types=1);

// ------------------------------------------------------
// Global bootstrap for all web entry points
// ------------------------------------------------------

// Load app config (constants, env variables)
require_once __DIR__ . '/config.php';

// Database connection
require_once __DIR__ . '/db.php';

// Session + login helpers
require_once __DIR__ . '/auth.php';

// Flash messages (success/danger alerts)
require_once __DIR__ . '/flash.php';

// Input validation helpers
require_once __DIR__ . '/validation.php';

// Security & RBAC (permissions)
require_once __DIR__ . '/security.php';

// Org/branch services
require_once __DIR__ . '/org_service.php';

// Donations, dashboard services, etc. can be required
// lazily in each page only if needed, to keep memory small.
// Example:
// require_once __DIR__ . '/donations_service.php';
// require_once __DIR__ . '/dashboard_service.php';

// ------------------------------------------------------
// Helper: set default timezone if needed
// ------------------------------------------------------
date_default_timezone_set('Asia/Kolkata');

// ------------------------------------------------------
// Helper: autoload vendor libs (like Dompdf, PhpSpreadsheet)
// ------------------------------------------------------
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}
