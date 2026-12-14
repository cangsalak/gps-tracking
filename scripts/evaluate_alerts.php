<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Services\AlertService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This command can only run from CLI.\n");
    exit(1);
}

try {
    $createdCount = AlertService::evaluateNoSignalAlerts();
    fwrite(STDOUT, "Created {$createdCount} NO_SIGNAL alert(s).\n");
} catch (\Throwable $e) {
    error_log('[ALERT_EVALUATION_ERR] ' . $e->getMessage());
    fwrite(STDERR, "Alert evaluation failed: {$e->getMessage()}\n");
    exit(1);
}
