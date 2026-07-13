<?php

namespace Fqathf\Loglytics\Http\Controllers;

use Fqathf\Loglytics\Services\LogViewerService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LogViewerController extends Controller
{
    protected LogViewerService $logViewerService;

    public function __construct(LogViewerService $logViewerService)
    {
        $this->logViewerService = $logViewerService;
        $this->authorizeAccess();
    }

    /**
     * Check authorization before accessing log viewer.
     */
    protected function authorizeAccess(): void
    {
        $config = config('loglytics.authorization', []);
        if (empty($config['enabled'])) return;

        // Gate-based authorization
        if (!empty($config['gate'])) {
            $gateName = $config['gate'];
            if (!Gate::forUser(Auth::user())->check($gateName)) {
                abort(403, 'Unauthorized access to Log Viewer.');
            }
            return;
        }

        // Allow-list based authorization
        if (!empty($config['allow_only'])) {
            $userId = Auth::id();
            if (!in_array($userId, $config['allow_only'])) {
                abort(403, 'Unauthorized access to Log Viewer.');
            }
            return;
        }
    }

    /**
     * Sanitize filename — prevent path traversal.
     * Only allow basename with whitelisted extensions.
     */
    protected function sanitizeFilename(string $filename): string
    {
        $filename = basename($filename);
        $allowed = config('loglytics.allowed_extensions', ['log']);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        if (!in_array($ext, $allowed)) {
            $filename = 'laravel.log';
        }
        return $filename;
    }

    public function index(Request $request): View
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $level = $request->get('level');
        
        $logFiles = $this->logViewerService->getLogFiles();
        $statistics = $this->logViewerService->getStatistics($filename, $startDate, $endDate, $level);
        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);
        
        return view('loglytics::index', [
            'logFiles' => $logFiles,
            'currentFile' => $filename,
            'statistics' => $statistics,
            'errorSummary' => $parsed['summary'],
            'totalErrors' => $parsed['total'],
            'uniqueExceptions' => $parsed['unique_exceptions'] ?? 0,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rangePreset' => $rangePreset,
            'currentLevel' => $level,
        ]);
    }

    public function getErrorSummary(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $level = $request->get('level');
        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);
        
        $data = $parsed['summary']->map(function ($item, $index) use ($filename) {
            return [
                'no' => $index + 1,
                'exception_type' => $item['exception_type'],
                'exception_short' => $item['exception_short'],
                'count' => $item['count'],
                'latest_occurrence' => $item['latest_occurrence'],
                'latest_message' => \Illuminate\Support\Str::limit($item['latest_message'], 100),
                'severity' => $item['severity'],
                'trend' => $item['trend'],
                'solved_count' => $item['solved_count'],
                'open_count' => $item['open_count'],
                'action' => route('loglytics.detail', [
                    'file' => $filename,
                    'exception' => base64_encode($item['exception_type'])
                ]),
            ];
        });
        
        return response()->json(['data' => $data->values()]);
    }

    public function detail(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        $exceptionType = base64_decode($request->get('exception', ''));
        
        if (empty($exceptionType)) {
            return redirect()->route('loglytics.index', ['file' => $filename]);
        }
        
        $logErrors = $this->logViewerService->getErrorsByType($filename, $exceptionType);
        $logFiles = $this->logViewerService->getLogFiles();
        
        $exceptionShort = class_basename($exceptionType);
        if (empty($exceptionShort)) {
            $exceptionShort = $exceptionType;
        }

        $solvedCount = $logErrors->where('bug_status', 'solved')->count();
        $openCount = $logErrors->where('bug_status', 'open')->count();
        
        return view('loglytics::detail', [
            'logFiles' => $logFiles,
            'currentFile' => $filename,
            'exceptionType' => $exceptionType,
            'exceptionShort' => $exceptionShort,
            'logErrors' => $logErrors,
            'totalOccurrences' => $logErrors->count(),
            'solvedCount' => $solvedCount,
            'openCount' => $openCount,
        ]);
    }

    public function getErrorDetail(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        $exceptionType = base64_decode($request->get('exception', ''));
        
        $logErrors = $this->logViewerService->getErrorsByType($filename, $exceptionType);
        
        // Group by level+message+file+line (NOT datetime — same error at different times = 1 group)
        $grouped = $logErrors->groupBy(function ($item) {
            return $item['level'] . '|' . $item['message'] . '|' . ($item['file'] ?? '') . '|' . ($item['line'] ?? '');
        });
        
        $data = $grouped->values()->map(function ($items, $index) use ($filename) {
            // Sort by datetime DESC so latest is first
            $items = $items->sortByDesc('datetime')->values();
            $first = $items->first();
            $occurrenceCount = $items->count();
            
            // Latest and earliest datetime
            $latestDatetime = $items->first()['datetime'] ?? '';
            $earliestDatetime = $items->last()['datetime'] ?? '';
            $datetimeDisplay = $occurrenceCount > 1
                ? $latestDatetime . ' → ' . $earliestDatetime
                : $latestDatetime;
            
            // Unique users
            $userNames = $items->pluck('user_name')->filter()->unique()->values();
            $userCount = $userNames->count();
            
            // Aggregate status
            $allSolved = $items->every('bug_status', 'solved');
            $anySolved = $items->contains('bug_status', 'solved');
            $bugStatus = $allSolved ? 'solved' : ($anySolved ? 'partial' : 'open');
            
            // Collect all hashes for bulk operations
            $hashes = $items->pluck('hash')->values();
            
            // Solved info from first solved entry
            $solvedEntry = $items->firstWhere('bug_status', 'solved');
            
            return [
                'no' => $index + 1,
                'datetime' => $datetimeDisplay,
                'level' => $first['level'],
                'message' => \Illuminate\Support\Str::limit($first['message'], 150),
                'file' => $first['file'] ? basename($first['file']) . ':' . $first['line'] : 'N/A',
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
                    'hash' => $first['hash']
                ]),
            ];
        })->values();
        
        return response()->json(['data' => $data]);
    }

    public function show(Request $request): View|JsonResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        $hash = $request->get('hash', '');
        
        $logDetail = $this->logViewerService->getLogDetail($filename, $hash);
        
        if (!$logDetail) {
            if ($request->ajax()) {
                return response()->json(['error' => 'Log entry not found'], 404);
            }
            abort(404, 'Log entry not found');
        }
        
        if ($request->ajax()) {
            return response()->json($logDetail);
        }
        
        return view('loglytics::show', [
            'currentFile' => $filename,
            'logDetail' => $logDetail,
        ]);
    }

    public function archive(Request $request): JsonResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        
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
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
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
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $level = $request->get('level');
        $statistics = $this->logViewerService->getStatistics($filename, $startDate, $endDate, $level);
        
        return response()->json($statistics);
    }

    public function export(Request $request): StreamedResponse
    {
        $filename = $this->sanitizeFilename($request->get('file', 'laravel.log'));
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $level = $request->get('level');
        $maxRows = config('loglytics.export.max_rows', 5000);
        $delimiter = config('loglytics.export.delimiter', ',');

        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate, $level);
        $entries = $parsed['errors']->flatten(1)->take($maxRows);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="loglytics-export-' . date('Ymd-His') . '.csv"',
        ];

        $callback = function () use ($entries, $delimiter) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Datetime', 'Level', 'Exception Type', 'Message', 'File', 'Line', 'Error Code', 'User ID', 'Status'], $delimiter);

            foreach ($entries as $entry) {
                fputcsv($handle, [
                    $entry['datetime'] ?? '',
                    $entry['level'] ?? '',
                    $entry['exception_type'] ?? '',
                    $entry['message'] ?? '',
                    $entry['file'] ?? '',
                    $entry['line'] ?? '',
                    $entry['error_code'] ?? '',
                    $entry['user_id'] ?? '',
                    $entry['bug_status'] ?? 'open',
                ], $delimiter);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function toggleBugStatus(Request $request): JsonResponse
    {
        $request->validate([
            'log_hash' => 'required|string|size:64',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string|max:500',
        ]);

        $logHash = $request->input('log_hash');
        $status = $request->input('status');
        $notes = $request->input('notes');
        $exceptionType = $request->input('exception_type');
        $userId = Auth::id();

        $bugStatus = $this->logViewerService->toggleBugStatus($logHash, $status, $userId, $notes, $exceptionType);

        return response()->json([
            'success' => true,
            'message' => $status === 'solved' 
                ? 'Occurrence marked as Solved.' 
                : 'Occurrence reverted to Open.',
            'data' => [
                'status' => $bugStatus->status,
                'solved_by' => $bugStatus->solvedBy?->getAttribute('name'),
                'solved_at' => optional($bugStatus->solved_at)->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    public function bulkToggleBugStatus(Request $request): JsonResponse
    {
        $request->validate([
            'log_hashes' => 'required|array|min:1|max:100',
            'log_hashes.*' => 'required|string|size:64',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string|max:500',
        ]);

        $logHashes = $request->input('log_hashes');
        $status = $request->input('status');
        $notes = $request->input('notes');
        $exceptionType = $request->input('exception_type');
        $userId = Auth::id();
        $count = 0;

        foreach ($logHashes as $logHash) {
            $this->logViewerService->toggleBugStatus($logHash, $status, $userId, $notes, $exceptionType);
            $count++;
        }

        return response()->json([
            'success' => true,
            'message' => $count . ' log(s) ' . ($status === 'solved' ? 'set Solved' : 'set Open') . '.',
            'count' => $count,
        ]);
    }

    /**
     * Resolve start date, end date, and preset name from request.
     */
    protected function resolveDatesFromPreset(Request $request): array
    {
        $rangePreset = $request->get('range_preset');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        if (!empty($rangePreset) && $rangePreset !== 'custom') {
            if ($rangePreset === 'all') {
                $startDate = null;
                $endDate = null;
            } else {
                $now = Carbon::now();
                $endDate = $now->format('Y-m-d');
                
                switch ($rangePreset) {
                    case '1d':
                        $startDate = $now->format('Y-m-d');
                        break;
                    case '3d':
                        $startDate = $now->subDays(2)->format('Y-m-d');
                        break;
                    case '1w':
                        $startDate = $now->subDays(6)->format('Y-m-d');
                        break;
                    case '1m':
                        $startDate = $now->subMonth()->addDay()->format('Y-m-d');
                        break;
                    case '3m':
                        $startDate = $now->subMonths(3)->addDay()->format('Y-m-d');
                        break;
                    case '6m':
                        $startDate = $now->subMonths(6)->addDay()->format('Y-m-d');
                        break;
                    default:
                        $rangePreset = 'custom';
                        break;
                }
            }
        } elseif (empty($rangePreset) && empty($startDate) && empty($endDate)) {
            $rangePreset = '';
        } else {
            $rangePreset = 'custom';
        }

        return [$startDate, $endDate, $rangePreset];
    }
}
