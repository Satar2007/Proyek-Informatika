<?php

// Local administrator CLI only. No HTTP endpoint, database, or raw log output.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';

try {
    $summary = App\Support\SecurityLogSummary::read(dirname(__DIR__).'/storage/logs');
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    // Missing/empty files are not evidence of a secure system.
    exit($summary['complete'] ? 0 : 2);
} catch (Throwable) {
    fwrite(STDERR, "Security log summary unavailable.\n");
    exit(2);
}
