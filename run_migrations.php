<?php
/**
 * Manual migration runner for pending .sql files in /database/migrations/
 * Usage: php run_migrations.php
 */

require_once __DIR__ . '/app/wsit_bootstrap.php';

use App\Core\wsit_App;

$db = wsit_App::get('db');
if (!$db) {
    echo "❌ Database connection failed.\n";
    exit(1);
}

$migrationsDir = __DIR__ . '/database/migrations';
if (!is_dir($migrationsDir)) {
    echo "❌ Migrations directory not found: $migrationsDir\n";
    exit(1);
}

echo "🔄 Running pending migrations...\n\n";

$migrations = glob($migrationsDir . '/*.sql');
sort($migrations); // Run in order

$ran = 0;
foreach ($migrations as $migrationFile) {
    $migrationName = basename($migrationFile);
    $sql = file_get_contents($migrationFile);
    
    if (!$sql) {
        echo "⚠️  Skipped (empty): $migrationName\n";
        continue;
    }
    
    try {
        // Execute each statement separately for idempotent migrations
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                $db->execute($statement);
            }
        }
        echo "✅ Ran: $migrationName\n";
        $ran++;
    } catch (\Throwable $e) {
        echo "❌ Failed: $migrationName\n   Error: " . $e->getMessage() . "\n";
    }
}

echo "\n✨ Done! Ran $ran migration(s).\n";
?>
