<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BugReport;
use App\Models\ReportHistory;
use App\Services\FileUploadService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Exports\BugReportsExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class BugReportController extends Controller
{
    protected FileUploadService $fileUploadService;
    protected NotificationService $notificationService;

    public function __construct(FileUploadService $fileUploadService, NotificationService $notificationService)
    {
        $this->fileUploadService = $fileUploadService;
        $this->notificationService = $notificationService;
    }

    /**
     * Get user's bug reports
     */
    public function index(Request $request)
    {
        $query = BugReport::where('user_id', auth()->id())
            ->with(['application.opd', 'vulnerabilityType'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Admin: Get all bug reports
     */
    public function adminIndex(Request $request)
    {
        $query = BugReport::with(['user', 'application.opd', 'vulnerabilityType', 'handler'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Store new bug report
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'application_id' => 'required|uuid|exists:applications,id',
            'vulnerability_type_id' => 'required|uuid|exists:vulnerability_types,id',
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string|min:20',
            'langkah_reproduksi' => 'nullable|string',
            'dampak' => 'nullable|string',
            'url_terkait' => 'nullable|url|max:255',
            'tanggal_kejadian' => 'required|date|before_or_equal:today',
        ]);

        try {
            DB::beginTransaction();

            $bugReport = BugReport::create([
                'user_id' => auth()->id(),
                'application_id' => $validated['application_id'],
                'vulnerability_type_id' => $validated['vulnerability_type_id'],
                'judul' => $validated['judul'],
                'deskripsi' => $validated['deskripsi'],
                'langkah_reproduksi' => $validated['langkah_reproduksi'] ?? null,
                'dampak' => $validated['dampak'] ?? null,
                'url_terkait' => $validated['url_terkait'] ?? null,
                'tanggal_kejadian' => $validated['tanggal_kejadian'],
                'status' => 'diajukan',
                'status_apresiasi' => 'belum_dinilai',
            ]);

            $bugReport->histories()->create([
                'status_lama' => null,
                'status_baru' => 'diajukan',
                'aksi' => 'diajukan',
                'keterangan' => 'Laporan bug baru diajukan',
                'user_id' => auth()->id(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->notificationService->notifyBugReportSubmitted($bugReport);

            DB::commit();

            return response()->json([
                'message' => 'Bug report created successfully',
                'data' => $bugReport->load(['application', 'vulnerabilityType']),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get single bug report
     */
    public function show(BugReport $bugReport)
    {
        if ($bugReport->user_id !== auth()->id() && auth()->user()->role !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json(
            $bugReport->load(['application.opd', 'vulnerabilityType', 'attachments', 'histories.user', 'handler'])
        );
    }

    /**
     * Admin: Update bug report status
     */
    public function updateStatus(Request $request, BugReport $bugReport)
    {
        $validated = $request->validate([
            'status' => 'required|in:diajukan,diverifikasi,diproses,ditolak,selesai',
            'catatan' => 'nullable|string',
        ]);

        $oldStatus = $bugReport->status;

        $bugReport->update([
            'status' => $validated['status'],
            'catatan_admin' => $validated['catatan'] ?? $bugReport->catatan_admin,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
        ]);

        $bugReport->histories()->create([
            'status_lama' => $oldStatus,
            'status_baru' => $validated['status'],
            'aksi' => 'status_updated',
            'keterangan' => $validated['catatan'] ?? 'Status diperbarui oleh admin',
            'user_id' => auth()->id(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $this->notificationService->notifyBugReportStatusUpdate($bugReport);

        return response()->json([
            'message' => 'Status updated successfully',
            'data' => $bugReport,
        ]);
    }

    /**
     * Admin: Update apresiasi status
     */
    public function updateApresiasi(Request $request, BugReport $bugReport)
    {
        $validated = $request->validate([
            'status_apresiasi' => 'required|in:belum_dinilai,ditolak,diapresiasi,hall_of_fame',
        ]);

        $bugReport->update([
            'status_apresiasi' => $validated['status_apresiasi'],
            'handled_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Apresiasi updated successfully',
            'data' => $bugReport,
        ]);
    }

    /**
     * Export bug reports
     */
    public function export($format)
    {
        $filename = 'bug-reports-' . now()->format('Y-m-d');

        if ($format === 'xlsx') {
            return Excel::download(new BugReportsExport(), $filename . '.xlsx');
        }

        if ($format === 'pdf') {
            $bugReports = BugReport::with(['user', 'application.opd', 'vulnerabilityType'])->get();
            $pdf = Pdf::loadView('exports.bug-reports-pdf', compact('bugReports'))
                ->setPaper('a4', 'landscape');
            return $pdf->download($filename . '.pdf');
        }

        return response()->json(['error' => 'Invalid format'], 400);
    }
}
