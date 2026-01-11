<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Services\FileUploadService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Exports\DataRequestsExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class DataRequestController extends Controller
{
    protected FileUploadService $fileUploadService;
    protected NotificationService $notificationService;

    public function __construct(FileUploadService $fileUploadService, NotificationService $notificationService)
    {
        $this->fileUploadService = $fileUploadService;
        $this->notificationService = $notificationService;
    }

    /**
     * Get user's data requests
     */
    public function index(Request $request)
    {
        $query = DataRequest::where('user_id', auth()->id())
            ->with(['opd'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Admin: Get all data requests
     */
    public function adminIndex(Request $request)
    {
        $query = DataRequest::with(['user', 'opd', 'handler'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Store new data request
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'opd_id' => 'nullable|uuid|exists:opd,id',
            'nama_data' => 'required|string|max:255',
            'sumber_data' => 'nullable|string|max:255',
            'tujuan_penggunaan' => 'required|string|min:20',
            'deskripsi' => 'nullable|string',
            'format_data' => 'required|array|min:1',
            'format_data.*' => 'in:excel,csv,pdf,json,xml',
            'tanggal_dibutuhkan' => 'nullable|date|after:today',
        ]);

        try {
            DB::beginTransaction();

            $dataRequest = DataRequest::create([
                'user_id' => auth()->id(),
                'opd_id' => $validated['opd_id'] ?? null,
                'nama_data' => $validated['nama_data'],
                'sumber_data' => $validated['sumber_data'] ?? null,
                'tujuan_penggunaan' => $validated['tujuan_penggunaan'],
                'deskripsi' => $validated['deskripsi'] ?? null,
                'format_data' => $validated['format_data'],
                'tanggal_dibutuhkan' => $validated['tanggal_dibutuhkan'] ?? null,
                'status' => 'diajukan',
            ]);

            $dataRequest->histories()->create([
                'status_lama' => null,
                'status_baru' => 'diajukan',
                'aksi' => 'diajukan',
                'keterangan' => 'Permintaan data baru diajukan',
                'user_id' => auth()->id(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->notificationService->notifyDataRequestSubmitted($dataRequest);

            DB::commit();

            return response()->json([
                'message' => 'Data request created successfully',
                'data' => $dataRequest->load('opd'),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get single data request
     */
    public function show(DataRequest $dataRequest)
    {
        if ($dataRequest->user_id !== auth()->id() && auth()->user()->role !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json(
            $dataRequest->load(['opd', 'histories.user', 'handler'])
        );
    }

    /**
     * Admin: Update status
     */
    public function updateStatus(Request $request, DataRequest $dataRequest)
    {
        $validated = $request->validate([
            'status' => 'required|in:diajukan,diverifikasi,diproses,tersedia,ditolak,selesai',
            'catatan' => 'nullable|string',
            'alasan_penolakan' => 'nullable|string|required_if:status,ditolak',
        ]);

        $oldStatus = $dataRequest->status;

        $dataRequest->update([
            'status' => $validated['status'],
            'catatan_admin' => $validated['catatan'] ?? $dataRequest->catatan_admin,
            'alasan_penolakan' => $validated['alasan_penolakan'] ?? null,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
        ]);

        $dataRequest->histories()->create([
            'status_lama' => $oldStatus,
            'status_baru' => $validated['status'],
            'aksi' => 'status_updated',
            'keterangan' => $validated['catatan'] ?? 'Status diperbarui',
            'user_id' => auth()->id(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $this->notificationService->notifyDataRequestStatusUpdate($dataRequest);

        return response()->json([
            'message' => 'Status updated successfully',
            'data' => $dataRequest,
        ]);
    }

    /**
     * Admin: Upload data file
     */
    public function uploadData(Request $request, DataRequest $dataRequest)
    {
        $request->validate([
            'data_file' => 'required|file|mimes:xlsx,xls,csv,pdf,json,xml,zip|max:51200',
        ]);

        try {
            $file = $request->file('data_file');
            $path = $file->store('data-requests/' . $dataRequest->id, 'public');

            $dataRequest->update([
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
                'status' => 'tersedia',
                'handled_by' => auth()->id(),
                'handled_at' => now(),
                'expired_at' => now()->addDays(30),
            ]);

            $this->notificationService->notifyDataRequestStatusUpdate($dataRequest);

            return response()->json([
                'message' => 'File uploaded successfully',
                'data' => $dataRequest,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Download data file
     */
    public function download(DataRequest $dataRequest)
    {
        if ($dataRequest->user_id !== auth()->id() && auth()->user()->role !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (!$dataRequest->file_path || !Storage::disk('public')->exists($dataRequest->file_path)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        if ($dataRequest->isExpired()) {
            return response()->json(['error' => 'Download link expired'], 410);
        }

        $dataRequest->incrementDownloadCount();

        return Storage::disk('public')->download($dataRequest->file_path, $dataRequest->file_name);
    }

    /**
     * Export data requests
     */
    public function export($format)
    {
        $filename = 'data-requests-' . now()->format('Y-m-d');

        if ($format === 'xlsx') {
            return Excel::download(new DataRequestsExport(), $filename . '.xlsx');
        }

        if ($format === 'pdf') {
            $dataRequests = DataRequest::with(['user', 'opd'])->get();
            $pdf = Pdf::loadView('exports.data-requests-pdf', compact('dataRequests'))
                ->setPaper('a4', 'landscape');
            return $pdf->download($filename . '.pdf');
        }

        return response()->json(['error' => 'Invalid format'], 400);
    }
}
