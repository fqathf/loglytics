<?php

namespace Fqathf\Loglytics\Services;

use Fqathf\Loglytics\Models\LogBugStatus;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

class LogViewerService
{
    protected string $logPath;

    public function __construct()
    {
        $this->logPath = config('loglytics.log_path') ?? storage_path('logs');
    }

    /**
     * Validate and resolve filename to safe absolute path within logPath.
     * Throws InvalidArgumentException on directory traversal attempts.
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

        // File may not exist yet — construct expected path and validate it's inside logPath
        $expectedPath = $logPathReal . DIRECTORY_SEPARATOR . $filename;
        if (strpos($expectedPath, $logPathReal . DIRECTORY_SEPARATOR) !== 0 && $expectedPath !== $logPathReal) {
            throw new InvalidArgumentException(
                "Directory traversal detected: '{$filename}' resolves outside log directory."
            );
        }

        return $expectedPath;
    }

    public function getLogFiles(): Collection
    {
        if (!File::isDirectory($this->logPath)) {
            return collect();
        }

        $allowed = config('loglytics.allowed_extensions', ['log']);
        $files = File::files($this->logPath);

        return collect($files)
            ->filter(fn($file) => in_array(pathinfo($file, PATHINFO_EXTENSION), $allowed))
            ->map(function ($file) {
                return [
                    'name' => $file->getFilename(),
                    'path' => $file->getPathname(),
                    'size' => $this->formatBytes($file->getSize()),
                    'size_bytes' => $file->getSize(),
                    'modified' => Carbon::createFromTimestamp($file->getMTime())->format('Y-m-d H:i:s'),
                ];
            })
            ->sortByDesc('modified')
            ->values();
    }

    protected function cacheKey(string $filename, ?string $startDate, ?string $endDate, ?string $level): string
    {
        $prefix = config('loglytics.cache.prefix', 'loglytics');
        return "{$prefix}:parsed:{$filename}:{$startDate}:{$endDate}:{$level}";
    }

    public function parseLogFile(?string $filename = 'laravel.log', ?string $startDate = null, ?string $endDate = null, ?string $level = null): array
    {
        $cacheEnabled = config('loglytics.cache.enabled', true);
        $cacheTtl = config('loglytics.cache.ttl', 60);

        if ($cacheEnabled) {
            $key = $this->cacheKey($filename ?? 'laravel.log', $startDate, $endDate, $level);
            return Cache::remember($key, $cacheTtl, fn() => $this->doParseLogFile($filename, $startDate, $endDate, $level));
        }

        return $this->doParseLogFile($filename, $startDate, $endDate, $level);
    }

    protected function doParseLogFile(?string $filename = 'laravel.log', ?string $startDate = null, ?string $endDate = null, ?string $level = null): array
    {
        $filePath = $this->safePath($filename ?? 'laravel.log');

        if (!File::exists($filePath)) {
            return [
                'errors' => collect(),
                'summary' => collect(),
                'total' => 0,
                'unique_exceptions' => 0,
            ];
        }

        $fileSize = filesize($filePath);
        $maxFileSize = config('loglytics.max_file_size', 20971520);

        if ($fileSize > $maxFileSize) {
            $entries = $this->extractLogEntriesSampled($filePath, $fileSize);
        } else {
            $entries = $this->extractLogEntriesStream($filePath);
        }

        if ($startDate || $endDate) {
            $entries = $this->filterByDateRange($entries, $startDate, $endDate);
        }

        if ($level) {
            $entries = $this->filterByLevel($entries, $level);
        }

        $bugStatuses = $this->getAllBugStatuses();

        $entries = $entries->map(function ($entry) use ($bugStatuses) {
            $bugStatus = $bugStatuses->get($entry['hash']);
            $entry['bug_status'] = $bugStatus ? $bugStatus->status : 'open';
            $entry['solved_by'] = $bugStatus && $bugStatus->solvedBy ? $bugStatus->solvedBy->name : null;
            $entry['solved_at'] = $bugStatus ? optional($bugStatus->solved_at)->format('Y-m-d H:i:s') : null;
            $entry['bug_notes'] = $bugStatus ? $bugStatus->notes : null;
            return $entry;
        });

        $grouped = $entries->groupBy('exception_type');

        $summary = $grouped->map(function ($items, $exceptionType) {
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
     * Stream-based log extraction — reads file line-by-line via fopen/fgets.
     * Avoids loading entire file into memory.
     */
    protected function extractLogEntriesStream(string $filePath): Collection
    {
        $entries = collect();
        $handle = fopen($filePath, 'rb');

        if (!$handle) {
            return $entries;
        }

        $currentEntry = null;
        $currentLines = [];
        $entryCount = 0;
        $maxEntries = config('loglytics.max_entries', 2000);
        $startPattern = '/^\[(\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2})\]\s+(\w+)\.(\w+):\s+(.*)$/';

        try {
            while (($line = fgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");

                if (preg_match($startPattern, $line, $match)) {
                    if ($currentEntry !== null && count($currentLines) > 0) {
                        $entry = $this->processLogEntry($currentEntry, $currentLines);
                        if ($entry !== null) {
                            $entries->push($entry);
                            $entryCount++;
                            if ($entryCount >= $maxEntries) break;
                        }
                    }

                    $currentEntry = [
                        'datetime' => $match[1],
                        'environment' => $match[2],
                        'level' => $match[3],
                        'first_message' => trim($match[4]),
                        'raw_first_line' => $line,
                    ];
                    $currentLines = [$match[4]];
                } elseif ($currentEntry !== null) {
                    if (count($currentLines) < 60) {
                        $currentLines[] = $line;
                    }
                }
            }

            if ($currentEntry !== null && $entryCount < $maxEntries && count($currentLines) > 0) {
                $entry = $this->processLogEntry($currentEntry, $currentLines);
                if ($entry !== null) {
                    $entries->push($entry);
                }
            }
        } finally {
            fclose($handle);
        }

        return $entries;
    }

    protected function filterByLevel(Collection $entries, string $level): Collection
    {
        $levels = array_map('strtoupper', explode(',', $level));
        return $entries->filter(function ($entry) use ($levels) {
            return in_array(strtoupper($entry['level']), $levels);
        })->values();
    }

    protected function filterByDateRange(Collection $entries, ?string $startDate, ?string $endDate): Collection
    {
        return $entries->filter(function ($entry) use ($startDate, $endDate) {
            $datetime = $entry['datetime_carbon'] ?? null;
            if (!$datetime) return false;
            if ($startDate && $datetime->lt(Carbon::parse($startDate)->startOfDay())) return false;
            if ($endDate && $datetime->gt(Carbon::parse($endDate)->endOfDay())) return false;
            return true;
        })->values();
    }

    protected function getAllBugStatuses(): Collection
    {
        try {
            return LogBugStatus::with('solvedBy')->get()->keyBy('log_hash');
        } catch (\Exception $e) {
            return collect();
        }
    }

    protected function extractLogEntriesSampled(string $filePath, int $fileSize): Collection
    {
        $allEntries = collect();
        $chunkSize = 5 * 1024 * 1024;
        $maxEntries = config('loglytics.max_entries', 2000);

        $positions = [
            0,
            (int)($fileSize * 0.25),
            (int)($fileSize * 0.5),
            (int)($fileSize * 0.75),
            max(0, $fileSize - $chunkSize),
        ];

        $entriesPerChunk = (int)ceil($maxEntries / count($positions));

        foreach ($positions as $position) {
            $content = $this->readChunkAtPosition($filePath, $position, $chunkSize);
            $entries = $this->extractLogEntriesFromChunk($content);
            $sampled = $entries->take($entriesPerChunk);
            $allEntries = $allEntries->merge($sampled);
            unset($content, $entries, $sampled);
            if ($allEntries->count() >= $maxEntries) break;
        }

        return $allEntries->unique('hash')->values();
    }

    protected function readChunkAtPosition(string $filePath, int $position, int $chunkSize): string
    {
        $handle = fopen($filePath, 'rb');
        if (!$handle) return '';

        fseek($handle, $position);
        $content = fread($handle, $chunkSize);
        fclose($handle);

        if ($position > 0) {
            $firstNewEntry = strpos($content, "\n[");
            if ($firstNewEntry !== false) {
                $content = substr($content, $firstNewEntry + 1);
            }
        }

        return $content;
    }

    /**
     * Parse log entries from a raw string chunk (used by sampling for large files).
     */
    protected function extractLogEntriesFromChunk(string $content): Collection
    {
        $entries = collect();
        $lines = explode("\n", $content);
        $currentEntry = null;
        $currentLines = [];
        $entryCount = 0;
        $maxEntries = config('loglytics.max_entries', 2000);
        $startPattern = '/^\[(\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2})\]\s+(\w+)\.(\w+):\s+(.*)$/';

        foreach ($lines as $line) {
            if (preg_match($startPattern, $line, $match)) {
                if ($currentEntry !== null && count($currentLines) > 0) {
                    $entry = $this->processLogEntry($currentEntry, $currentLines);
                    if ($entry !== null) {
                        $entries->push($entry);
                        $entryCount++;
                        if ($entryCount >= $maxEntries) break;
                    }
                }

                $currentEntry = [
                    'datetime' => $match[1],
                    'environment' => $match[2],
                    'level' => $match[3],
                    'first_message' => trim($match[4]),
                    'raw_first_line' => $line,
                ];
                $currentLines = [$match[4]];
            } elseif ($currentEntry !== null) {
                if (count($currentLines) < 60) {
                    $currentLines[] = $line;
                }
            }
        }

        if ($currentEntry !== null && $entryCount < $maxEntries && count($currentLines) > 0) {
            $entry = $this->processLogEntry($currentEntry, $currentLines);
            if ($entry !== null) {
                $entries->push($entry);
            }
        }

        unset($lines, $currentLines, $currentEntry);
        return $entries;
    }

    public function getErrorsByType(string $filename, string $exceptionType, int $limit = 100, ?string $startDate = null, ?string $endDate = null): Collection
    {
        $parsed = $this->parseLogFile($filename, $startDate, $endDate);
        $normalizedSearch = $this->normalizeBackslashes($exceptionType);

        $result = $parsed['errors']->get($exceptionType, null);
        if ($result === null) {
            $result = $parsed['errors']->get($normalizedSearch, null);
        }

        if ($result === null) {
            foreach ($parsed['errors'] as $key => $items) {
                if ($this->normalizeBackslashes($key) === $normalizedSearch) {
                    $result = $items;
                    break;
                }
            }
        }

        $collection = $result ?? collect();
        return $collection->sortByDesc('datetime')->take($limit)->values();
    }

    public function getLogDetail(string $filename, string $hash): ?array
    {
        $parsed = $this->parseLogFile($filename);
        foreach ($parsed['errors'] as $entries) {
            $found = $entries->firstWhere('hash', $hash);
            if ($found) return $found;
        }
        return null;
    }

    protected function processLogEntry(array $currentEntry, array $currentLines): ?array
    {
        $messageBlock = implode("\n", $currentLines);
        $parsed = $this->parseExceptionMessage($messageBlock);

        $message = $parsed['message'] ?: $currentEntry['first_message'];
        $exceptionType = $parsed['exception_type'];

        if ($exceptionType === 'Unknown' && !empty($currentEntry['first_message'])) {
            if (!empty($parsed['exception_class'])) {
                $exceptionType = $parsed['exception_class'];
            } elseif (preg_match('/^(SQLSTATE\[.+?\])/', $currentEntry['first_message'])) {
                $exceptionType = 'Illuminate\Database\QueryException';
            } elseif (stripos($currentEntry['first_message'], 'Connection refused') !== false) {
                $exceptionType = 'Illuminate\Database\QueryException';
            }
        }

        $userId = $parsed['user_id'];
        $userName = null;
        if ($userId) {
            $userName = $this->resolveUserName($userId);
        }

        return [
            'datetime' => $currentEntry['datetime'],
            'datetime_carbon' => Carbon::parse($currentEntry['datetime']),
            'environment' => $currentEntry['environment'],
            'level' => $currentEntry['level'],
            'message' => $message,
            'exception_type' => $exceptionType,
            'exception_code' => $parsed['exception_code'],
            'error_code' => $parsed['error_code'],
            'user_id' => $userId,
            'user_name' => $userName,
            'file' => $parsed['file'],
            'line' => $parsed['line'],
            'stacktrace' => $parsed['stacktrace'],
            'context_url' => $parsed['context_url'],
            'context_method' => $parsed['context_method'],
            'raw' => $currentEntry['raw_first_line'] . "\n" . $messageBlock,
            'hash' => hash('sha256', $currentEntry['datetime'] . $exceptionType . $message),
        ];
    }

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

        if (preg_match('/^(.+?)(?:\s*\{"(?:exception|error_code)"|$)/s', $messageBlock, $msgMatch)) {
            $result['message'] = trim($msgMatch[1]);
        }

        if (preg_match('/\{"(?:error_code|exception)":.+\}/s', $messageBlock, $jsonMatch)) {
            $jsonData = @json_decode($jsonMatch[0], true);
            if (is_array($jsonData)) {
                if (!empty($jsonData['error_code'])) {
                    $result['error_code'] = $jsonData['error_code'];
                }
                if (isset($jsonData['user_id']) && $jsonData['user_id'] !== null) {
                    $result['user_id'] = (int)$jsonData['user_id'];
                }
                if (!empty($jsonData['exception_class'])) {
                    $result['exception_class'] = $this->normalizeBackslashes($jsonData['exception_class']);
                }
                if (!empty($jsonData['url'])) {
                    $result['context_url'] = $jsonData['url'];
                }
                if (!empty($jsonData['method'])) {
                    $result['context_method'] = $jsonData['method'];
                }
                if ($result['file'] === null && !empty($jsonData['file'])) {
                    $result['file'] = $this->normalizeBackslashes($jsonData['file']);
                }
                if ($result['line'] === null && !empty($jsonData['line'])) {
                    $result['line'] = (int)$jsonData['line'];
                }
            }
        }

        if (empty($result['error_code'])) {
            if (preg_match('/\[(ERR-\d{6}-[A-Z0-9]{6})\]/', $messageBlock, $errCodeMatch)) {
                $result['error_code'] = $errCodeMatch[1];
            }
        }

        $exceptionPattern = '/\[object\]\s*\(([A-Za-z0-9_\\\\]+)\s*\(code:\s*(\d+)\)/';
        if (preg_match($exceptionPattern, $messageBlock, $exMatch)) {
            $exceptionType = $this->normalizeBackslashes(trim($exMatch[1]));
            $result['exception_type'] = $exceptionType;
            $result['exception_code'] = $exMatch[2];
        }

        if (empty($result['file'])) {
            $filePattern = '/at\s+([A-Za-z0-9_:\\\\\/\-\.]+):(\d+)\)/';
            if (preg_match($filePattern, $messageBlock, $fileMatch)) {
                $result['file'] = $this->normalizeBackslashes($fileMatch[1]);
                $result['line'] = (int)$fileMatch[2];
            }
        }

        $stacktracePattern = '/#(\d+)\s+([^\n]+)/';
        if (preg_match_all($stacktracePattern, $messageBlock, $stackMatches, PREG_SET_ORDER)) {
            $maxStackFrames = min(count($stackMatches), 20);
            for ($i = 0; $i < $maxStackFrames; $i++) {
                $result['stacktrace'][] = [
                    'index' => (int)$stackMatches[$i][1],
                    'trace' => trim($stackMatches[$i][2]),
                ];
            }
        }

        return $result;
    }

    protected function normalizeBackslashes(string $string): string
    {
        while (strpos($string, '\\\\') !== false) {
            $string = str_replace('\\\\', '\\', $string);
        }
        return $string;
    }

    protected function calculateTrend(Collection $items): string
    {
        $now = Carbon::now();
        $recentCount = $items->filter(function ($item) use ($now) {
            $datetime = $item['datetime_carbon'] ?? null;
            return $datetime && $datetime->greaterThan($now->copy()->subDays(1));
        })->count();

        $totalCount = $items->count();
        if ($totalCount <= 1) return 'stable';

        $ratio = $recentCount / $totalCount;
        if ($ratio > 0.5) return 'increasing';
        elseif ($ratio > 0.2) return 'stable';
        else return 'decreasing';
    }

    protected function getSeverity(int $count): string
    {
        if ($count >= 50) return 'critical';
        elseif ($count >= 20) return 'high';
        elseif ($count >= 5) return 'medium';
        else return 'low';
    }

    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        return round($bytes, 2) . ' ' . $units[$index];
    }

    public function deleteLogFile(string $filename): bool
    {
        $filePath = $this->safePath($filename);
        $allowed = config('loglytics.allowed_extensions', ['log']);
        if (File::exists($filePath) && in_array(pathinfo($filePath, PATHINFO_EXTENSION), $allowed)) {
            $this->clearCache();
            return File::delete($filePath);
        }
        return false;
    }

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
        if (File::exists($filePath) && in_array(pathinfo($filePath, PATHINFO_EXTENSION), $allowed)) {
            return $filePath;
        }
        return null;
    }

    public function getStatistics(?string $filename = 'laravel.log', ?string $startDate = null, ?string $endDate = null, ?string $level = null): array
    {
        $parsed = $this->parseLogFile($filename, $startDate, $endDate, $level);
        $errors = $parsed['errors']->flatten(1);
        $now = Carbon::now();

        $solvedCount = $errors->where('bug_status', 'solved')->count();
        $openCount = $errors->where('bug_status', 'open')->count();

        $eventsByDate = $errors->groupBy(function ($item) {
            $dt = $item['datetime_carbon'] ?? null;
            return $dt ? $dt->format('Y-m-d') : 'unknown';
        });

        $trendLabels = $eventsByDate->keys()->sort()->values();
        $levels = ['ERROR', 'WARNING', 'INFO', 'DEBUG'];
        $trendDatasets = [];
        foreach ($levels as $lvl) {
            $trendDatasets[$lvl] = $trendLabels->map(function ($date) use ($eventsByDate, $lvl) {
                return $eventsByDate->get($date, collect())->where('level', $lvl)->count();
            })->values();
        }

        $totalDays = $trendLabels->count();
        $daysWithErrors = $eventsByDate->filter(function ($items) {
            return $items->count() > 0;
        })->count();
        $crashFreeRate = $totalDays > 0 ? round((($totalDays - $daysWithErrors) / $totalDays) * 100, 1) : 100;

        $crashFreeLabels = $trendLabels;
        $crashFreeData = $trendLabels->map(function ($date) use ($eventsByDate) {
            $count = $eventsByDate->get($date, collect())->count();
            return $count === 0 ? 100 : max(0, 100 - min(100, $count * 2));
        })->values();

        return [
            'total_errors' => $parsed['total'],
            'unique_exceptions' => $parsed['unique_exceptions'],
            'errors_today' => $errors->filter(function ($item) {
                $datetime = $item['datetime_carbon'] ?? null;
                return $datetime && $datetime->isToday();
            })->count(),
            'errors_this_week' => $errors->filter(function ($item) use ($now) {
                $datetime = $item['datetime_carbon'] ?? null;
                return $datetime && $datetime->greaterThan($now->copy()->subWeek());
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

    public function toggleBugStatus(string $logHash, string $status, ?int $userId = null, ?string $notes = null, ?string $exceptionType = null): LogBugStatus
    {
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

    protected function clearCache(): void
    {
        if (!config('loglytics.cache.enabled', true)) {
            return;
        }

        $prefix = config('loglytics.cache.prefix', 'loglytics');

        // Strategy 1: Use tags (Redis, Memcached, DynamoDB)
        try {
            $store = Cache::getStore();
            if (method_exists($store, 'supportsTags') && $store->supportsTags()) {
                Cache::tags([$prefix])->flush();
                return;
            }
        } catch (\Throwable $e) {
            // fall through
        }

        // Strategy 2: Use a dedicated cache store if configured
        $dedicatedStore = config('loglytics.cache.store');
        if ($dedicatedStore && Cache::store($dedicatedStore) !== Cache::store()) {
            Cache::store($dedicatedStore)->getStore()->flush();
            return;
        }

        // Strategy 3: Do NOT flush entire app cache — let entries expire via TTL.
        // Cache will naturally clear within config('loglytics.cache.ttl') seconds.
    }

    protected function resolveUserName(int $userId): ?string
    {
        static $userCache = [];
        if (!isset($userCache[$userId])) {
            try {
                $userModel = config('loglytics.database.user_model', \App\Models\User::class);
                if (class_exists($userModel)) {
                    $user = $userModel::find($userId);
                    $userCache[$userId] = $user ? $user->name : null;
                } else {
                    $userCache[$userId] = null;
                }
            } catch (\Exception $e) {
                $userCache[$userId] = null;
            }
        }
        return $userCache[$userId];
    }
}
