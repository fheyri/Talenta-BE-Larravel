<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\CareerHistory;
use App\Models\Certificate;
use App\Models\Project;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileDataController extends Controller
{
    /** Ambil seluruh keahlian, sertifikasi, proyek, dan riwayat karier pengguna login. */
    public function details(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === Role::Siswa) {
            $siswa = $user->siswaProfile()->with(['skills', 'certificates', 'projects'])->firstOrCreate([]);

            return response()->json([
                'data' => [
                    'skills' => $siswa->skills->map(fn (Skill $s) => [
                        'id' => $s->id,
                        'nama' => $s->nama,
                        'level' => $s->pivot?->level ?? 'menengah',
                    ])->values(),
                    'certificates' => $siswa->certificates->values(),
                    'projects' => $siswa->projects->values(),
                    'career_histories' => [],
                ],
            ]);
        }

        $alumni = $user->alumniProfile()->with('careerHistories')->firstOrCreate([]);

        return response()->json([
            'data' => [
                'skills' => [],
                'certificates' => [],
                'projects' => [],
                'status_karier' => $alumni->status_karier,
                'career_histories' => $alumni->careerHistories->values(),
            ],
        ]);
    }

    public function storeSkill(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'level' => ['nullable', 'in:pemula,menengah,mahir'],
        ]);

        $siswa = $request->user()->siswaProfile()->firstOrCreate([]);
        $skill = Skill::firstOrCreate(['nama' => trim($validated['nama'])]);
        $siswa->skills()->syncWithoutDetaching([
            $skill->id => ['level' => $validated['level'] ?? 'menengah'],
        ]);

        return response()->json([
            'data' => [
                'id' => $skill->id,
                'nama' => $skill->nama,
                'level' => $validated['level'] ?? 'menengah',
            ],
        ], 201);
    }

    public function deleteSkill(Request $request, Skill $skill): JsonResponse
    {
        $siswa = $request->user()->siswaProfile()->first();
        if ($siswa) {
            $siswa->skills()->detach($skill->id);
        }

        return response()->json(['ok' => true]);
    }

    public function storeCertificate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:200'],
            'penerbit' => ['nullable', 'string', 'max:150'],
            'tahun' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ]);

        $siswa = $request->user()->siswaProfile()->firstOrCreate([]);
        $cert = Certificate::create([
            'siswa_id' => $siswa->id,
            'nama' => trim($validated['nama']),
            'penerbit' => $validated['penerbit'] ?? null,
            'tahun' => $validated['tahun'] ?? null,
        ]);

        return response()->json(['data' => $cert], 201);
    }

    public function deleteCertificate(Request $request, Certificate $certificate): JsonResponse
    {
        $siswa = $request->user()->siswaProfile()->first();
        abort_unless($siswa && $certificate->siswa_id === $siswa->id, 403);
        $certificate->delete();

        return response()->json(['ok' => true]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipe' => ['required', 'in:proyek,pkl'],
            'judul' => ['required', 'string', 'max:200'],
            'deskripsi' => ['nullable', 'string'],
            'tempat' => ['nullable', 'string', 'max:200'],
        ]);

        $siswa = $request->user()->siswaProfile()->firstOrCreate([]);
        $proj = Project::create([
            'siswa_id' => $siswa->id,
            'tipe' => $validated['tipe'],
            'judul' => trim($validated['judul']),
            'deskripsi' => $validated['deskripsi'] ?? null,
            'tempat' => $validated['tempat'] ?? null,
        ]);

        return response()->json(['data' => $proj], 201);
    }

    public function deleteProject(Request $request, Project $project): JsonResponse
    {
        $siswa = $request->user()->siswaProfile()->first();
        abort_unless($siswa && $project->siswa_id === $siswa->id, 403);
        $project->delete();

        return response()->json(['ok' => true]);
    }

    public function updateCareer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status_karier' => ['required', 'in:bekerja,wirausaha,pendidikan,lainnya'],
            'perusahaan' => ['required', 'string', 'max:200'],
            'posisi' => ['required', 'string', 'max:150'],
            'bidang' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:200'],
            'tahun_mulai' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ]);

        $alumni = $request->user()->alumniProfile()->firstOrCreate([]);
        $alumni->update(['status_karier' => $validated['status_karier']]);

        CareerHistory::where('alumni_id', $alumni->id)->update(['is_current' => false]);
        $history = CareerHistory::create([
            'alumni_id' => $alumni->id,
            'perusahaan' => trim($validated['perusahaan']),
            'posisi' => trim($validated['posisi']),
            'bidang' => $validated['bidang'] ?? null,
            'lokasi' => $validated['lokasi'] ?? null,
            'tahun_mulai' => $validated['tahun_mulai'] ?? (int) date('Y'),
            'is_current' => true,
        ]);

        return response()->json([
            'message' => 'Status karier berhasil disimpan.',
            'data' => $history,
        ]);
    }
}

