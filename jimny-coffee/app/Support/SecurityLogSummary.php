<?php

namespace App\Support;

/** Read-only, bounded summary: never echo raw log records or context. */
final class SecurityLogSummary
{
    public const MAX_FILES = 90;
    public const MAX_BYTES = 64 * 1024 * 1024;
    private const MAX_LINE = 8192;

    public static function read(string $directory, int $maxBytes = self::MAX_BYTES): array
    {
        $counts = array_fill_keys(array_map(static fn (SecurityEvent $event) => $event->value, SecurityEvent::cases()), 0);
        $result = ['files_read' => 0, 'files_skipped' => 0, 'invalid_records' => 0,
            'records_counted' => 0, 'complete' => true, 'events' => $counts];
        if (!is_dir($directory) || !is_readable($directory) || is_link($directory)) {
            $result['complete'] = false;
            return $result;
        }
        $files = glob($directory.DIRECTORY_SEPARATOR.'security-????-??-??.log');
        if ($files === false) {
            $result['complete'] = false;
            return $result;
        }
        $files = array_values(array_filter($files, static fn ($file) =>
            preg_match('/\Asecurity-\d{4}-\d{2}-\d{2}\.log\z/D', basename($file)) === 1));
        rsort($files, SORT_STRING);
        $budget = max(0, min(self::MAX_BYTES, $maxBytes));
        foreach ($files as $index => $file) {
            if ($index >= self::MAX_FILES || $budget === 0 || is_link($file) || !is_file($file)) {
                $result['files_skipped']++;
                $result['complete'] = false;
                continue;
            }
            $handle = @fopen($file, 'rb');
            if ($handle === false) {
                $result['files_skipped']++;
                $result['complete'] = false;
                continue;
            }
            $result['files_read']++;
            try {
                // Read only the size observed at open; concurrent appends belong to the next summary.
                $stat = fstat($handle);
                $remaining = $stat === false ? -1 : (int) $stat['size'];
                if ($remaining < 0 || $remaining > $budget) {
                    $result['files_read']--;
                    $result['files_skipped']++;
                    $result['complete'] = false;
                    continue;
                }
                while ($remaining > 0) {
                    $line = fgets($handle, min(self::MAX_LINE, $remaining) + 1);
                    if ($line === false) {
                        $result['complete'] = false;
                        break;
                    }
                    $length = strlen($line);
                    $remaining -= $length;
                    $budget -= $length;
                    if (!str_ends_with($line, "\n")) {
                        $result['invalid_records']++;
                        $result['complete'] = false;
                        break; // Do not interpret fragments of an oversized or partial record.
                    }
                    $record = json_decode($line, true, 16);
                    $event = is_array($record) ? ($record['message'] ?? null) : null;
                    if (!is_string($event) || !array_key_exists($event, $counts)
                        || ($record['channel'] ?? null) !== 'security'
                        || ($record['context']['schema_version'] ?? null) !== 1) {
                        $result['invalid_records']++;
                        $result['complete'] = false;
                        continue;
                    }
                    $result['events'][$event]++;
                    $result['records_counted']++;
                }
            } finally {
                fclose($handle);
            }
        }
        return $result;
    }
}
