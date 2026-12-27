<?php

namespace Fqathf\Loglytics\Http\Controllers;

use Carbon\Carbon;
use Fqathf\Loglytics\Services\LogViewerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LogViewerController extends Controller
{
    protected LogViewerService $logViewerService;

    public function __construct(LogViewerService $logViewerService)
    {
        $this->logViewerService = $logViewerService;
    }

    /**
     * Sanitize filename to prevent path traversal and enforce allowed extensions.
     */
    protected function sanitizeFilename(?string $filename): string
    {
        $filename = basename((string) ($filename ?? 'laravel.log'));
        $allowed = config('loglytics.allowed_extensions', ['log']);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);

        if ($filename === '' || $filename === '.' || $filename === '..' || !in_array($ext, $allowed, true)) {
            return 'laravel.log';
        }

        return $filename;
    }

    /**
     * Decode a base64-encoded exception type parameter safely.
     */
    protected function decodeExceptionParam(?string $encoded): string
    {
        if ($encoded === null || $encoded === '') {
            return '';
        }

        $decoded = base64_decode($encoded, true);

        return $decoded !== false ? trim($decoded) : '';
    }

    /**
     * Normalize level query parameter against known PSR-3 levels.
     */
    protected function sanitizeLevel(?string $level): ?string
    {
        if ($level === null || trim($level) === '') {
            return null;
        }

        $parts = array_values(array_filter(array_map(
            fn (string $lvl) => strtoupper(trim($lvl)),
            explode(',', $level)
        )));

        $valid = array_values(array_intersect($parts, LogViewerService::LOG_LEVELS));

        return empty($valid) ? null : implode(',', $valid);
    }

    public function index(Request $request): View
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        [$startDate, $endDate, $rangePreset] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));

        $logFiles = $this->logViewerService->getLogFiles();
        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);
        $statistics = $this->logViewerService->getStatisticsFromParsed($parsed, $startDate, $endDate);

        /** @var view-string $view */
        $view = 'loglytics::index';

        return view($view, [
            'logFiles' => $logFiles,
            'currentFile' => $filename,
            'statistics' => $statistics,
            'errorSummary' => $parsed['summary'],
            'totalErrors' => $parsed['total'],
            'uniqueExceptions' => $parsed['unique_exceptions'],
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rangePreset' => $rangePreset,
            'currentLevel' => $level,
        ]);
    }

    public function getErrorSummary(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        [$startDate, $endDate, $rangePreset] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));

        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);

        $filterParams = array_filter([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'range_preset' => $rangePreset,
            'level' => $level,
        ], fn ($v) => $v !== null && $v !== '');

        $data = $parsed['summary']->map(function (array $item, int $index) use ($filename, $filterParams) {
            return [
                'no' => $index + 1,
                'exception_type' => $item['exception_type'],
                'exception_short' => $item['exception_short'],
                'count' => $item['count'],
                'latest_occurrence' => $item['latest_occurrence'],
                'latest_message' => Str::limit((string) ($item['latest_message'] ?? ''), 100),
                'severity' => $item['severity'],
                'trend' => $item['trend'],
                'solved_count' => $item['solved_count'],
                'open_count' => $item['open_count'],
                'action' => route('loglytics.detail', array_merge([
                    'file' => $filename,
                    'exception' => base64_encode((string) $item['exception_type']),
                ], $filterParams)),
            ];
        });

        return response()->json(['data' => $data->values()]);
    }

    public function detail(Request $request): View|RedirectResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        $exceptionType = $this->decodeExceptionParam($request->query('exception'));
        [$startDate, $endDate, $rangePreset] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));

        if ($exceptionType === '') {
            return redirect()->route('loglytics.index', ['file' => $filename]);
        }

        $logErrors = $this->logViewerService->getErrorsByType(
            $filename,
            $exceptionType,
            null,
            $startDate,
            $endDate,
            $level
        );
        $logFiles = $this->logViewerService->getLogFiles();

        $exceptionShort = class_basename($exceptionType);
        if ($exceptionShort === '') {
            $exceptionShort = $exceptionType;
        }

        $solvedCount = $logErrors->where('bug_status', 'solved')->count();
        $openCount = $logErrors->where('bug_status', 'open')->count();
        $availableLevels = $logErrors->pluck('level')->unique()->values()->all();

        /** @var view-string $view */
        $view = 'loglytics::detail';

        return view($view, [
            'logFiles' => $logFiles,
            'currentFile' => $filename,
            'exceptionType' => $exceptionType,
            'exceptionShort' => $exceptionShort,
            'logErrors' => $logErrors,
            'totalOccurrences' => $logErrors->count(),
            'solvedCount' => $solvedCount,
            'openCount' => $openCount,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rangePreset' => $rangePreset,
            'currentLevel' => $level,
            'availableLevels' => $availableLevels,
        ]);
    }

    public function getErrorDetail(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        $exceptionType = $this->decodeExceptionParam($request->query('exception'));
        [$startDate, $endDate] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));

        if ($exceptionType === '') {
            return response()->json(['data' => []]);
        }

        $logErrors = $this->logViewerService->getErrorsByType(
            $filename,
            $exceptionType,
            null,
            $startDate,
            $endDate,
            $level
        );

        // Group by level + message + file + line (same error at different times = 1 group)
        $grouped = $logErrors->groupBy(function (array $item) {
            return $item['level'] . '|' . $item['message'] . '|' . ($item['file'] ?? '') . '|' . ($item['line'] ?? '');
        });

        $data = $grouped->values()->map(function (Collection $items, int $index) use ($filename) {
            $items = $items->sortByDesc('datetime')->values();
            $first = $items->first();
            $occurrenceCount = $items->count();

            $latestDatetime = $items->first()['datetime'] ?? '';
            $earliestDatetime = $items->last()['datetime'] ?? '';
            $datetimeDisplay = $occurrenceCount > 1
                ? $latestDatetime . ' → ' . $earliestDatetime
                : $latestDatetime;

            $userNames = $items->pluck('user_name')->filter()->unique()->values();
            $userCount = $userNames->count();

            $allSolved = $items->every('bug_status', 'solved');
            $anySolved = $items->contains('bug_status', 'solved');
            $bugStatus = $allSolved ? 'solved' : ($anySolved ? 'partial' : 'open');

            $hashes = $items->pluck('hash')->unique()->values();
            $solvedEntry = $items->firstWhere('bug_status', 'solved');

            return [
                'no' => $index + 1,
                'datetime' => $datetimeDisplay,
                'level' => $first['level'],
                'message' => Str::limit((string) ($first['message'] ?? ''), 150),
                'file' => !empty($first['file']) ? basename((string) $first['file']) . ':' . ($first['line'] ?? '') : 'N/A',
                'error_code' => $first['error_code'] ?? null,
                'occurrence_count' => $occurrenceCount,
                'user_count' => $userCount,
                'user_names' => $userNames->implode(', '),
                'bug_status' => $bugStatus,
                'solved_by' => $solvedEntry ? ($solvedEntry['solved_by'] ?? null) : null,
                'solved_at' => $solvedEntry ? ($solvedEntry['solved_at'] ?? null) : null,
                'bug_notes' => $solvedEntry ? ($solvedEntry['bug_notes'] ?? null) : null,
                'hashes' => $hashes,
                'hash' => $first['hash'],
                'action' => route('loglytics.show', [
                    'file' => $filename,
                    'hash' => $first['hash'],
                ]),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function show(Request $request): View|JsonResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        $hash = (string) $request->query('hash', '');

        $logDetail = $hash !== ''
            ? $this->logViewerService->getLogDetail($filename, $hash)
            : null;

        if (!$logDetail) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['error' => 'Log entry not found'], 404);
            }
            abort(404, 'Log entry not found');
        }

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json($logDetail);
        }

        /** @var view-string $view */
        $view = 'loglytics::show';

        return view($view, [
            'currentFile' => $filename,
            'logDetail' => $logDetail,
        ]);
    }

    public function archive(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->input('file', 'laravel.log'));

        if ($filename !== 'laravel.log') {
            return response()->json([
                'success' => false,
                'message' => 'Only laravel.log can be archived.',
            ], 400);
        }

        $result = $this->logViewerService->archiveLogFile();

        if ($result['success']) {
            return response()->json($result);
        }

        return response()->json($result, 500);
    }

    public function download(Request $request): BinaryFileResponse|JsonResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        $filePath = $this->logViewerService->getLogFilePath($filename);

        if (!$filePath) {
            return response()->json([
                'success' => false,
                'message' => 'Log file not found.',
            ], 404);
        }

        return response()->download($filePath, $filename);
    }

    public function statistics(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        [$startDate, $endDate] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));

        $statistics = $this->logViewerService->getStatistics($filename, $startDate, $endDate, $level);

        return response()->json($statistics);
    }

    public function export(Request $request): StreamedResponse
    {
        $filename = $this->sanitizeFilename($request->query('file', 'laravel.log'));
        [$startDate, $endDate] = $this->resolveDatesFromPreset($request);
        $level = $this->sanitizeLevel($request->query('level'));
        $maxRows = max(1, (int) config('loglytics.export.max_rows', 5000));
        $delimiter = (string) config('loglytics.export.delimiter', ',');

        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);
        $entries = $parsed['errors']->flatten(1)->take($maxRows);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="loglytics-export-' . date('Ymd-His') . '.csv"',
        ];

        $callback = function () use ($entries, $delimiter): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv(
                $handle,
                ['Datetime', 'Level', 'Exception Type', 'Message', 'File', 'Line', 'Error Code', 'User ID', 'Status'],
                $delimiter
            );

            foreach ($entries as $entry) {
                fputcsv($handle, [
                    $this->sanitizeCsvCell($entry['datetime'] ?? ''),
                    $this->sanitizeCsvCell($entry['level'] ?? ''),
                    $this->sanitizeCsvCell($entry['exception_type'] ?? ''),
                    $this->sanitizeCsvCell($entry['message'] ?? ''),
                    $this->sanitizeCsvCell($entry['file'] ?? ''),
                    $this->sanitizeCsvCell($entry['line'] ?? ''),
                    $this->sanitizeCsvCell($entry['error_code'] ?? ''),
                    $this->sanitizeCsvCell($entry['user_id'] ?? ''),
                    $this->sanitizeCsvCell($entry['bug_status'] ?? 'open'),
                ], $delimiter);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Neutralize spreadsheet formula injection (CWE-1236) in exported CSV cells.
     */
    protected function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');

        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    public function toggleBugStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'log_hash' => 'required|string|size:64',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string|max:500',
        ]);

        /** @var int|string|null $userId */
        $userId = Auth::id();

        $bugStatus = $this->logViewerService->toggleBugStatus(
            $validated['log_hash'],
            $validated['status'],
            $userId,
            $validated['notes'] ?? null,
            $validated['exception_type'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'solved'
                ? 'Occurrence marked as Solved.'
                : 'Occurrence reverted to Open.',
            'data' => [
                'status' => $bugStatus->status,
                'solved_by' => $bugStatus->solvedBy?->getAttribute('name'),
                'solved_at' => $bugStatus->solved_at?->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    public function bulkToggleBugStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'log_hashes' => 'required|array|min:1|max:500',
            'log_hashes.*' => 'required|string|size:64',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string|max:500',
        ]);

        /** @var int|string|null $userId */
        $userId = Auth::id();

        $count = $this->logViewerService->bulkToggleBugStatus(
            $validated['log_hashes'],
            $validated['status'],
            $userId,
            $validated['notes'] ?? null,
            $validated['exception_type'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => $count . ' log(s) ' . ($validated['status'] === 'solved' ? 'set Solved' : 'set Open') . '.',
            'count' => $count,
        ]);
    }

    /**
     * Resolve and safely validate start date, end date, and preset name from request.
     *
     * @return array{0: string|null, 1: string|null, 2: string}
     */
    protected function resolveDatesFromPreset(Request $request): array
    {
        $rawPreset = $request->query('range_preset', '');
        $rangePreset = is_string($rawPreset) ? $rawPreset : '';
        $startDate = $this->sanitizeDateString($request->query('start_date'));
        $endDate = $this->sanitizeDateString($request->query('end_date'));

        if ($rangePreset !== '' && $rangePreset !== 'custom') {
            if ($rangePreset === 'all') {
                $startDate = null;
                $endDate = null;
            } else {
                $now = Carbon::now();

                switch ($rangePreset) {
                    case '1d':
                        $startDate = $now->copy()->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    case '3d':
                        $startDate = $now->copy()->subDays(2)->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    case '1w':
                        $startDate = $now->copy()->subDays(6)->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    case '1m':
                        $startDate = $now->copy()->subMonth()->addDay()->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    case '3m':
                        $startDate = $now->copy()->subMonths(3)->addDay()->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    case '6m':
                        $startDate = $now->copy()->subMonths(6)->addDay()->format('Y-m-d');
                        $endDate = $now->format('Y-m-d');
                        break;
                    default:
                        $rangePreset = ($startDate !== null || $endDate !== null) ? 'custom' : '';
                        break;
                }
            }
        } elseif ($rangePreset === '' && $startDate === null && $endDate === null) {
            $rangePreset = '';
        } else {
            $rangePreset = ($startDate !== null || $endDate !== null) ? 'custom' : '';
        }

        // Swap if startDate is accidentally after endDate
        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        return [$startDate, $endDate, $rangePreset];
    }

    /**
     * Validate a date string and return normalized YYYY-MM-DD or null when invalid.
     */
    protected function sanitizeDateString(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (Throwable $e) {
            return null;
        }
    }
}
