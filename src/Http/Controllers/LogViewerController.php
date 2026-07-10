<?php

namespace Fqathf\Loglytics\Http\Controllers;

use Fqathf\Loglytics\Services\LogViewerService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LogViewerController extends Controller
{
    /**
     * @var LogViewerService
     */
    protected LogViewerService $logViewerService;

    /**
     * Constructor.
     * @param LogViewerService $logViewerService
     */
    public function __construct(LogViewerService $logViewerService)
    {
        $this->logViewerService = $logViewerService;
    }

    /**
     * Halaman utama log viewer - dashboard.
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $filename = $request->get('file', 'laravel.log');
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        
        $logFiles = $this->logViewerService->getLogFiles();
        $statistics = $this->logViewerService->getStatistics($filename, $startDate, $endDate);
        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate);
        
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
        ]);
    }

    /**
     * Mendapatkan data error summary untuk DataTables.
     * @param Request $request
     * @return JsonResponse
     */
    public function getErrorSummary(Request $request): JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $parsed = $this->logViewerService->parseLogFile($filename, $startDate, $endDate);
        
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

    /**
     * Halaman detail error per exception type.
     * @param Request $request
     * @return View|\Illuminate\Http\RedirectResponse
     */
    public function detail(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $filename = $request->get('file', 'laravel.log');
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

    /**
     * Mendapatkan data error detail untuk DataTables.
     * @param Request $request
     * @return JsonResponse
     */
    public function getErrorDetail(Request $request): JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
        $exceptionType = base64_decode($request->get('exception', ''));
        
        $logErrors = $this->logViewerService->getErrorsByType($filename, $exceptionType);
        
        $data = $logErrors->map(function ($item, $index) use ($filename) {
            return [
                'no' => $index + 1,
                'datetime' => $item['datetime'],
                'level' => $item['level'],
                'message' => \Illuminate\Support\Str::limit($item['message'], 150),
                'file' => $item['file'] ? basename($item['file']) . ':' . $item['line'] : 'N/A',
                'hash' => $item['hash'],
                'error_code' => $item['error_code'] ?? null,
                'user_name' => $item['user_name'] ?? null,
                'user_id' => $item['user_id'] ?? null,
                'bug_status' => $item['bug_status'] ?? 'open',
                'solved_by' => $item['solved_by'] ?? null,
                'solved_at' => $item['solved_at'] ?? null,
                'bug_notes' => $item['bug_notes'] ?? null,
                'action' => route('loglytics.show', [
                    'file' => $filename,
                    'hash' => $item['hash']
                ]),
            ];
        });
        
        return response()->json(['data' => $data->values()]);
    }

    /**
     * Menampilkan detail satu log entry.
     * @param Request $request
     * @return View|JsonResponse
     */
    public function show(Request $request): View|JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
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

    /**
     * Arsipkan log file.
     * @param Request $request
     * @return JsonResponse
     */
    public function archive(Request $request): JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
        
        if ($filename !== 'laravel.log') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya file laravel.log yang dapat diarsipkan.',
            ], 400);
        }
        
        $result = $this->logViewerService->archiveLogFile();
        
        if ($result['success']) {
            return response()->json($result);
        }
        
        return response()->json($result, 500);
    }

    /**
     * Download log file.
     * @param Request $request
     * @return BinaryFileResponse|JsonResponse
     */
    public function download(Request $request): BinaryFileResponse|JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
        $filePath = $this->logViewerService->getLogFilePath($filename);
        
        if (!$filePath) {
            return response()->json([
                'success' => false,
                'message' => 'Log file tidak ditemukan.',
            ], 404);
        }
        
        return response()->download($filePath, $filename);
    }

    /**
     * Mendapatkan statistik untuk dashboard.
     * @param Request $request
     * @return JsonResponse
     */
    public function statistics(Request $request): JsonResponse
    {
        $filename = $request->get('file', 'laravel.log');
        list($startDate, $endDate, $rangePreset) = $this->resolveDatesFromPreset($request);
        $statistics = $this->logViewerService->getStatistics($filename, $startDate, $endDate);
        
        return response()->json($statistics);
    }

    /**
     * Toggle status bug (solved/open).
     * @param Request $request
     * @return JsonResponse
     */
    public function toggleBugStatus(Request $request): JsonResponse
    {
        $request->validate([
            'log_hash' => 'required|string|size:32',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string',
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
                ? 'Occurrence berhasil ditandai sebagai Solved.' 
                : 'Occurrence berhasil dikembalikan ke status Open.',
            'data' => [
                'status' => $bugStatus->status,
                'solved_by' => $bugStatus->solvedBy ? $bugStatus->solvedBy->name : null,
                'solved_at' => optional($bugStatus->solved_at)->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * Bulk toggle status bug untuk beberapa occurrence sekaligus.
     * @param Request $request
     * @return JsonResponse
     */
    public function bulkToggleBugStatus(Request $request): JsonResponse
    {
        $request->validate([
            'log_hashes' => 'required|array|min:1',
            'log_hashes.*' => 'required|string|size:32',
            'status' => 'required|in:open,solved',
            'notes' => 'nullable|string|max:1000',
            'exception_type' => 'nullable|string',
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
            'message' => $count . ' baris log berhasil di-' . ($status === 'solved' ? 'set Solved' : 'set Open') . '.',
            'count' => $count,
        ]);
    }

    /**
     * Resolves start date, end date, and preset name from request.
     * @param Request $request
     * @return array [startDate, endDate, rangePreset]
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
