<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Opd;
use Illuminate\Http\Request;

class OpdController extends Controller
{
    public function index()
    {
        return response()->json(
            Opd::where('is_active', true)->orderBy('nama')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode' => 'required|string|max:20|unique:opd,kode',
            'nama' => 'required|string|max:255',
            'singkatan' => 'nullable|string|max:50',
            'alamat' => 'nullable|string',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
        ]);

        $opd = Opd::create($validated);

        return response()->json([
            'message' => 'OPD created successfully',
            'data' => $opd,
        ], 201);
    }

    public function show(Opd $opd)
    {
        return response()->json($opd->load('applications'));
    }

    public function update(Request $request, Opd $opd)
    {
        $validated = $request->validate([
            'kode' => 'required|string|max:20|unique:opd,kode,' . $opd->id,
            'nama' => 'required|string|max:255',
            'singkatan' => 'nullable|string|max:50',
            'alamat' => 'nullable|string',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
            'is_active' => 'boolean',
        ]);

        $opd->update($validated);

        return response()->json([
            'message' => 'OPD updated successfully',
            'data' => $opd,
        ]);
    }

    public function destroy(Opd $opd)
    {
        $opd->delete();

        return response()->json([
            'message' => 'OPD deleted successfully',
        ]);
    }
}
