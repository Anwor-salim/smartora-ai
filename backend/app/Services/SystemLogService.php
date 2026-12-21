<?php

namespace App\Services;

use Carbon\Carbon;
use InvalidArgumentException;

class SystemLogService
{
    private const ENTRY_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:?\d{2}|Z)?)\]\s+([^\s.]+)\.([A-Z]+):\s*(.*)$/';

    private const ERROR_LEVELS = ['emergency', 'alert', 'critical', 'error'];

    private const ALL_LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    public function logsDirectory(): string
    {
        return storage_path('logs');
    }

    /**
     * List available *.log files in storage/logs sorted by last modified descending.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listFiles(): array
    {
        $dir = $this->logsDirectory();
        if (!is_dir($dir)) {
            return [];
        }

        $matches = glob($dir . DIRECTORY_SEPARATOR . '*.log') ?: [];
        $files = [];

        foreach ($matches as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $name = basename($path);
            if (!$this->isValidFileName($name)) {
                continue;
            }

            $size = (int) (filesize($path) ?: 0);
            $mtime = (int) (filemtime($path) ?: 0);

            $files[] = [
                'name' => $name,
                'size_bytes' => $size,
                'size_formatted' => $this->formatBytes($size),
                'modified_at' => $mtime > 0 ? Carbon::createFromTimestamp($mtime)->format('Y-m-d H:i:s') : null,
                '_mtime' => $mtime,
            ];
        }

        usort($files, function (array $a, array $b): int {
            $aIsLaravel = $this->isLaravelLogFile($a['name']);
            $bIsLaravel = $this->isLaravelLogFile($b['name']);

            // Always prioritize Laravel log files (laravel.log / laravel-YYYY-MM-DD.log) over scheduler.log etc.
            if ($aIsLaravel !== $bIsLaravel) {
                return $aIsLaravel ? -1 : 1;
            }

            if ($a['_mtime'] === $b['_mtime']) {
                if ($a['name'] === 'laravel.log') {
                    return -1;
                }
                if ($b['name'] === 'laravel.log') {
                    return 1;
                }

                return strcmp($b['name'], $a['name']);
            }

            return $b['_mtime'] <=> $a['_mtime'];
        });

        return array_map(function (array $file): array {
            unset($file['_mtime']);

            return $file;
        }, $files);
    }

    /**
     * Read and parse entries from the selected (or default) Laravel log file.
     *
     * @return array<string, mixed>
     */
    public function read(
        ?string $file = null,
        string $level = 'all',
        string $search = '',
        int $limit = 100,
        int $maxBytes = 2097152,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?string $timeFrom = null,
        ?string $timeTo = null
    ): array {
        $limit = max(1, min(500, $limit));
        $files = $this->listFiles();
        $targetName = $this->resolveTargetFileName($file, $files);
        $path = $this->resolveSafePath($targetName);

        $emptyCounts = [
            'all' => 0,
            'errors' => 0,
            'warning' => 0,
            'info' => 0,
            'debug' => 0,
            'by_level' => array_fill_keys(self::ALL_LEVELS, 0),
        ];

        if (!is_file($path) || !is_readable($path)) {
            return [
                'files' => $files,
                'current_file' => [
                    'name' => $targetName,
                    'exists' => false,
                    'size_bytes' => 0,
                    'size_formatted' => '0 B',
                    'modified_at' => null,
                    'truncated' => false,
                ],
                'counts' => $emptyCounts,
                'total_matched' => 0,
                'entries' => [],
            ];
        }

        $size = (int) (filesize($path) ?: 0);
        $mtime = (int) (filemtime($path) ?: 0);
        $truncated = $size > $maxBytes;

        $rawContent = $this->readTail($path, $size, $maxBytes);
        $parsed = $this->parseEntries($rawContent);

        // Newest entries first
        $parsed = array_reverse($parsed);

        $dateFrom = $this->normalizeDate($dateFrom);
        $dateTo = $this->normalizeDate($dateTo);
        $timeFrom = $this->normalizeTime($timeFrom, false);
        $timeTo = $this->normalizeTime($timeTo, true);

        // Apply date/time window first so KPI counts accurately reflect the selected day & time range
        if ($dateFrom !== null || $dateTo !== null || $timeFrom !== null || $timeTo !== null) {
            $parsed = array_values(array_filter($parsed, function (array $entry) use ($dateFrom, $dateTo, $timeFrom, $timeTo): bool {
                $ts = (string) ($entry['timestamp'] ?? '');
                $entryDate = strlen($ts) >= 10 ? substr($ts, 0, 10) : '';
                $entryTime = strlen($ts) >= 19 ? substr($ts, 11, 8) : '';

                if ($dateFrom !== null && ($entryDate === '' || $entryDate < $dateFrom)) {
                    return false;
                }
                if ($dateTo !== null && ($entryDate === '' || $entryDate > $dateTo)) {
                    return false;
                }
                if ($timeFrom !== null && ($entryTime === '' || $entryTime < $timeFrom)) {
                    return false;
                }
                if ($timeTo !== null && ($entryTime === '' || $entryTime > $timeTo)) {
                    return false;
                }

                return true;
            }));
        }

        $byLevel = array_fill_keys(self::ALL_LEVELS, 0);
        foreach ($parsed as $entry) {
            $lvl = $entry['level'];
            if (array_key_exists($lvl, $byLevel)) {
                $byLevel[$lvl]++;
            }
        }

        $counts = [
            'all' => count($parsed),
            'errors' => $byLevel['emergency'] + $byLevel['alert'] + $byLevel['critical'] + $byLevel['error'],
            'warning' => $byLevel['warning'],
            'info' => $byLevel['info'] + $byLevel['notice'],
            'debug' => $byLevel['debug'],
            'by_level' => $byLevel,
        ];

        $levelFilter = strtolower(trim($level));
        $searchTerm = mb_strtolower(trim($search));

        $filtered = array_values(array_filter($parsed, function (array $entry) use ($levelFilter, $searchTerm): bool {
            if ($levelFilter !== '' && $levelFilter !== 'all') {
                if ($levelFilter === 'errors') {
                    if (!in_array($entry['level'], self::ERROR_LEVELS, true)) {
                        return false;
                    }
                } elseif ($levelFilter === 'info') {
                    if (!in_array($entry['level'], ['info', 'notice'], true)) {
                        return false;
                    }
                } elseif ($entry['level'] !== $levelFilter) {
                    return false;
                }
            }

            if ($searchTerm !== '') {
                $haystack = mb_strtolower(
                    $entry['timestamp'] . ' ' . $entry['level'] . ' ' . $entry['environment'] . ' ' . $entry['message'] . ' ' . $entry['context']
                );
                if (!str_contains($haystack, $searchTerm)) {
                    return false;
                }
            }

            return true;
        }));

        $totalMatched = count($filtered);
        $entries = array_slice($filtered, 0, $limit);

        return [
            'files' => $files,
            'current_file' => [
                'name' => $targetName,
                'exists' => true,
                'size_bytes' => $size,
                'size_formatted' => $this->formatBytes($size),
                'modified_at' => $mtime > 0 ? Carbon::createFromTimestamp($mtime)->format('Y-m-d H:i:s') : null,
                'truncated' => $truncated,
            ],
            'counts' => $counts,
            'total_matched' => $totalMatched,
            'entries' => $entries,
        ];
    }

    /**
     * Lightweight summary for the main Super Admin dashboard.
     *
     * @return array<string, mixed>
     */
    public function summary(int $recentLimit = 5): array
    {
        $result = $this->read(null, 'errors', '', $recentLimit, 524288);

        return [
            'file' => $result['current_file']['name'] ?? 'laravel.log',
            'errors_count' => (int) ($result['counts']['errors'] ?? 0),
            'warnings_count' => (int) ($result['counts']['warning'] ?? 0),
            'total_entries' => (int) ($result['counts']['all'] ?? 0),
            'recent_errors' => $result['entries'] ?? [],
        ];
    }

    /**
     * Truncate a log file safely without deleting it (preserves file permissions/handles).
     *
     * @return array<string, mixed>
     */
    public function clear(?string $file = null): array
    {
        $files = $this->listFiles();
        $targetName = $this->resolveTargetFileName($file, $files);
        $path = $this->resolveSafePath($targetName);

        if (!is_file($path)) {
            return [
                'file' => $targetName,
                'cleared' => false,
                'existed' => false,
            ];
        }

        $written = @file_put_contents($path, '', LOCK_EX);

        return [
            'file' => $targetName,
            'cleared' => $written !== false,
            'existed' => true,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $files
     */
    protected function resolveTargetFileName(?string $file, array $files): string
    {
        $requested = trim((string) ($file ?? ''));
        if ($requested !== '') {
            if (!$this->isValidFileName($requested)) {
                throw new InvalidArgumentException('اسم ملف السجل غير صالح.');
            }

            return $requested;
        }

        if (!empty($files)) {
            return $files[0]['name'];
        }

        return 'laravel.log';
    }

    protected function resolveSafePath(string $fileName): string
    {
        if (!$this->isValidFileName($fileName)) {
            throw new InvalidArgumentException('اسم ملف السجل غير صالح.');
        }

        $dir = $this->logsDirectory();
        $path = $dir . DIRECTORY_SEPARATOR . $fileName;

        $realDir = realpath($dir);
        if ($realDir !== false && is_file($path)) {
            $realPath = realpath($path);
            if ($realPath === false || !str_starts_with($realPath, $realDir . DIRECTORY_SEPARATOR)) {
                throw new InvalidArgumentException('مسار ملف السجل غير مصرح به.');
            }
        }

        return $path;
    }

    protected function isValidFileName(string $name): bool
    {
        return $name !== ''
            && basename($name) === $name
            && preg_match('/^[A-Za-z0-9._-]+\.log$/', $name) === 1;
    }

    protected function isLaravelLogFile(string $name): bool
    {
        return $name === 'laravel.log' || preg_match('/^laravel-\d{4}-\d{2}-\d{2}\.log$/', $name) === 1;
    }

    protected function normalizeDate(?string $value): ?string
    {
        $v = trim((string) ($value ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : null;
    }

    protected function normalizeTime(?string $value, bool $isEnd): ?string
    {
        $v = trim((string) ($value ?? ''));
        if (preg_match('/^\d{2}:\d{2}$/', $v) === 1) {
            return $v . ($isEnd ? ':59' : ':00');
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $v) === 1) {
            return $v;
        }

        return null;
    }

    protected function readTail(string $path, int $size, int $maxBytes): string
    {
        if ($size <= 0) {
            return '';
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        try {
            $offset = max(0, $size - $maxBytes);
            if ($offset > 0) {
                fseek($handle, $offset, SEEK_SET);
                // Discard the partial first line so parsing starts on a clean line boundary
                fgets($handle);
            }

            return (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Parse Monolog/Laravel formatted text into structured entries.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseEntries(string $content): array
    {
        if (trim($content) === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $entries = [];
        $current = null;

        foreach ($lines as $line) {
            if (preg_match(self::ENTRY_PATTERN, $line, $m) === 1) {
                if ($current !== null) {
                    $entries[] = $this->finalizeEntry($current, count($entries));
                }

                $current = [
                    'timestamp' => str_replace('T', ' ', $m[1]),
                    'environment' => $m[2],
                    'level' => strtolower($m[3]),
                    'message' => $m[4],
                    'extra_lines' => [],
                ];
            } elseif ($current !== null) {
                $current['extra_lines'][] = $line;
            }
        }

        if ($current !== null) {
            $entries[] = $this->finalizeEntry($current, count($entries));
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function finalizeEntry(array $raw, int $index): array
    {
        $message = $this->redactSecrets(trim((string) $raw['message']));
        $extra = trim(implode("\n", $raw['extra_lines']));
        $context = '';

        // If the single line ends with a JSON context blob like {"exception":"[object] ..."}, separate it cleanly when huge
        if ($extra !== '') {
            $context = $this->redactSecrets($extra);
        } elseif (strlen($message) > 260 && preg_match('/^(.*?)(\s+\{.*\})$/s', $message, $parts) === 1) {
            $message = trim($parts[1]);
            $context = trim($parts[2]);
        }

        if (mb_strlen($context) > 8000) {
            $context = mb_substr($context, 0, 8000) . "\n... [تم اختصار باقي التتبع]";
        }

        $summaryMessage = mb_strlen($message) > 500
            ? mb_substr($message, 0, 500) . '…'
            : $message;

        return [
            'id' => substr(sha1($raw['timestamp'] . '|' . $raw['level'] . '|' . $summaryMessage . '|' . $index), 0, 12),
            'timestamp' => $raw['timestamp'],
            'environment' => $raw['environment'],
            'level' => $raw['level'],
            'is_error' => in_array($raw['level'], self::ERROR_LEVELS, true),
            'message' => $summaryMessage,
            'context' => $context,
            'has_context' => $context !== '',
        ];
    }

    protected function redactSecrets(string $text): string
    {
        $text = preg_replace('/AIza[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $text) ?? $text;
        $text = preg_replace('/\bAQ\.[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $text) ?? $text;
        $text = preg_replace('/sk-[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $text) ?? $text;
        $text = preg_replace('/Bearer\s+[A-Za-z0-9._\-]{16,}/i', 'Bearer [REDACTED]', $text) ?? $text;

        return $text;
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return round($bytes / 1048576, 2) . ' MB';
    }
}
