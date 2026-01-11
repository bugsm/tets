<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function index()
    {
        return response()->json(
            Application::with('opd')->where('is_active', true)->orderBy('nama')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'opd_id' => 'required|uuid|exists:opd,id',
            'nama' => 'required|string|max:255',
            'versi' => 'nullable|string|max:50',
            'url' => 'nullable|url|max:255',
            'deskripsi' => 'nullable|string',
            'platform' => 'required|in:website,mobile,desktop,api,lainnya',
            'pic_nama' => 'nullable|string|max:255',
            'pic_telepon' => 'nullable|string|max:20',
            'pic_email' => 'nullable|email|max:255',
        ]);

        $application = Application::create($validated);

        return response()->json([
            'message' => 'Application created successfully',
            'data' => $application->load('opd'),
        ], 201);
    }

    public function show(Application $application)
    {
        return response()->json($application->load(['opd', 'bugReports']));
    }

    public function update(Request $request, Application $application)
    {
        $validated = $request->validate([
            'opd_id' => 'required|uuid|exists:opd,id',
            'nama' => 'required|string|max:255',
            'versi' => 'nullable|string|max:50',
            'url' => 'nullable|url|max:255',
            'deskripsi' => 'nullable|string',
            'platform' => 'required|in:website,mobile,desktop,api,lainnya',
            'pic_nama' => 'nullable|string|max:255',
            'pic_telepon' => 'nullable|string|max:20',
            'pic_email' => 'nullable|email|max:255',
            'is_active' => 'boolean',
        ]);

        $application->update($validated);

        return response()->json([
            'message' => 'Application updated successfully',
            'data' => $application->load('opd'),
        ]);
    }

    public function destroy(Application $application)
    {
        $application->delete();

        return response()->json([
            'message' => 'Application deleted successfully',
        ]);
    }
}
