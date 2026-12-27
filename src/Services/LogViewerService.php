<?php

namespace Fqathf\Loglytics\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Fqathf\Loglytics\Models\LogBugStatus;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Throwable;

class LogViewerService
{
    /** @var array<int, string> */
    public const LOG_LEVELS = [
        'EMERGENCY',
        'ALERT',
        'CRITICAL',
        'ERROR',
        'WARNING',
        'NOTICE',
        'INFO',
        'DEBUG',
    ];

    /** @var array<int, string> */
    public const CRASH_LEVELS = [
        'EMERGENCY',
        'ALERT',
        'CRITICAL',
        'ERROR',
    ];

    protected const ENTRY_START_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:?\d{2}|Z)?)\]\s+([\w\-.]+)\.([A-Za-z]+):\s*(.*)$/';

    protected const MAX_LINES_PER_ENTRY = 80;

    protected const MAX_STACK_FRAMES = 50;

    protected string $logPath;

    /** @var array<string, string|null> */
    protected array $userNameCache = [];

    public function __construct(?string $logPath = null)
    {
        $configuredPath = $logPath ?? config('loglytics.log_path');
        $this->logPath = is_string($configuredPath) && $configuredPath !== ''
            ? $configuredPath
            : storage_path('logs');
    }

    /**
     * Validate and resolve filename to a safe absolute path within logPath.
     * Throws InvalidArgumentException on invalid filenames or directory traversal attempts.
     */
    protected function safePath(string $filename): string
    {
        $filename = basename($filename);

        if ($filename === '' || $filename === '.' || $filename === '..') {
            throw new InvalidArgumentException("Invalid log filename: '{$filename}'.");
        }

        $logPathReal = realpath($this->logPath);

        if ($logPathReal === false) {
            throw new InvalidArgumentException(
                "Log path does not exist: '{$this->logPath}'."
            );
        }

        $expectedPath = $logPathReal . DIRECTORY_SEPARATOR . $filename;
        if (strpos($expectedPath, $logPathReal . DIRECTORY_SEPARATOR) !== 0 && $expectedPath !== $logPathReal) {
            throw new InvalidArgumentException(
                "Directory traversal detected: '{$filename}' resolves outside log directory."
            );
        }

        return $expectedPath;
    }

    /**
     * List available log files in the configured log directory.
     *
     * @return Collection<int, array{name: string, path: string, size: string, size_bytes: int, modified: string}>
     */
    public function getLogFiles(): Collection
    {
        if (!File::isDirectory($this->logPath)) {
            return collect();
        }

        $allowed = config('loglytics.allowed_extensions', ['log']);
        $files = File::files($this->logPath);

        return collect($files)
            ->filter(fn ($file) => in_array(pathinfo((string) $file, PATHINFO_EXTENSION), $allowed, true))
            ->map(function ($file): array {
                $sizeBytes = (int) $file->getSize();

                return [
                    'name' => $file->getFilename(),
                    'path' => $file->getPathname(),
                    'size' => $this->formatBytes($sizeBytes),
                    'size_bytes' => $sizeBytes,
                    'modified' => Carbon::createFromTimestamp($file->getMTime())->format('Y-m-d H:i:s'),
                ];
            })
            ->sortByDesc('modified')
            ->values();
    }

    protected function cacheStore(): CacheRepository
    {
        $store = config('loglytics.cache.store');

        return is_string($store) && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }

    protected function cacheVersionKey(): string
    {
        $prefix = config('loglytics.cache.prefix', 'loglytics');

        return "{$prefix}:cache_version";
    }

    protected function getCacheVersion(): int
    {
        try {
            return (int) $this->cacheStore()->get($this->cacheVersionKey(), 1);
        } catch (Throwable $e) {
            return 1;
        }
    }

    protected function cacheKey(string $filename, ?string $startDate, ?string $endDate, ?string $level): string
    {
        $prefix = config('loglytics.cache.prefix', 'loglytics');
        $version = $this->getCacheVersion();
        $fingerprint = 'missing';

        try {
            $filePath = $this->safePath($filename);
            if (is_file($filePath)) {
                clearstatcache(true, $filePath);
                $fingerprint = (string) @filemtime($filePath) . ':' . (string) @filesize($filePath);
            }
        } catch (InvalidArgumentException $e) {
            $fingerprint = 'invalid';
        }

        $hash = sha1(implode('|', [
            $filename,
            $fingerprint,
            (string) $startDate,
            (string) $endDate,
            strtoupper((string) $level),
        ]));

        return "{$prefix}:parsed:v{$version}:{$hash}";
    }

    /**
     * Parse a log file with optional date range and level filtering.
     *
     * @return array{
     *     errors: Collection<string, Collection<int, array<string, mixed>>>,
     *     summary: Collection<int, array<string, mixed>>,
     *     total: int,
     *     unique_exceptions: int
     * }
     */
    public function parseLogFile(
        ?string $filename = 'laravel.log',
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $level = null
    ): array {
        $resolvedFilename = $filename ?? 'laravel.log';
        $cacheEnabled = (bool) config('loglytics.cache.enabled', true);
        $cacheTtl = max(1, (int) config('loglytics.cache.ttl', 60));

        if ($cacheEnabled) {
            $key = $this->cacheKey($resolvedFilename, $startDate, $endDate, $level);

            return $this->cacheStore()->remember(
                $key,
                $cacheTtl,
                fn () => $this->doParseLogFile($resolvedFilename, $startDate, $endDate, $level)
            );
        }

        return $this->doParseLogFile($resolvedFilename, $startDate, $endDate, $level);
    }

    /**
     * @return array{
     *     errors: Collection<string, Collection<int, array<string, mixed>>>,
     *     summary: Collection<int, array<string, mixed>>,
     *     total: int,
     *     unique_exceptions: int
     * }
     */
    protected function doParseLogFile(
        string $filename = 'laravel.log',
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $level = null
    ): array {
        $filePath = $this->safePath($filename);

        if (!File::exists($filePath)) {
            return [
                'errors' => collect(),
                'summary' => collect(),
                'total' => 0,
                'unique_exceptions' => 0,
            ];
        }

        $fileSize = (int) filesize($filePath);
        $maxFileSize = (int) config('loglytics.max_file_size', 20971520);

        $startCarbon = $this->parseDateBoundary($startDate, false);
        $endCarbon = $this->parseDateBoundary($endDate, true);
        $allowedLevels = $this->normalizeLevelFilter($level);

        if ($fileSize > $maxFileSize) {
            $entries = $this->extractLogEntriesSampled($filePath, $fileSize, $startCarbon, $endCarbon, $allowedLevels);
        } else {
            $entries = $this->extractLogEntriesStream($filePath, $startCarbon, $endCarbon, $allowedLevels);
        }

        if ($entries->isEmpty()) {
            return [
                'errors' => collect(),
                'summary' => collect(),
                'total' => 0,
                'unique_exceptions' => 0,
            ];
        }

        // Batch-resolve user names and bug statuses (eliminates N+1 and full-table scans)
        $userIds = $entries->pluck('user_id')->filter(fn ($id) => $id !== null && $id !== '')->unique()->values()->all();
        $userNames = $this->resolveUserNames($userIds);

        $hashes = $entries->pluck('hash')->filter()->unique()->values()->all();
        $bugStatuses = $this->getBugStatusesForHashes($hashes);

        /** @var Collection<int, array<string, mixed>> $entries */
        $entries = $entries->map(function (array $entry) use ($bugStatuses, $userNames): array {
            if ($entry['user_id'] !== null && $entry['user_id'] !== '') {
                $entry['user_name'] = $userNames[(string) $entry['user_id']] ?? null;
            }

            /** @var LogBugStatus|null $bugStatus */
            $bugStatus = $bugStatuses->get($entry['hash']);
            $entry['bug_status'] = $bugStatus ? $bugStatus->status : 'open';
            $entry['solved_by'] = $bugStatus && $bugStatus->solvedBy ? $bugStatus->solvedBy->getAttribute('name') : null;
            $entry['solved_at'] = $bugStatus && $bugStatus->solved_at ? $bugStatus->solved_at->format('Y-m-d H:i:s') : null;
            $entry['bug_notes'] = $bugStatus ? $bugStatus->notes : null;

            return $entry;
        });

        /** @var Collection<string, Collection<int, array<string, mixed>>> $grouped */
        $grouped = $entries->groupBy('exception_type');

        /** @var Collection<int, array<string, mixed>> $summary */
        $summary = $grouped->map(function (Collection $items, string $exceptionType): array {
            $latestEntry = $items->sortByDesc('datetime')->first();
            $solvedCount = $items->where('bug_status', 'solved')->count();
            $openCount = $items->where('bug_status', 'open')->count();

            return [
                'exception_type' => $exceptionType,
                'exception_short' => class_basename($exceptionType) ?: $exceptionType,
                'count' => $items->count(),
                'latest_occurrence' => $latestEntry['datetime'] ?? null,
                'latest_message' => $latestEntry['message'] ?? null,
                'latest_file' => $latestEntry['file'] ?? null,
                'latest_line' => $latestEntry['line'] ?? null,
                'trend' => $this->calculateTrend($items),
                'severity' => $this->getSeverity($items->count()),
                'solved_count' => $solvedCount,
                'open_count' => $openCount,
            ];
        })->sortByDesc('count')->values();

        return [
            'errors' => $grouped,
            'summary' => $summary,
            'total' => $entries->count(),
            'unique_exceptions' => $grouped->count(),
        ];
    }

    /**
     * Stream-based log extraction — reads file line-by-line via fopen/fgets
     * and retains the most recent matching entries up to max_entries.
     *
     * @param  array<int, string>|null  $allowedLevels
     * @return Collection<int, array<string, mixed>>
     */
    protected function extractLogEntriesStream(
        string $filePath,
        ?Carbon $startCarbon = null,
        ?Carbon $endCarbon = null,
        ?array $allowedLevels = null
    ): Collection {
        $handle = @fopen($filePath, 'rb');

        if (!$handle) {
            return collect();
        }

        $maxEntries = max(1, (int) config('loglytics.max_entries', 2000));

        try {
            $lineGenerator = (static function ($handle) {
                while (($line = fgets($handle)) !== false) {
                    yield $line;
                }
            })($handle);

            return $this->parseLinesToEntries($lineGenerator, $maxEntries, $startCarbon, $endCarbon, $allowedLevels);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Sampled extraction for very large files (> max_file_size).
     *
     * @param  array<int, string>|null  $allowedLevels
     * @return Collection<int, array<string, mixed>>
     */
    protected function extractLogEntriesSampled(
        string $filePath,
        int $fileSize,
        ?Carbon $startCarbon = null,
        ?Carbon $endCarbon = null,
        ?array $allowedLevels = null
    ): Collection {
        $allEntries = collect();
        $chunkSize = 5 * 1024 * 1024;
        $maxEntries = max(1, (int) config('loglytics.max_entries', 2000));

        $positions = array_values(array_unique([
            0,
            (int) ($fileSize * 0.25),
            (int) ($fileSize * 0.5),
            (int) ($fileSize * 0.75),
            max(0, $fileSize - $chunkSize),
        ]));

        $entriesPerChunk = max(1, (int) ceil($maxEntries / count($positions)));

        foreach ($positions as $position) {
            $content = $this->readChunkAtPosition($filePath, $position, $chunkSize);
            if ($content === '') {
                continue;
            }

            $entries = $this->extractLogEntriesFromChunk($content, $entriesPerChunk, $startCarbon, $endCarbon, $allowedLevels);
            $allEntries = $allEntries->merge($entries);
            unset($content, $entries);
        }

        $unique = $allEntries->unique('hash')->values();

        if ($unique->count() > $maxEntries) {
            return $unique->slice(-$maxEntries)->values();
        }

        return $unique;
    }

    protected function readChunkAtPosition(string $filePath, int $position, int $chunkSize): string
    {
        $handle = @fopen($filePath, 'rb');
        if (!$handle) {
            return '';
        }

        fseek($handle, $position);
        $content = fread($handle, $chunkSize);
        fclose($handle);

        if ($content === false || $content === '') {
            return '';
        }

        if ($position > 0) {
            $firstNewEntry = strpos($content, "\n[");
            if ($firstNewEntry !== false) {
                $content = substr($content, $firstNewEntry + 1);
            } else {
                // Mid-entry fragment without a clean entry boundary
                return '';
            }
        }

        return $content;
    }

    /**
     * Parse log entries from a raw string chunk (used by sampling for large files).
     *
     * @param  array<int, string>|null  $allowedLevels
     * @return Collection<int, array<string, mixed>>
     */
    protected function extractLogEntriesFromChunk(
        string $content,
        ?int $maxEntries = null,
        ?Carbon $startCarbon = null,
        ?Carbon $endCarbon = null,
        ?array $allowedLevels = null
    ): Collection {
        $limit = max(1, $maxEntries ?? (int) config('loglytics.max_entries', 2000));
        $lines = explode("\n", $content);

        return $this->parseLinesToEntries($lines, $limit, $startCarbon, $endCarbon, $allowedLevels);
    }

    /**
     * Unified line parser using an O(1) circular buffer to retain the newest matching entries.
     *
     * @param  iterable<int, string>  $lines
     * @param  array<int, string>|null  $allowedLevels
     * @return Collection<int, array<string, mixed>>
     */
    protected function parseLinesToEntries(
        iterable $lines,
        int $maxEntries,
        ?Carbon $startCarbon = null,
        ?Carbon $endCarbon = null,
        ?array $allowedLevels = null
    ): Collection {
        $buffer = [];
        $pos = 0;
        $totalMatched = 0;

        $currentEntry = null;
        $currentLines = [];

        /**
         * @param  array<string, mixed>  $entryHeader
         * @param  array<int, string>  $entryLines
         */
        $flushEntry = function (array $entryHeader, array $entryLines) use (
            &$buffer,
            &$pos,
            &$totalMatched,
            $maxEntries,
            $startCarbon,
            $endCarbon,
            $allowedLevels
        ): void {
            if (!$this->matchesHeaderFilters($entryHeader, $startCarbon, $endCarbon, $allowedLevels)) {
                return;
            }

            $entry = $this->processLogEntry($entryHeader, $entryLines);
            if ($entry === null) {
                return;
            }

            $buffer[$pos] = $entry;
            $pos = ($pos + 1) % $maxEntries;
            $totalMatched++;
        };

        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine, "\r\n");

            if (preg_match(self::ENTRY_START_PATTERN, $line, $match)) {
                if ($currentEntry !== null && $currentLines !== []) {
                    $flushEntry($currentEntry, $currentLines);
                }

                $currentEntry = [
                    'raw_datetime' => $match[1],
                    'environment' => $match[2],
                    'level' => strtoupper($match[3]),
                    'first_message' => trim($match[4]),
                    'raw_first_line' => $line,
                ];
                $currentLines = [$match[4]];
            } elseif ($currentEntry !== null) {
                if (count($currentLines) < self::MAX_LINES_PER_ENTRY) {
                    $currentLines[] = $line;
                }
            }
        }

        if ($currentEntry !== null && $currentLines !== []) {
            $flushEntry($currentEntry, $currentLines);
        }

        if ($totalMatched === 0) {
            return collect();
        }

        if ($totalMatched <= $maxEntries) {
            return collect($buffer);
        }

        return collect(array_merge(
            array_slice($buffer, $pos),
            array_slice($buffer, 0, $pos)
        ));
    }

    /**
     * Fast pre-filter on parsed header metadata before running full exception/JSON extraction.
     *
     * @param  array<string, mixed>  $header
     * @param  array<int, string>|null  $allowedLevels
     */
    protected function matchesHeaderFilters(
        array &$header,
        ?Carbon $startCarbon,
        ?Carbon $endCarbon,
        ?array $allowedLevels
    ): bool {
        if ($allowedLevels !== null && !in_array($header['level'], $allowedLevels, true)) {
            return false;
        }

        try {
            $datetimeCarbon = Carbon::parse($header['raw_datetime']);
        } catch (Throwable $e) {
            return false;
        }

        $header['datetime_carbon'] = $datetimeCarbon;
        $header['datetime'] = $datetimeCarbon->format('Y-m-d H:i:s');

        if ($startCarbon !== null && $datetimeCarbon->lt($startCarbon)) {
            return false;
        }

        if ($endCarbon !== null && $datetimeCarbon->gt($endCarbon)) {
            return false;
        }

        return true;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterByLevel(Collection $entries, string $level): Collection
    {
        $levels = $this->normalizeLevelFilter($level);
        if ($levels === null) {
            return $entries->values();
        }

        return $entries->filter(function (array $entry) use ($levels) {
            return in_array(strtoupper((string) $entry['level']), $levels, true);
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterByDateRange(Collection $entries, ?string $startDate, ?string $endDate): Collection
    {
        $startCarbon = $this->parseDateBoundary($startDate, false);
        $endCarbon = $this->parseDateBoundary($endDate, true);

        return $entries->filter(function (array $entry) use ($startCarbon, $endCarbon) {
            $datetime = $entry['datetime_carbon'] ?? null;
            if (!$datetime instanceof Carbon) {
                return false;
            }
            if ($startCarbon !== null && $datetime->lt($startCarbon)) {
                return false;
            }
            if ($endCarbon !== null && $datetime->gt($endCarbon)) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Safely parse a date string to startOfDay or endOfDay Carbon instance.
     */
    protected function parseDateBoundary(?string $date, bool $endOfDay): ?Carbon
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        try {
            $parsed = Carbon::parse($date);

            return $endOfDay ? $parsed->endOfDay() : $parsed->startOfDay();
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<int, string>|null
     */
    protected function normalizeLevelFilter(?string $level): ?array
    {
        if ($level === null || trim($level) === '') {
            return null;
        }

        $levels = array_values(array_filter(array_map(
            fn (string $lvl) => strtoupper(trim($lvl)),
            explode(',', $level)
        )));

        if (empty($levels) || in_array('ALL', $levels, true)) {
            return null;
        }

        return $levels;
    }

    /**
     * Fetch bug statuses only for the log hashes present in the current result set.
     *
     * @param  array<int, string>  $hashes
     * @return Collection<string, LogBugStatus>
     */
    protected function getBugStatusesForHashes(array $hashes): Collection
    {
        if (empty($hashes)) {
            return collect();
        }

        try {
            $results = collect();
            foreach (array_chunk($hashes, 500) as $chunk) {
                $chunkStatuses = LogBugStatus::with('solvedBy')
                    ->whereIn('log_hash', $chunk)
                    ->get();
                $results = $results->merge($chunkStatuses);
            }

            return $results->keyBy('log_hash');
        } catch (Throwable $e) {
            return collect();
        }
    }

    /**
     * Retrieve log entries matching a specific exception type.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getErrorsByType(
        string $filename,
        string $exceptionType,
        ?int $limit = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $level = null
    ): Collection {
        $parsed = $this->parseLogFile($filename, $startDate, $endDate, $level);
        $normalizedSearch = $this->normalizeBackslashes($exceptionType);

        $result = $parsed['errors']->get($exceptionType);
        if ($result === null) {
            $result = $parsed['errors']->get($normalizedSearch);
        }

        if ($result === null) {
            foreach ($parsed['errors'] as $key => $items) {
                if ($this->normalizeBackslashes((string) $key) === $normalizedSearch) {
                    $result = $items;
                    break;
                }
            }
        }

        $collection = ($result ?? collect())->sortByDesc('datetime');

        if ($limit !== null && $limit > 0) {
            $collection = $collection->take($limit);
        }

        return $collection->values();
    }

    /**
     * Find a single log entry by its SHA-256 hash.
     *
     * @return array<string, mixed>|null
     */
    public function getLogDetail(string $filename, string $hash): ?array
    {
        $parsed = $this->parseLogFile($filename);
        foreach ($parsed['errors'] as $entries) {
            $found = $entries->firstWhere('hash', $hash);
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $currentEntry
     * @param  array<int, string>  $currentLines
     * @return array<string, mixed>|null
     */
    protected function processLogEntry(array $currentEntry, array $currentLines): ?array
    {
        $messageBlock = implode("\n", $currentLines);
        $parsed = $this->parseExceptionMessage($messageBlock);

        $message = $parsed['message'] !== '' ? $parsed['message'] : (string) $currentEntry['first_message'];
        $exceptionType = $parsed['exception_type'];

        if ($exceptionType === 'Unknown' && !empty($currentEntry['first_message'])) {
            if (!empty($parsed['exception_class'])) {
                $exceptionType = $parsed['exception_class'];
            } elseif (preg_match('/^(SQLSTATE\[.+?\])/', (string) $currentEntry['first_message'])) {
                $exceptionType = 'Illuminate\Database\QueryException';
            } elseif (stripos((string) $currentEntry['first_message'], 'Connection refused') !== false) {
                $exceptionType = 'Illuminate\Database\QueryException';
            }
        }

        $datetimeCarbon = $currentEntry['datetime_carbon'] ?? Carbon::parse((string) ($currentEntry['datetime'] ?? $currentEntry['raw_datetime']));
        $datetime = $currentEntry['datetime'] ?? $datetimeCarbon->format('Y-m-d H:i:s');

        $rawBody = count($currentLines) > 1
            ? "\n" . implode("\n", array_slice($currentLines, 1))
            : '';

        return [
            'datetime' => $datetime,
            'datetime_carbon' => $datetimeCarbon,
            'environment' => $currentEntry['environment'],
            'level' => $currentEntry['level'],
            'message' => $message,
            'exception_type' => $exceptionType,
            'exception_code' => $parsed['exception_code'],
            'error_code' => $parsed['error_code'],
            'user_id' => $parsed['user_id'],
            'user_name' => null,
            'file' => $parsed['file'],
            'line' => $parsed['line'],
            'stacktrace' => $parsed['stacktrace'],
            'context_url' => $parsed['context_url'],
            'context_method' => $parsed['context_method'],
            'raw' => $currentEntry['raw_first_line'] . $rawBody,
            'hash' => hash('sha256', $datetime . $exceptionType . $message),
        ];
    }

    /**
     * Extract message, JSON context, exception class/code, file/line, and stacktrace.
     *
     * @return array<string, mixed>
     */
    protected function parseExceptionMessage(string $messageBlock): array
    {
        $result = [
            'message' => '',
            'exception_type' => 'Unknown',
            'exception_code' => null,
            'error_code' => null,
            'user_id' => null,
            'exception_class' => null,
            'context_url' => null,
            'context_method' => null,
            'file' => null,
            'line' => null,
            'stacktrace' => [],
        ];

        $decodedExceptionText = null;
        $jsonContextStart = $this->findContextJsonStart($messageBlock);

        if ($jsonContextStart !== null) {
            $result['message'] = trim(substr($messageBlock, 0, $jsonContextStart));
            $jsonCandidate = substr($messageBlock, $jsonContextStart);
            $jsonData = $this->decodeContextJson($jsonCandidate);

            if (is_array($jsonData)) {
                if (!empty($jsonData['error_code']) && is_scalar($jsonData['error_code'])) {
                    $result['error_code'] = (string) $jsonData['error_code'];
                }

                $rawUserId = $jsonData['user_id'] ?? $jsonData['userId'] ?? null;
                if ($rawUserId !== null && is_scalar($rawUserId) && (string) $rawUserId !== '') {
                    $result['user_id'] = is_int($rawUserId) || ctype_digit((string) $rawUserId)
                        ? (int) $rawUserId
                        : (string) $rawUserId;
                }

                if (!empty($jsonData['exception_class']) && is_string($jsonData['exception_class'])) {
                    $result['exception_class'] = $this->normalizeBackslashes($jsonData['exception_class']);
                }

                if (!empty($jsonData['url']) && is_string($jsonData['url'])) {
                    $result['context_url'] = $jsonData['url'];
                }

                if (!empty($jsonData['method']) && is_string($jsonData['method'])) {
                    $result['context_method'] = strtoupper($jsonData['method']);
                }

                if (!empty($jsonData['file']) && is_string($jsonData['file'])) {
                    $result['file'] = $this->normalizeBackslashes($jsonData['file']);
                }

                if (!empty($jsonData['line']) && is_numeric($jsonData['line'])) {
                    $result['line'] = (int) $jsonData['line'];
                }

                if (!empty($jsonData['exception']) && is_string($jsonData['exception'])) {
                    $decodedExceptionText = $jsonData['exception'];
                }
            }
        } else {
            // Plain message (first line if multiline stacktrace follows)
            $firstLineBreak = strpos($messageBlock, "\n");
            $result['message'] = trim($firstLineBreak !== false ? substr($messageBlock, 0, $firstLineBreak) : $messageBlock);
        }

        // Fallback for custom error code pattern in message or context
        if (empty($result['error_code']) && preg_match('/\[(ERR-\d{6}-[A-Z0-9]{6})\]/', $messageBlock, $errCodeMatch)) {
            $result['error_code'] = $errCodeMatch[1];
        }

        // Parse exception metadata from decoded exception text (handles escaped \n) or raw block
        $exceptionSearchText = $decodedExceptionText !== null
            ? $decodedExceptionText . "\n" . $messageBlock
            : $messageBlock;

        // Supports integer, negative, and SQLSTATE string codes (e.g. 0, -1, 42S02, HY000)
        $exceptionPattern = '/\[object\]\s*\(([A-Za-z0-9_\\\\]+)\s*\(code:\s*([^)]+)\)/';
        if (preg_match($exceptionPattern, $exceptionSearchText, $exMatch)) {
            $result['exception_type'] = $this->normalizeBackslashes(trim($exMatch[1]));
            $result['exception_code'] = trim($exMatch[2]);
        }

        if (empty($result['file'])) {
            $filePattern = '/\bat\s+([^\r\n]+?):(\d+)\)/';
            if (preg_match($filePattern, $exceptionSearchText, $fileMatch)) {
                $result['file'] = $this->normalizeBackslashes(trim($fileMatch[1]));
                $result['line'] = (int) $fileMatch[2];
            }
        }

        $stackSearchText = $decodedExceptionText !== null && str_contains($decodedExceptionText, '#0 ')
            ? $decodedExceptionText
            : $messageBlock;

        $stacktracePattern = '/#(\d+)\s+([^\r\n]+)/';
        if (preg_match_all($stacktracePattern, $stackSearchText, $stackMatches, PREG_SET_ORDER)) {
            $maxStackFrames = min(count($stackMatches), self::MAX_STACK_FRAMES);
            for ($i = 0; $i < $maxStackFrames; $i++) {
                $result['stacktrace'][] = [
                    'index' => (int) $stackMatches[$i][1],
                    'trace' => trim($stackMatches[$i][2]),
                ];
            }
        }

        return $result;
    }

    /**
     * Find the byte offset where a trailing JSON context object begins in a log message block.
     */
    protected function findContextJsonStart(string $messageBlock): ?int
    {
        // Fast path for known Laravel/Loglytics JSON context objects
        if (preg_match('/(?:\s|^)(\{"(?:exception|error_code|userId|user_id|exception_class|url|method)[^"]*"\s*:)/s', $messageBlock, $m, PREG_OFFSET_CAPTURE)) {
            return (int) $m[1][1];
        }

        // Generic trailing JSON object on the first line (e.g. `User action {"foo":"bar"}`)
        $firstLineEnd = strpos($messageBlock, "\n");
        $firstLine = $firstLineEnd !== false ? substr($messageBlock, 0, $firstLineEnd) : $messageBlock;
        $trimmedFirstLine = rtrim($firstLine);

        if (str_ends_with($trimmedFirstLine, '}')) {
            $bracePos = strpos($trimmedFirstLine, ' {"');
            if ($bracePos !== false) {
                $candidate = substr($trimmedFirstLine, $bracePos + 1);
                if ($this->decodeContextJson($candidate) !== null) {
                    return $bracePos + 1;
                }
            }
        }

        return null;
    }

    /**
     * Decode a JSON context fragment, tolerating trailing stacktrace text and unescaped PHP namespace backslashes.
     *
     * @return array<string, mixed>|null
     */
    protected function decodeContextJson(string $candidate): ?array
    {
        $candidates = [];

        // If the first line ends with '}', prefer decoding just the first line first
        // so braces inside trailing stacktrace lines don't corrupt JSON boundaries.
        $firstNewline = strpos($candidate, "\n");
        if ($firstNewline !== false) {
            $firstLine = rtrim(substr($candidate, 0, $firstNewline));
            if (str_ends_with($firstLine, '}')) {
                $candidates[] = $firstLine;
            }
        }

        $lastBrace = strrpos($candidate, '}');
        if ($lastBrace !== false) {
            $fullCandidate = substr($candidate, 0, $lastBrace + 1);
            if (!in_array($fullCandidate, $candidates, true)) {
                $candidates[] = $fullCandidate;
            }
        }

        foreach ($candidates as $jsonString) {
            $decoded = @json_decode($jsonString, true);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Tolerate literal newlines inside JSON strings (Monolog allowInlineLineBreaks)
            // and unescaped PHP namespace backslashes (e.g. Illuminate\Database\QueryException)
            $sanitized = preg_replace('/\\\\(?!["\\\\\/bfnrtu])/', '\\\\\\\\', $jsonString);
            if ($sanitized !== null) {
                $sanitized = str_replace(["\r\n", "\r", "\n"], ['\\n', '\\n', '\\n'], $sanitized);
                $decoded = @json_decode($sanitized, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    protected function normalizeBackslashes(string $string): string
    {
        while (strpos($string, '\\\\') !== false) {
            $string = str_replace('\\\\', '\\', $string);
        }

        return $string;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     */
    protected function calculateTrend(Collection $items): string
    {
        $now = Carbon::now();
        $cutoff = $now->copy()->subDay();
        $recentCount = $items->filter(function (array $item) use ($cutoff) {
            $datetime = $item['datetime_carbon'] ?? null;

            return $datetime instanceof Carbon && $datetime->greaterThan($cutoff);
        })->count();

        $totalCount = $items->count();
        if ($totalCount <= 1) {
            return 'stable';
        }

        $ratio = $recentCount / $totalCount;
        if ($ratio > 0.5) {
            return 'increasing';
        }
        if ($ratio > 0.2) {
            return 'stable';
        }

        return 'decreasing';
    }

    protected function getSeverity(int $count): string
    {
        if ($count >= 50) {
            return 'critical';
        }
        if ($count >= 20) {
            return 'high';
        }
        if ($count >= 5) {
            return 'medium';
        }

        return 'low';
    }

    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float) $bytes;
        $index = 0;

        while ($size >= 1024 && $index < count($units) - 1) {
            $size /= 1024;
            $index++;
        }

        return round($size, 2) . ' ' . $units[$index];
    }

    public function deleteLogFile(string $filename): bool
    {
        $filePath = $this->safePath($filename);
        $allowed = config('loglytics.allowed_extensions', ['log']);
        if (File::exists($filePath) && in_array(pathinfo($filePath, PATHINFO_EXTENSION), $allowed, true)) {
            $deleted = File::delete($filePath);
            if ($deleted) {
                $this->clearCache();
            }

            return $deleted;
        }

        return false;
    }

    /**
     * Archive the main laravel.log file and initialize a fresh empty file.
     *
     * @return array{success: bool, message: string, archive_file?: string}
     */
    public function archiveLogFile(): array
    {
        $filePath = $this->safePath('laravel.log');

        if (File::exists($filePath)) {
            $newFilename = 'loglytics-' . date('dmY') . '.log';
            $newFilePath = $this->logPath . DIRECTORY_SEPARATOR . $newFilename;

            if (File::exists($newFilePath)) {
                $newFilename = 'loglytics-' . date('dmY-His') . '.log';
                $newFilePath = $this->logPath . DIRECTORY_SEPARATOR . $newFilename;
            }

            if (File::move($filePath, $newFilePath)) {
                File::put($filePath, '');
                $this->clearCache();

                return [
                    'success' => true,
                    'message' => 'Log file archived as ' . $newFilename,
                    'archive_file' => $newFilename,
                ];
            }
        }

        return [
            'success' => false,
            'message' => 'Failed to archive log file.',
        ];
    }

    public function getLogFilePath(string $filename): ?string
    {
        $filePath = $this->safePath($filename);
        $allowed = config('loglytics.allowed_extensions', ['log']);
        if (File::exists($filePath) && in_array(pathinfo($filePath, PATHINFO_EXTENSION), $allowed, true)) {
            return $filePath;
        }

        return null;
    }

    /**
     * Compute dashboard statistics for a log file.
     *
     * @return array<string, mixed>
     */
    public function getStatistics(
        ?string $filename = 'laravel.log',
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $level = null
    ): array {
        $parsed = $this->parseLogFile($filename, $startDate, $endDate, $level);

        return $this->getStatisticsFromParsed($parsed, $startDate, $endDate);
    }

    /**
     * Compute dashboard statistics directly from an already-parsed result (avoids redundant disk reads).
     *
     * @param  array{
     *     errors: Collection<string, Collection<int, array<string, mixed>>>,
     *     summary: Collection<int, array<string, mixed>>,
     *     total: int,
     *     unique_exceptions: int
     * }  $parsed
     * @return array<string, mixed>
     */
    public function getStatisticsFromParsed(array $parsed, ?string $startDate = null, ?string $endDate = null): array
    {
        /** @var Collection<int, array<string, mixed>> $errors */
        $errors = $parsed['errors']->flatten(1);
        $now = Carbon::now();

        $solvedCount = $errors->where('bug_status', 'solved')->count();
        $openCount = $errors->where('bug_status', 'open')->count();

        $eventsByDate = $errors->groupBy(function (array $item) {
            $dt = $item['datetime_carbon'] ?? null;

            return $dt instanceof Carbon ? $dt->format('Y-m-d') : 'unknown';
        });

        $trendLabels = $this->buildDateLabels($eventsByDate, $startDate, $endDate);

        $baseLevels = ['ERROR', 'WARNING', 'INFO', 'DEBUG'];
        $presentLevels = $errors->pluck('level')->map(fn ($l) => strtoupper((string) $l))->unique()->all();
        $chartLevels = $baseLevels;
        foreach (['EMERGENCY', 'ALERT', 'CRITICAL', 'NOTICE'] as $extraLevel) {
            if (in_array($extraLevel, $presentLevels, true)) {
                array_unshift($chartLevels, $extraLevel);
            }
        }

        $trendDatasets = [];
        foreach ($chartLevels as $lvl) {
            $trendDatasets[$lvl] = $trendLabels->map(function (string $date) use ($eventsByDate, $lvl) {
                return $eventsByDate->get($date, collect())->where('level', $lvl)->count();
            })->values();
        }

        $crashFreeLabels = $trendLabels;
        $crashFreeData = $trendLabels->map(function (string $date) use ($eventsByDate) {
            /** @var Collection<int, array<string, mixed>> $dayItems */
            $dayItems = $eventsByDate->get($date, collect());
            $crashCount = $dayItems->filter(function (array $item) {
                return in_array(strtoupper((string) ($item['level'] ?? '')), self::CRASH_LEVELS, true);
            })->count();

            return $crashCount === 0 ? 100 : max(0, 100 - min(100, $crashCount * 2));
        })->values();

        $crashFreeRate = $crashFreeData->isNotEmpty()
            ? round((float) $crashFreeData->avg(), 1)
            : 100.0;

        $weekCutoff = $now->copy()->subWeek();

        return [
            'total_errors' => $parsed['total'],
            'unique_exceptions' => $parsed['unique_exceptions'],
            'errors_today' => $errors->filter(function (array $item) {
                $datetime = $item['datetime_carbon'] ?? null;

                return $datetime instanceof Carbon && $datetime->isToday();
            })->count(),
            'errors_this_week' => $errors->filter(function (array $item) use ($weekCutoff) {
                $datetime = $item['datetime_carbon'] ?? null;

                return $datetime instanceof Carbon && $datetime->greaterThan($weekCutoff);
            })->count(),
            'most_common_exception' => $parsed['summary']->first()['exception_short'] ?? 'N/A',
            'by_level' => $errors->groupBy('level')->map->count(),
            'bugs_solved' => $solvedCount,
            'bugs_open' => $openCount,
            'crash_free_rate' => $crashFreeRate,
            'chart' => [
                'crash_free_labels' => $crashFreeLabels,
                'crash_free_data' => $crashFreeData,
                'trend_labels' => $trendLabels,
                'trend_datasets' => $trendDatasets,
            ],
        ];
    }

    /**
     * Build sorted date labels for charts, filling zero-event gaps for bounded ranges up to 180 days.
     *
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $eventsByDate
     * @return Collection<int, string>
     */
    protected function buildDateLabels(Collection $eventsByDate, ?string $startDate, ?string $endDate): Collection
    {
        $startCarbon = $this->parseDateBoundary($startDate, false);
        $endCarbon = $this->parseDateBoundary($endDate, false);

        if ($startCarbon !== null && $endCarbon !== null && $startCarbon->lte($endCarbon)) {
            $diffDays = $startCarbon->diffInDays($endCarbon);
            if ($diffDays <= 180) {
                $labels = [];
                foreach (CarbonPeriod::create($startCarbon, $endCarbon) as $date) {
                    $labels[] = $date->format('Y-m-d');
                }

                return collect($labels);
            }
        }

        return $eventsByDate->keys()->filter(fn (string $key) => $key !== 'unknown')->sort()->values();
    }

    public function toggleBugStatus(
        string $logHash,
        string $status,
        int|string|null $userId = null,
        ?string $notes = null,
        ?string $exceptionType = null
    ): LogBugStatus {
        $bugStatus = LogBugStatus::updateOrCreate(
            ['log_hash' => $logHash],
            [
                'exception_type' => $exceptionType,
                'status' => $status,
                'solved_by' => $status === 'solved' ? $userId : null,
                'solved_at' => $status === 'solved' ? now() : null,
                'notes' => $notes,
            ]
        );

        $this->clearCache();

        return $bugStatus;
    }

    /**
     * Bulk update bug statuses in a single database transaction and invalidate cache once.
     *
     * @param  array<int, string>  $logHashes
     */
    public function bulkToggleBugStatus(
        array $logHashes,
        string $status,
        int|string|null $userId = null,
        ?string $notes = null,
        ?string $exceptionType = null
    ): int {
        $uniqueHashes = array_values(array_unique(array_filter($logHashes, fn ($h) => is_string($h) && $h !== '')));
        if (empty($uniqueHashes)) {
            return 0;
        }

        $now = now();
        $solvedBy = $status === 'solved' ? $userId : null;
        $solvedAt = $status === 'solved' ? $now : null;

        DB::transaction(function () use ($uniqueHashes, $status, $solvedBy, $solvedAt, $notes, $exceptionType, $now) {
            foreach (array_chunk($uniqueHashes, 250) as $chunk) {
                $rows = array_map(fn (string $hash) => [
                    'log_hash' => $hash,
                    'exception_type' => $exceptionType,
                    'status' => $status,
                    'solved_by' => $solvedBy,
                    'solved_at' => $solvedAt,
                    'notes' => $notes,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);

                LogBugStatus::upsert(
                    $rows,
                    ['log_hash'],
                    ['exception_type', 'status', 'solved_by', 'solved_at', 'notes', 'updated_at']
                );
            }
        });

        $this->clearCache();

        return count($uniqueHashes);
    }

    /**
     * Invalidate all Loglytics cached entries without flushing unrelated host application cache keys.
     */
    public function clearCache(): void
    {
        if (!config('loglytics.cache.enabled', true)) {
            return;
        }

        try {
            $store = $this->cacheStore();
            $versionKey = $this->cacheVersionKey();
            $current = (int) $store->get($versionKey, 1);
            $store->forever($versionKey, $current + 1);
        } catch (Throwable $e) {
            // Silently tolerate unavailable cache backends
        }
    }

    /**
     * Batch-resolve user display names for a list of user IDs (supports integer and UUID primary keys).
     *
     * @param  array<int, int|string>  $userIds
     * @return array<string, string|null>
     */
    protected function resolveUserNames(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }

        $missing = [];
        foreach ($userIds as $id) {
            $key = (string) $id;
            if (!array_key_exists($key, $this->userNameCache)) {
                $missing[$key] = $id;
            }
        }

        if (!empty($missing)) {
            try {
                $userModel = config('loglytics.database.user_model', \App\Models\User::class);
                if (is_string($userModel) && class_exists($userModel)) {
                    $instance = new $userModel();
                    if ($instance instanceof Model) {
                        $keyName = $instance->getKeyName();
                        foreach (array_chunk(array_values($missing), 500) as $chunk) {
                            $users = $userModel::query()->whereIn($keyName, $chunk)->get();
                            foreach ($users as $user) {
                                $this->userNameCache[(string) $user->getKey()] = $user->getAttribute('name');
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                // Ignore database errors if user table/model is unavailable
            }

            foreach (array_keys($missing) as $key) {
                if (!array_key_exists($key, $this->userNameCache)) {
                    $this->userNameCache[$key] = null;
                }
            }
        }

        $resolved = [];
        foreach ($userIds as $id) {
            $key = (string) $id;
            $resolved[$key] = $this->userNameCache[$key] ?? null;
        }

        return $resolved;
    }

    /**
     * Resolve a single user's display name by integer or UUID primary key.
     */
    protected function resolveUserName(int|string $userId): ?string
    {
        $resolved = $this->resolveUserNames([$userId]);

        return $resolved[(string) $userId] ?? null;
    }
}
