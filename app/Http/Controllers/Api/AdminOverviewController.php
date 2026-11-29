<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AlumniProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\PsikotesAttempt;
use App\Models\PsikotesTest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminOverviewController extends Controller
{
    /** Statistik & ringkasan live dari DB untuk halaman Dashboard & Analytics Web Admin. */
    public function dashboard(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $totalLowongan = JobListing::count();
        $lowonganAktif = JobListing::aktif()->count();
        $lowonganDraft = JobListing::where('status', 'draft')->count();
        $lowonganExpired = max(0, $totalLowongan - $lowonganAktif - $lowonganDraft);

        $totalPerusahaan = Company::count();
        $totalSiswa = User::where('role', Role::Siswa->value)->count();
        $totalAlumni = User::where('role', Role::Alumni->value)->count();
        $totalPsikotes = PsikotesTest::count();
        $totalAttempts = PsikotesAttempt::count();

        $alumniCounts = AlumniProfile::selectRaw('status_karier, COUNT(*) as cnt')
            ->groupBy('status_karier')
            ->pluck('cnt', 'status_karier');

        $bekerja = (int) ($alumniCounts['bekerja'] ?? 0);
        $pendidikan = (int) ($alumniCounts['pendidikan'] ?? 0);
        $wirausaha = (int) ($alumniCounts['wirausaha'] ?? 0);
        $lainnya = (int) ($alumniCounts['lainnya'] ?? 0);
        $belumDiisi = max(0, $totalAlumni - ($bekerja + $pendidikan + $wirausaha + $lainnya));
        $denomAlumni = max(1, $totalAlumni);

        $alumniDistribusi = [
            [
                'key' => 'bekerja',
                'label' => 'Bekerja ( PT / Industri )',
                'jumlah' => $bekerja,
                'persen' => (int) round(($bekerja / $denomAlumni) * 100),
            ],
            [
                'key' => 'pendidikan',
                'label' => 'Melanjutkan Kuliah ( PTN / PTS / PTLN )',
                'jumlah' => $pendidikan,
                'persen' => (int) round(($pendidikan / $denomAlumni) * 100),
            ],
            [
                'key' => 'wirausaha',
                'label' => 'Wirausaha Mandiri',
                'jumlah' => $wirausaha,
                'persen' => (int) round(($wirausaha / $denomAlumni) * 100),
            ],
            [
                'key' => 'lainnya',
                'label' => 'Mencari Kerja / Lainnya',
                'jumlah' => $lainnya + $belumDiisi,
                'persen' => (int) round((($lainnya + $belumDiisi) / $denomAlumni) * 100),
            ],
        ];

        $recentJobs = JobListing::with('company')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (JobListing $j) => JobController::formatJobPayload($j, false, $request))
            ->values();

        $monthlyMap = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $dt = now()->subMonths($offset);
            $key = $dt->format('Y-m');
            $monthlyMap[$key] = [
                'bulan' => $dt->locale('id')->translatedFormat('M'),
                'aktif' => 0,
                'expired' => 0,
            ];
        }

        foreach (JobListing::get(['id', 'status', 'deadline', 'created_at']) as $job) {
            $key = ($job->created_at ?? now())->format('Y-m');
            if (! isset($monthlyMap[$key])) {
                continue;
            }
            $isExp = $job->status === 'expired'
                || ($job->status === 'aktif' && $job->deadline !== null && $job->deadline->toDateString() < $today);
            if ($isExp) {
                $monthlyMap[$key]['expired']++;
            } else {
                $monthlyMap[$key]['aktif']++;
            }
        }

        $categoryStats = JobListing::selectRaw("COALESCE(NULLIF(kategori, ''), 'Umum') as kategori, COUNT(*) as total")
            ->groupBy('kategori')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($r) => ['kategori' => $r->kategori, 'total' => (int) $r->total])
            ->values();

        $expiringCount = JobListing::where('status', 'aktif')
            ->whereNotNull('deadline')
            ->whereBetween('deadline', [$today, now()->addDays(7)->toDateString()])
            ->count();

        $missingCareerCount = User::where('role', Role::Alumni->value)
            ->where(function ($q) {
                $q->whereDoesntHave('alumniProfile')
                    ->orWhereHas('alumniProfile', fn ($aq) => $aq->whereNull('status_karier'));
            })
            ->count();

        $alerts = [
            [
                'judul' => "{$expiringCount} lowongan akan berakhir dalam 7 hari",
                'href' => '/lowongan',
                'link' => 'Lihat Lowongan',
                'desc' => $expiringCount > 0
                    ? 'Periksa tenggat waktu lowongan aktif sebelum otomatis ditutup.'
                    : 'Semua lowongan aktif memiliki tenggat waktu aman.',
            ],
            [
                'judul' => "{$missingCareerCount} data alumni belum mengisi status karier",
                'href' => '/alumni',
                'link' => 'Lihat Alumni',
                'desc' => $missingCareerCount > 0
                    ? 'Ingatkan alumni melengkapi tracer study di aplikasi mobile.'
                    : 'Seluruh akun alumni terdaftar sudah memiliki status karier.',
            ],
            [
                'judul' => "{$totalPsikotes} modul tes psikotes terdaftar di sistem",
                'href' => '/psikotes',
                'link' => 'Lihat Psikotes',
                'desc' => "Total {$totalAttempts} sesi pengerjaan tercatat dari aplikasi mobile.",
            ],
        ];

        return response()->json([
            'data' => [
                'stats' => [
                    'total_lowongan' => $totalLowongan,
                    'lowongan_aktif' => $lowonganAktif,
                    'lowongan_draft' => $lowonganDraft,
                    'lowongan_expired' => $lowonganExpired,
                    'total_perusahaan' => $totalPerusahaan,
                    'total_siswa' => $totalSiswa,
                    'total_alumni' => $totalAlumni,
                    'total_psikotes' => $totalPsikotes,
                    'total_attempts' => $totalAttempts,
                ],
                'chart' => array_values($monthlyMap),
                'categories' => $categoryStats,
                'alumni_distribusi' => $alumniDistribusi,
                'recent_jobs' => $recentJobs,
                'alerts' => $alerts,
            ],
        ]);
    }

    /** Daftar pengguna berdasarkan role (siswa, alumni, admin) dari DB. */
    public function users(Request $request): JsonResponse
    {
        $role = strtolower(trim((string) $request->query('role', 'siswa')));
        $search = trim((string) $request->query('q', ''));

        $query = User::query()->orderByDesc('id');

        if ($role === 'admin') {
            $query->whereIn('role', [Role::Admin->value, Role::SuperAdmin->value]);
        } elseif ($role === 'alumni') {
            $query->where('role', Role::Alumni->value)->with(['alumniProfile.careerHistories']);
        } elseif ($role === 'siswa') {
            $query->where('role', Role::Siswa->value)->with(['siswaProfile.skills', 'siswaProfile.certificates', 'siswaProfile.projects']);
        } else {
            $query->with(['siswaProfile', 'alumniProfile']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $rows = $query->get()->map(fn (User $u) => $this->formatUserRow($u))->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => $rows->count(),
                'aktif' => $rows->where('is_active', true)->count(),
            ],
        ]);
    }

    /** Detail lengkap satu user (siswa / alumni / admin). */
    public function showUser(User $user): JsonResponse
    {
        $user->load([
            'siswaProfile.skills',
            'siswaProfile.certificates',
            'siswaProfile.projects',
            'alumniProfile.careerHistories',
            'psikotesAttempts.test:id,judul',
        ]);

        $row = $this->formatUserRow($user);
        $row['psikotes_attempts'] = $user->psikotesAttempts->map(fn ($a) => [
            'id' => $a->id,
            'tes' => $a->test?->judul ?? 'Tes Psikotes',
            'attempt_ke' => (int) $a->attempt_ke,
            'status' => $a->status,
            'total_skor' => $a->total_skor,
            'hasil' => $a->hasil,
            'started_at' => $a->started_at?->toIso8601String(),
        ])->values();

        return response()->json(['data' => $row]);
    }

    /** Tambah akun admin BKK baru dari Web. */
    public function storeAdmin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'super_admin'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $admin = User::create([
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'password' => $validated['password'],
            'role' => Role::from($validated['role']),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_profile_complete' => true,
        ]);

        return response()->json([
            'message' => 'Admin berhasil ditambahkan.',
            'data' => $this->formatUserRow($admin),
        ], 201);
    }

    /** Perbarui akun admin BKK dari Web. */
    public function updateAdmin(Request $request, User $user): JsonResponse
    {
        abort_unless($user->isAdmin(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['admin', 'super_admin'])],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $updates = [
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'role' => Role::from($validated['role']),
            'is_active' => (bool) ($validated['is_active'] ?? $user->is_active),
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = $validated['password'];
        }

        $user->update($updates);

        return response()->json([
            'message' => 'Data admin berhasil diperbarui.',
            'data' => $this->formatUserRow($user->fresh()),
        ]);
    }

    /** Toggle status aktif/nonaktif admin. */
    public function toggleAdmin(User $user): JsonResponse
    {
        abort_unless($user->isAdmin(), 404);

        $user->update(['is_active' => ! $user->is_active]);

        return response()->json([
            'message' => 'Status admin diperbarui.',
            'data' => $this->formatUserRow($user->fresh()),
        ]);
    }

    /** Hapus akun admin (soft delete). */
    public function destroyAdmin(User $user): JsonResponse
    {
        abort_unless($user->isAdmin(), 404);
        $user->delete();

        return response()->json(['message' => 'Admin berhasil dihapus.']);
    }

    private function formatUserRow(User $u): array
    {
        $siswa = $u->siswaProfile;
        $alumni = $u->alumniProfile;
        $currentCareer = $alumni?->careerHistories?->sortByDesc('is_current')->first();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone ?? $siswa?->no_hp ?? $alumni?->no_hp,
            'role' => $u->role->value,
            'role_label' => match ($u->role) {
                Role::SuperAdmin => 'Super Admin',
                Role::Admin => 'Admin',
                Role::Alumni => 'Alumni',
                default => 'Siswa',
            },
            'is_active' => (bool) $u->is_active,
            'is_profile_complete' => (bool) $u->is_profile_complete,
            'token_balance' => (int) $u->token_balance,
            'created_at' => $u->created_at?->locale('id')->translatedFormat('d F Y, H:i') . ' WIB',
            'siswa_profile' => $siswa ? [
                'id' => $siswa->id,
                'nis' => $siswa->nis,
                'sekolah' => $siswa->sekolah ?? 'SMK Negeri 1 Cibinong',
                'kelas' => $siswa->kelas,
                'jurusan' => $siswa->jurusan,
                'no_hp' => $siswa->no_hp,
                'alamat' => $siswa->alamat,
                'bio' => $siswa->bio,
                'skills' => $siswa->relationLoaded('skills') ? $siswa->skills->pluck('nama')->values() : [],
                'certificates_count' => $siswa->relationLoaded('certificates') ? $siswa->certificates->count() : 0,
                'projects_count' => $siswa->relationLoaded('projects') ? $siswa->projects->count() : 0,
            ] : null,
            'alumni_profile' => $alumni ? [
                'id' => $alumni->id,
                'sekolah' => $alumni->sekolah ?? 'SMK Negeri 1 Cibinong',
                'angkatan' => $alumni->angkatan,
                'jurusan' => $alumni->jurusan,
                'no_hp' => $alumni->no_hp,
                'bio' => $alumni->bio,
                'status_karier' => $alumni->status_karier ?? 'lainnya',
                'perusahaan_atau_instansi' => $currentCareer?->perusahaan,
                'posisi' => $currentCareer?->posisi,
                'career_histories' => $alumni->relationLoaded('careerHistories')
                    ? $alumni->careerHistories->values()
                    : [],
            ] : null,
        ];
    }
}

