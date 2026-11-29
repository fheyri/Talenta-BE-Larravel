<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Company;
use App\Models\JobBookmark;
use App\Models\JobHistory;
use App\Models\JobListing;
use App\Models\User;
use App\Services\FirebaseNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class JobController extends Controller
{
    /** Daftar lowongan kerja untuk Mobile (hanya aktif) & Web Admin (?status=semua). */
    public function index(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        $search = trim((string) $request->query('q', ''));
        $kategori = trim((string) $request->query('kategori', ''));
        $statusFilter = strtolower(trim((string) $request->query('status', 'aktif')));

        $query = JobListing::with('company')->orderByDesc('id');

        if ($statusFilter === 'draft') {
            $query->where('status', 'draft');
        } elseif ($statusFilter === 'expired') {
            $today = now()->toDateString();
            $query->where(function ($q) use ($today) {
                $q->where('status', 'expired')
                    ->orWhere(function ($sub) use ($today) {
                        $sub->where('status', 'aktif')
                            ->whereNotNull('deadline')
                            ->where('deadline', '<', $today);
                    });
            });
        } elseif ($statusFilter !== 'semua') {
            $query->aktif();
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('lokasi', 'like', "%{$search}%")
                    ->orWhere('kategori', 'like', "%{$search}%")
                    ->orWhereHas('company', function ($cq) use ($search) {
                        $cq->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        if ($kategori !== '' && strtolower($kategori) !== 'semua') {
            $query->where('kategori', 'like', "%{$kategori}%");
        }

        $bookmarkedIds = $user
            ? JobBookmark::where('user_id', $user->id)->pluck('job_id')->all()
            : [];

        $jobs = $query->get()->map(
            fn (JobListing $job) => self::formatJobPayload(
                $job,
                in_array($job->id, $bookmarkedIds, true),
                $request
            )
        );

        $today = now()->toDateString();
        $totalAll = JobListing::count();
        $aktifCount = JobListing::aktif()->count();
        $draftCount = JobListing::where('status', 'draft')->count();
        $expiredCount = JobListing::where('status', 'expired')
            ->orWhere(function ($q) use ($today) {
                $q->where('status', 'aktif')
                    ->whereNotNull('deadline')
                    ->where('deadline', '<', $today);
            })->count();

        return response()->json([
            'data' => $jobs,
            'meta' => [
                'total' => $totalAll,
                'aktif' => $aktifCount,
                'draft' => $draftCount,
                'expired' => $expiredCount,
            ],
        ]);
    }

    /** Daftar notifikasi lowongan terbaru (menggabungkan tabel notifications & job_listings). */
    public function notifications(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        $bookmarkedIds = $user
            ? JobBookmark::where('user_id', $user->id)->pluck('job_id')->all()
            : [];

        if ($user) {
            $userNotifs = AppNotification::where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get();

            if ($userNotifs->isNotEmpty()) {
                $jobIds = $userNotifs
                    ->map(fn ($n) => (int) ($n->data['job_id'] ?? $n->data['lowongan_id'] ?? 0))
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values();

                $jobsById = JobListing::with('company')
                    ->whereIn('id', $jobIds)
                    ->get()
                    ->keyBy('id');

                $items = $userNotifs->map(function (AppNotification $n) use ($jobsById, $bookmarkedIds, $request) {
                    $jobId = (int) ($n->data['job_id'] ?? $n->data['lowongan_id'] ?? 0);
                    $job = $jobId > 0 ? $jobsById->get($jobId) : null;

                    return [
                        'id' => (string) ($job?->id ?? $n->id),
                        'notification_id' => $n->id,
                        'job_id' => $job?->id ?? $jobId,
                        'title' => $n->judul,
                        'message' => $n->isi ?? '',
                        'time' => $n->created_at ? $n->created_at->diffForHumans() : 'Baru saja',
                        'type' => $n->tipe ?: 'lowongan',
                        'is_read' => $n->read_at !== null,
                        'job' => $job
                            ? self::formatJobPayload($job, in_array($job->id, $bookmarkedIds, true), $request)
                            : null,
                    ];
                });

                return response()->json(['data' => $items]);
            }
        }

        $jobs = JobListing::with('company')
            ->aktif()
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $items = $jobs->map(function (JobListing $job) use ($bookmarkedIds, $request) {
            $companyName = $job->company?->nama ?? 'Perusahaan Mitra';
            $message = trim((string) ($job->pesan_notifikasi ?? ''));
            if ($message === '') {
                $message = "{$companyName} membuka lowongan {$job->judul}.";
            }

            return [
                'id' => (string) $job->id,
                'job_id' => $job->id,
                'title' => "Lowongan Baru: {$job->judul}",
                'message' => $message,
                'time' => $job->created_at ? $job->created_at->diffForHumans() : 'Baru saja',
                'type' => 'lowongan',
                'is_read' => false,
                'job' => self::formatJobPayload($job, in_array($job->id, $bookmarkedIds, true), $request),
            ];
        });

        return response()->json(['data' => $items]);
    }

    /** Tandai semua notifikasi pengguna sebagai sudah dibaca. */
    public function markNotificationsRead(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if ($user) {
            AppNotification::where('user_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Tambah lowongan kerja baru (dari Web Admin atau API) & kirim notifikasi. */
    public function store(Request $request): JsonResponse
    {
        $attributes = $this->extractJobAttributes($request);
        $attributes['created_by'] = $this->resolveUser($request)?->id;

        if ($request->hasFile('poster')) {
            $attributes['poster'] = $request->file('poster')->store('posters', 'public');
        }

        $job = JobListing::create($attributes);
        $job->load('company');

        if ($job->status === 'aktif') {
            $this->dispatchJobNotifications($job, (string) ($job->pesan_notifikasi ?? ''));
        }

        return response()->json([
            'message' => 'Lowongan berhasil dibuat.',
            'data' => self::formatJobPayload($job, false, $request),
        ], 201);
    }

    /** Ambil file poster lowongan yang di-upload dari admin web. */
    public function poster(string $filename)
    {
        $safeName = basename($filename);
        $path = storage_path('app/public/posters/' . $safeName);
        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    /** Detail satu lowongan kerja & catat ke riwayat dilihat. */
    public function show(Request $request, JobListing $job): JsonResponse
    {
        $job->load('company');
        $user = $this->resolveUser($request);

        $isBookmarked = false;
        if ($user) {
            $isBookmarked = JobBookmark::where('user_id', $user->id)
                ->where('job_id', $job->id)
                ->exists();

            JobHistory::updateOrCreate(
                ['user_id' => $user->id, 'job_id' => $job->id],
                ['aksi' => 'view', 'viewed_at' => now()]
            );
        }

        return response()->json([
            'data' => self::formatJobPayload($job, $isBookmarked, $request),
        ]);
    }

    /** Perbarui data lowongan dari Web Admin. */
    public function update(Request $request, JobListing $job): JsonResponse
    {
        $wasActive = $job->status === 'aktif';
        $attributes = $this->extractJobAttributes($request, $job);

        if ($request->boolean('remove_poster') && ! empty($job->poster)) {
            Storage::disk('public')->delete($job->poster);
            $attributes['poster'] = null;
        }

        if ($request->hasFile('poster')) {
            if (! empty($job->poster)) {
                Storage::disk('public')->delete($job->poster);
            }
            $attributes['poster'] = $request->file('poster')->store('posters', 'public');
        }

        $job->update($attributes);
        $job->load('company');

        if (! $wasActive && $job->status === 'aktif') {
            $this->dispatchJobNotifications($job, (string) ($job->pesan_notifikasi ?? ''));
        }

        return response()->json([
            'message' => 'Lowongan berhasil diperbarui.',
            'data' => self::formatJobPayload($job, false, $request),
        ]);
    }

    /** Ubah status publikasi lowongan (aktif / expired / draft) untuk arsip di web. */
    public function updateStatus(Request $request, JobListing $job): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:aktif,expired,draft'],
        ]);

        $wasActive = $job->status === 'aktif';
        $job->update(['status' => $validated['status']]);
        $job->load('company');

        if (! $wasActive && $job->status === 'aktif') {
            $this->dispatchJobNotifications($job, (string) ($job->pesan_notifikasi ?? ''));
        }

        return response()->json([
            'message' => 'Status lowongan berhasil diperbarui.',
            'data' => self::formatJobPayload($job, false, $request),
        ]);
    }

    /** Hapus lowongan kerja beserta file posternya. */
    public function destroy(JobListing $job): JsonResponse
    {
        if (! empty($job->poster)) {
            Storage::disk('public')->delete($job->poster);
        }
        $job->delete();

        return response()->json(['message' => 'Lowongan berhasil dihapus.']);
    }

    /** Simpan / hapus bookmark lowongan kerja. */
    public function toggleBookmark(Request $request, JobListing $job): JsonResponse
    {
        $user = $request->user();
        $existing = JobBookmark::where('user_id', $user->id)
            ->where('job_id', $job->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return response()->json([
                'is_bookmarked' => false,
                'message' => 'Lowongan dihapus dari bookmark.',
            ]);
        }

        JobBookmark::create([
            'user_id' => $user->id,
            'job_id' => $job->id,
        ]);

        return response()->json([
            'is_bookmarked' => true,
            'message' => 'Lowongan disimpan ke bookmark.',
        ]);
    }

    /** Daftar lowongan yang disimpan user (bookmark). */
    public function bookmarks(Request $request): JsonResponse
    {
        $user = $request->user();
        $bookmarks = JobBookmark::where('user_id', $user->id)
            ->with('job.company')
            ->orderByDesc('id')
            ->get()
            ->filter(fn ($b) => $b->job !== null)
            ->map(fn ($b) => self::formatJobPayload($b->job, true, $request))
            ->values();

        return response()->json(['data' => $bookmarks]);
    }

    /** Riwayat lowongan yang pernah dilihat atau dibuka tautannya oleh user. */
    public function histories(Request $request): JsonResponse
    {
        $user = $request->user();
        $bookmarkedIds = JobBookmark::where('user_id', $user->id)->pluck('job_id')->all();

        $rows = JobHistory::where('user_id', $user->id)
            ->with('job.company')
            ->orderByDesc('viewed_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->filter(fn ($h) => $h->job !== null)
            ->map(function (JobHistory $h) use ($bookmarkedIds, $request) {
                $payload = self::formatJobPayload(
                    $h->job,
                    in_array($h->job_id, $bookmarkedIds, true),
                    $request
                );
                $payload['aksi'] = $h->aksi;
                $payload['viewed_at'] = ($h->viewed_at ?? $h->created_at)?->toIso8601String();

                return $payload;
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    /** Format payload JSON standar yang dipakai Web & Mobile. */
    public static function formatJobPayload(
        JobListing $job,
        bool $isBookmarked = false,
        ?Request $request = null
    ): array {
        $companyName = $job->company?->nama ?? 'Perusahaan Mitra';
        $lowerCompany = strtolower($companyName);
        $isBca = str_contains($lowerCompany, 'bca');
        $isTelkom = str_contains($lowerCompany, 'telkom');
        $logoTag = match (true) {
            $isBca => 'bca',
            $isTelkom => 'telkom',
            default => 'solu',
        };

        $parsedSkills = self::parseSkillsValue($job->skills);
        if ($parsedSkills !== []) {
            $tags = $parsedSkills;
        } else {
            $tags = match (true) {
                $isBca => ['Figma', 'Prototype', 'Internship'],
                $isTelkom => ['Flutter', 'React', 'Internship'],
                default => array_values(array_filter([
                    $job->kategori,
                    ucfirst($job->tipe ?? 'Magang'),
                    'TALENTA',
                ])),
            };
        }

        $baseHost = $request
            ? $request->getSchemeAndHttpHost()
            : (app()->bound('request') && request() ? request()->getSchemeAndHttpHost() : 'http://localhost');

        $posterUrl = $job->poster
            ? rtrim($baseHost, '/') . '/api/v1/jobs/poster/' . rawurlencode(basename($job->poster))
            : null;

        $batasWaktu = $job->deadline
            ? 'Batas : ' . $job->deadline->locale('id')->translatedFormat('d F Y')
            : 'Batas : Terbuka';

        $today = now()->toDateString();
        $isExpired = $job->status === 'expired'
            || ($job->status === 'aktif' && $job->deadline !== null && $job->deadline->toDateString() < $today);

        $statusLabel = match (true) {
            $job->status === 'draft' => 'Draft',
            $isExpired => 'Expired',
            default => 'Aktif',
        };

        return [
            'id' => $job->id,
            'company_id' => $job->company_id,
            'judul' => $job->judul,
            'tipe' => ucfirst($job->tipe ?? 'Internship'),
            'tipe_raw' => $job->tipe ?? 'magang',
            'durasi' => ! empty($job->durasi) ? $job->durasi : '6 Bulan',
            'gaji' => ! empty($job->gaji) ? $job->gaji : 'Rp. 3.000.000 - 4.000.000/',
            'periode_gaji' => 'Month',
            'kuota' => $job->kuota,
            'tags' => $tags,
            'skills' => $parsedSkills,
            'nama_perusahaan' => $companyName,
            'industri_perusahaan' => $job->company?->industri,
            'is_verified' => true,
            'lokasi' => $job->lokasi ?? 'Jakarta Selatan, DKI Jakarta',
            'logo_url' => $job->company?->logo,
            'logo_tag' => $logoTag,
            'poster_url' => $posterUrl,
            'poster_name' => $job->poster ? basename($job->poster) : null,
            'deskripsi' => $job->deskripsi,
            'tanggung_jawab' => $job->tanggung_jawab,
            'kualifikasi' => $job->kualifikasi,
            'kategori' => $job->kategori,
            'pesan_notifikasi' => $job->pesan_notifikasi,
            'kontak_hr_nama' => $job->kontak_hr_nama,
            'kontak_hr_telp' => $job->kontak_hr_telp,
            'apply_url' => $job->apply_url,
            'status' => $job->status,
            'status_label' => $statusLabel,
            'deadline' => $job->deadline?->format('Y-m-d'),
            'waktu_posting' => $job->created_at ? $job->created_at->diffForHumans() : 'Baru saja',
            'created_at' => $job->created_at?->toIso8601String(),
            'batas_waktu' => $batasWaktu,
            'is_bookmarked' => $isBookmarked,
        ];
    }

    private function resolveUser(Request $request): ?User
    {
        return $request->user() ?? auth('sanctum')->user();
    }

    private function extractJobAttributes(Request $request, ?JobListing $existing = null): array
    {
        $judul = trim((string) (
            $request->input('judul')
            ?? $request->input('posisi')
            ?? $existing?->judul
            ?? 'Lowongan Baru'
        ));

        $companyName = trim((string) (
            $request->input('perusahaan')
            ?? $request->input('nama_perusahaan')
            ?? $existing?->company?->nama
            ?? 'Perusahaan Mitra'
        ));

        $companyId = $request->input('company_id');
        if (! $companyId) {
            if ($existing && $existing->company && strcasecmp($existing->company->nama, $companyName) === 0) {
                $companyId = $existing->company_id;
            } else {
                $company = Company::firstOrCreate(
                    ['nama' => $companyName],
                    [
                        'industri' => $request->input('kategori') ?? 'Umum',
                        'lokasi' => $request->input('lokasi') ?? 'Indonesia',
                        'source' => 'Web Admin',
                    ]
                );
                $companyId = $company->id;
            }
        }

        $tipeInput = strtolower((string) ($request->input('tipe') ?? $request->input('jenis') ?? $existing?->tipe ?? 'magang'));
        $tipe = match (true) {
            str_contains($tipeInput, 'full') => 'fulltime',
            str_contains($tipeInput, 'part') => 'parttime',
            str_contains($tipeInput, 'kontrak') => 'kontrak',
            str_contains($tipeInput, 'freelance') => 'freelance',
            default => 'magang',
        };

        $deadline = $existing?->deadline?->format('Y-m-d');
        if ($request->exists('deadline')) {
            $deadlineInput = trim((string) $request->input('deadline'));
            if ($deadlineInput === '') {
                $deadline = null;
            } else {
                $ts = strtotime($deadlineInput);
                if ($ts) {
                    $deadline = date('Y-m-d', $ts);
                }
            }
        }

        $pesanInput = $request->input('pesan_notifikasi')
            ?? $request->input('keterangan_notifikasi')
            ?? $request->input('keterangan');
        $pesanNotifikasi = trim((string) ($pesanInput ?? $existing?->pesan_notifikasi ?? ''));
        if ($pesanNotifikasi === '') {
            $pesanNotifikasi = "Ada lowongan baru nih di {$companyName}! Cek posisi {$judul} sekarang.";
        }

        $skillsInput = $request->input('skills');
        $skillsJson = $existing?->skills;
        if ($request->exists('skills')) {
            $parsed = self::parseSkillsValue($skillsInput);
            $skillsJson = $parsed !== [] ? json_encode($parsed, JSON_UNESCAPED_UNICODE) : null;
        }

        $kuotaInput = $request->input('kuota');
        $kuota = $existing?->kuota;
        if ($request->exists('kuota')) {
            $digits = preg_replace('/\D+/', '', (string) $kuotaInput);
            $kuota = $digits !== '' ? (int) $digits : null;
        }

        $statusInput = strtolower(trim((string) ($request->input('status') ?? $existing?->status ?? 'aktif')));
        $status = in_array($statusInput, ['aktif', 'expired', 'draft'], true) ? $statusInput : 'aktif';

        return [
            'company_id' => $companyId,
            'judul' => $judul,
            'deskripsi' => $request->input('deskripsi') ?? $existing?->deskripsi ?? 'Deskripsi lowongan pekerjaan.',
            'tanggung_jawab' => $request->input('tanggung_jawab') ?? $request->input('tanggungJawab') ?? $existing?->tanggung_jawab,
            'pesan_notifikasi' => $pesanNotifikasi,
            'kualifikasi' => $request->input('kualifikasi') ?? $request->input('persyaratan') ?? $existing?->kualifikasi,
            'skills' => $skillsJson,
            'lokasi' => $request->input('lokasi') ?? $existing?->lokasi ?? 'Jakarta, Indonesia',
            'kuota' => $kuota,
            'tipe' => $tipe,
            'durasi' => $request->input('durasi') ?? $existing?->durasi ?? '6 Bulan',
            'gaji' => $request->input('gaji') ?? $request->input('uangSaku') ?? $request->input('uang_saku') ?? $existing?->gaji,
            'kategori' => $request->input('kategori') ?? $existing?->kategori,
            'deadline' => $deadline,
            'apply_url' => $request->input('apply_url') ?? $request->input('link') ?? $existing?->apply_url,
            'kontak_hr_nama' => $request->input('kontak_hr_nama') ?? $request->input('namaHr') ?? $existing?->kontak_hr_nama,
            'kontak_hr_telp' => $request->input('kontak_hr_telp') ?? $request->input('telpHr') ?? $existing?->kontak_hr_telp,
            'status' => $status,
        ];
    }

    private function dispatchJobNotifications(JobListing $job, string $pesanNotifikasi): void
    {
        $companyName = $job->company?->nama ?? 'Perusahaan Mitra';
        $message = trim($pesanNotifikasi) !== ''
            ? trim($pesanNotifikasi)
            : "Ada lowongan baru nih di {$companyName}! Cek posisi {$job->judul} sekarang.";

        $recipientIds = User::whereIn('role', [Role::Siswa->value, Role::Alumni->value])
            ->where('is_active', true)
            ->pluck('id');

        foreach ($recipientIds as $uid) {
            AppNotification::create([
                'user_id' => $uid,
                'tipe' => 'lowongan',
                'judul' => "Lowongan Baru: {$job->judul}",
                'isi' => $message,
                'data' => [
                    'job_id' => $job->id,
                    'company' => $companyName,
                    'judul' => $job->judul,
                ],
                'created_at' => now(),
            ]);
        }

        try {
            app(FirebaseNotificationService::class)->sendJobNotification($job, $message);
        } catch (\Throwable $e) {
            Log::error('[JobController] Gagal memicu FCM: ' . $e->getMessage());
        }
    }

    /** @return list<string> */
    private static function parseSkillsValue(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw)));
        }
        if (is_string($raw) && trim($raw) !== '') {
            $trimmed = trim($raw);
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $decoded)));
            }

            return array_values(array_filter(array_map('trim', explode(',', $trimmed))));
        }

        return [];
    }
}
