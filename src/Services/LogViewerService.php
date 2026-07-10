<?php

namespace Fqathf\Loglytics\Services;

use Fqathf\Loglytics\Models\LogBugStatus;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class LogViewerService
{
    /**
     * Path ke direktori log.
     * @var string
     */
    protected string $logPath;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->logPath = storage_path('logs');
    }

    /**
     * Mendapatkan daftar file log yang tersedia.
     * @return Collection
     */
    public function getLogFiles(): Collection
    {
        if (!File::isDirectory($this->logPath)) {
            return collect();
        }

        $files = File::files($this->logPath);
        
        return collect($files)
            ->filter(fn($file) => pathinfo($file, PATHINFO_EXTENSION) === 'log')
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

    /**
     * Parse log file dan kelompokkan berdasarkan exception type.
     * Menggunakan streaming untuk file besar.
     * @param string|null $filename
     * @param string|null $startDate Filter tanggal mulai (format: Y-m-d)
     * @param string|null $endDate Filter tanggal akhir (format: Y-m-d)
     * @return array
     */
    public function parseLogFile(?string $filename = 'laravel.log', ?string $startDate = null, ?string $endDate = null): array
    {
        $filePath = $this->logPath . DIRECTORY_SEPARATOR . $filename;
        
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
        
        // Untuk file besar, sampling dari beberapa bagian file
        if ($fileSize > $maxFileSize) {
            $entries = $this->extractLogEntriesSampled($filePath, $fileSize);
        } else {
            $content = File::get($filePath);
            $entries = $this->extractLogEntries($content);
            unset($content);
        }

        // Filter berdasarkan date range jika diberikan
        if ($startDate || $endDate) {
            $entries = $this->filterByDateRange($entries, $startDate, $endDate);
        }

        // Ambil semua bug statuses dari database sekaligus (indexed by log_hash)
        $bugStatuses = $this->getAllBugStatuses();

        // Petakan status bug ke masing-masing occurrence/entry
        $entries = $entries->map(function ($entry) use ($bugStatuses) {
            $bugStatus = $bugStatuses->get($entry['hash']);
            $entry['bug_status'] = $bugStatus ? $bugStatus->status : 'open';
            $entry['solved_by'] = $bugStatus && $bugStatus->solvedBy ? $bugStatus->solvedBy->name : null;
            $entry['solved_at'] = $bugStatus ? optional($bugStatus->solved_at)->format('Y-m-d H:i:s') : null;
            $entry['bug_notes'] = $bugStatus ? $bugStatus->notes : null;
            return $entry;
        });
        
        // Kelompokkan berdasarkan exception type
        $grouped = $entries->groupBy('exception_type');
        
        // Buat summary untuk setiap exception type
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
     * Filter entries berdasarkan date range.
     * @param Collection $entries
     * @param string|null $startDate
     * @param string|null $endDate
     * @return Collection
     */
    protected function filterByDateRange(Collection $entries, ?string $startDate, ?string $endDate): Collection
    {
        return $entries->filter(function ($entry) use ($startDate, $endDate) {
            $datetime = $entry['datetime_carbon'] ?? null;
            if (!$datetime) return false;

            if ($startDate && $datetime->lt(Carbon::parse($startDate)->startOfDay())) {
                return false;
            }
            if ($endDate && $datetime->gt(Carbon::parse($endDate)->endOfDay())) {
                return false;
            }
            return true;
        })->values();
    }

    /**
     * Ambil semua bug statuses dari database, indexed by log_hash.
     * @return Collection
     */
    protected function getAllBugStatuses(): Collection
    {
        try {
            return LogBugStatus::with('solvedBy')->get()->keyBy('log_hash');
        } catch (\Exception $e) {
            return collect();
        }
    }

    /**
     * Extract log entries dengan sampling dari beberapa bagian file.
     * @param string $filePath
     * @param int $fileSize
     * @return Collection
     */
    protected function extractLogEntriesSampled(string $filePath, int $fileSize): Collection
    {
        $allEntries = collect();
        $chunkSize = 5 * 1024 * 1024; // 5MB per chunk
        $maxEntries = config('loglytics.max_entries', 2000);
        
        // Sampling positions: awal, beberapa titik tengah, dan akhir
        $positions = [
            0, // Awal
            (int)($fileSize * 0.25), // 25%
            (int)($fileSize * 0.5),  // 50%
            (int)($fileSize * 0.75), // 75%
            max(0, $fileSize - $chunkSize), // Akhir
        ];
        
        $entriesPerChunk = (int)ceil($maxEntries / count($positions));
        
        foreach ($positions as $position) {
            $content = $this->readChunkAtPosition($filePath, $position, $chunkSize);
            $entries = $this->extractLogEntries($content);
            
            // Ambil sebagian entries dari setiap chunk
            $sampled = $entries->take($entriesPerChunk);
            $allEntries = $allEntries->merge($sampled);
            
            unset($content, $entries, $sampled);
            
            if ($allEntries->count() >= $maxEntries) {
                break;
            }
        }
        
        return $allEntries->unique('hash')->values();
    }

    /**
     * Baca chunk dari posisi tertentu dalam file.
     * @param string $filePath
     * @param int $position
     * @param int $chunkSize
     * @return string
     */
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
     * Mendapatkan detail error berdasarkan exception type.
     * @param string $filename
     * @param string $exceptionType
     * @param int $limit Maximum entries to return
     * @param string|null $startDate
     * @param string|null $endDate
     * @return Collection
     */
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

    /**
     * Mendapatkan detail satu log entry.
     * @param string $filename
     * @param string $hash
     * @return array|null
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
     * Extract log entries dari konten file.
     * @param string $content
     * @return Collection
     */
    protected function extractLogEntries(string $content): Collection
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
                        if ($entryCount >= $maxEntries) {
                            break;
                        }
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
            } else if ($currentEntry !== null) {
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

    /**
     * Process a single log entry.
     * @param array $currentEntry
     * @param array $currentLines
     * @return array|null
     */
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
            'hash' => md5($currentEntry['datetime'] . $exceptionType . $message),
        ];
    }

    /**
     * Parse detail exception dari message block.
     * @param string $messageBlock
     * @return array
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

                if (empty($result['file']) && !empty($jsonData['file'])) {
                    $result['file'] = $this->normalizeBackslashes($jsonData['file']);
                }
                if (empty($result['line']) && !empty($jsonData['line'])) {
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

    /**
     * Normalize backslashes dalam string.
     * @param string $string
     * @return string
     */
    protected function normalizeBackslashes(string $string): string
    {
        while (strpos($string, '\\\\') !== false) {
            $string = str_replace('\\\\', '\\', $string);
        }
        return $string;
    }

    /**
     * Hitung trend berdasarkan waktu kejadian.
     * @param Collection $items
     * @return string
     */
    protected function calculateTrend(Collection $items): string
    {
        $now = Carbon::now();
        $recentCount = $items->filter(function ($item) use ($now) {
            $datetime = $item['datetime_carbon'] ?? null;
            return $datetime && $datetime->greaterThan($now->subDays(1));
        })->count();
        
        $totalCount = $items->count();
        if ($totalCount <= 1) return 'stable';
        
        $ratio = $recentCount / $totalCount;
        if ($ratio > 0.5) {
            return 'increasing';
        } elseif ($ratio > 0.2) {
            return 'stable';
        } else {
            return 'decreasing';
        }
    }

    /**
     * Tentukan severity berdasarkan jumlah occurrence.
     * @param int $count
     * @return string
     */
    protected function getSeverity(int $count): string
    {
        if ($count >= 50) {
            return 'critical';
        } elseif ($count >= 20) {
            return 'high';
        } elseif ($count >= 5) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Format bytes ke readable format.
     * @param int $bytes
     * @return string
     */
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

    /**
     * Hapus log file.
     * @param string $filename
     * @return bool
     */
    public function deleteLogFile(string $filename): bool
    {
        $filePath = $this->logPath . DIRECTORY_SEPARATOR . $filename;
        if (File::exists($filePath) && pathinfo($filePath, PATHINFO_EXTENSION) === 'log') {
            return File::delete($filePath);
        }
        return false;
    }

    /**
     * Arsipkan log file default (laravel.log).
     * @return array
     */
    public function archiveLogFile(): array
    {
        $filename = 'laravel.log';
        $filePath = $this->logPath . DIRECTORY_SEPARATOR . $filename;
        
        if (File::exists($filePath)) {
            $newFilename = 'loglytics-' . date('dmY') . '.log';
            $newFilePath = $this->logPath . DIRECTORY_SEPARATOR . $newFilename;
            
            if (File::exists($newFilePath)) {
                $newFilename = 'loglytics-' . date('dmY-His') . '.log';
                $newFilePath = $this->logPath . DIRECTORY_SEPARATOR . $newFilename;
            }
            
            if (File::move($filePath, $newFilePath)) {
                File::put($filePath, ''); // Buat kembali laravel.log yang kosong
                return [
                    'success' => true,
                    'message' => 'Log file berhasil diarsipkan menjadi ' . $newFilename,
                ];
            }
        }
        
        return [
            'success' => false,
            'message' => 'Gagal mengarsipkan log file.',
        ];
    }

    /**
     * Download log file.
     * @param string $filename
     * @return string|null
     */
    public function getLogFilePath(string $filename): ?string
    {
        $filePath = $this->logPath . DIRECTORY_SEPARATOR . $filename;
        if (File::exists($filePath) && pathinfo($filePath, PATHINFO_EXTENSION) === 'log') {
            return $filePath;
        }
        return null;
    }

    /**
     * Mendapatkan statistik overview.
     * @param string|null $filename
     * @param string|null $startDate
     * @param string|null $endDate
     * @return array
     */
    public function getStatistics(?string $filename = 'laravel.log', ?string $startDate = null, ?string $endDate = null): array
    {
        $parsed = $this->parseLogFile($filename, $startDate, $endDate);
        $errors = $parsed['errors']->flatten(1);
        $now = Carbon::now();

        $solvedCount = $errors->where('bug_status', 'solved')->count();
        $openCount = $errors->where('bug_status', 'open')->count();
        
        return [
            'total_errors' => $parsed['total'],
            'unique_exceptions' => $parsed['unique_exceptions'],
            'errors_today' => $errors->filter(function ($item) use ($now) {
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
        ];
    }

    /**
     * Toggle status bug untuk log occurrence tertentu.
     * @param string $logHash
     * @param string $status 'open' atau 'solved'
     * @param int|null $userId User yang menandai
     * @param string|null $notes Catatan opsional
     * @param string|null $exceptionType Tipe exception opsional untuk pencatatan
     * @return LogBugStatus
     */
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
        
        return $bugStatus;
    }

    /**
     * Resolve user name dari user_id dengan caching.
     * @param int $userId
     * @return string|null
     */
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
