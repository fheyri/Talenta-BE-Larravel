<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\JobBookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    /** Daftar perusahaan aktif untuk Web & Mobile. */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $industri = trim((string) $request->query('industri', ''));

        $query = Company::withCount(['jobs' => function ($q) {
            $q->aktif();
        }])->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('lokasi', 'like', "%{$search}%")
                    ->orWhere('industri', 'like', "%{$search}%");
            });
        }

        if ($industri !== '' && strtolower($industri) !== 'semua industri') {
            $query->where('industri', 'like', "%{$industri}%");
        }

        $companies = $query->get()->map(fn (Company $c) => $this->formatCompany($c));

        $totalCompanies = Company::count();
        $withJobs = Company::has('jobs')->count();

        return response()->json([
            'data' => $companies,
            'meta' => [
                'total' => $totalCompanies,
                'aktif' => $totalCompanies,
                'dengan_lowongan' => $withJobs,
            ],
        ]);
    }

    /** Detail satu perusahaan beserta daftar lowongan aktifnya. */
    public function show(Request $request, Company $company): JsonResponse
    {
        $company->load(['jobs' => function ($q) {
            $q->with('company')->aktif()->orderByDesc('id');
        }]);
        $company->loadCount(['jobs' => fn ($q) => $q->aktif()]);

        $user = $request->user() ?? auth('sanctum')->user();
        $bookmarkedIds = $user
            ? JobBookmark::where('user_id', $user->id)->pluck('job_id')->all()
            : [];

        $jobs = $company->jobs->map(
            fn ($job) => JobController::formatJobPayload(
                $job,
                in_array($job->id, $bookmarkedIds, true),
                $request
            )
        )->values();

        $payload = $this->formatCompany($company);
        $payload['jobs'] = $jobs;

        return response()->json(['data' => $payload]);
    }

    /** Tambah perusahaan baru (dari Web Admin). */
    public function store(Request $request): JsonResponse
    {
        $nama = trim((string) ($request->input('nama') ?? $request->input('name') ?? ''));
        if ($nama === '') {
            return response()->json(['message' => 'Nama perusahaan wajib diisi.'], 422);
        }

        $company = Company::create($this->extractCompanyAttributes($request, $nama));
        $company->loadCount(['jobs' => fn ($q) => $q->aktif()]);

        return response()->json([
            'message' => 'Perusahaan berhasil ditambahkan.',
            'data' => $this->formatCompany($company),
        ], 201);
    }

    /** Perbarui data perusahaan (dari Web Admin). */
    public function update(Request $request, Company $company): JsonResponse
    {
        $nama = trim((string) ($request->input('nama') ?? $request->input('name') ?? $company->nama));
        if ($nama === '') {
            return response()->json(['message' => 'Nama perusahaan wajib diisi.'], 422);
        }

        $company->update($this->extractCompanyAttributes($request, $nama, $company));
        $company->loadCount(['jobs' => fn ($q) => $q->aktif()]);

        return response()->json([
            'message' => 'Perusahaan berhasil diperbarui.',
            'data' => $this->formatCompany($company),
        ]);
    }

    /** Hapus perusahaan. */
    public function destroy(Company $company): JsonResponse
    {
        $company->jobs()->delete();
        $company->delete();

        return response()->json(['message' => 'Perusahaan berhasil dihapus.']);
    }

    private function extractCompanyAttributes(
        Request $request,
        string $nama,
        ?Company $existing = null
    ): array {
        return [
            'nama' => $nama,
            'industri' => $request->input('industri') ?? $request->input('industry') ?? $existing?->industri ?? 'Umum',
            'lokasi' => $request->input('lokasi') ?? $request->input('location') ?? $existing?->lokasi ?? 'Indonesia',
            'alamat' => $request->input('alamat') ?? $existing?->alamat,
            'website' => $request->input('website') ?? $existing?->website,
            'pic_nama' => $request->input('pic_nama') ?? $existing?->pic_nama,
            'pic_jabatan' => $request->input('pic_jabatan') ?? $existing?->pic_jabatan,
            'pic_telepon' => $request->input('pic_telepon') ?? $existing?->pic_telepon,
            'source' => $request->input('source') ?? $existing?->source ?? 'Web Admin',
        ];
    }

    private function formatCompany(Company $c): array
    {
        $lower = strtolower($c->nama);
        $logoTag = match (true) {
            str_contains($lower, 'bca') => 'bca',
            str_contains($lower, 'telkom') => 'telkom',
            default => 'solu',
        };
        $jobsCount = (int) ($c->jobs_count ?? $c->jobs()->aktif()->count());

        return [
            'id' => $c->id,
            'name' => $c->nama,
            'nama' => $c->nama,
            'industry' => $c->industri ?? 'Teknologi Informasi & Software',
            'industri' => $c->industri ?? 'Teknologi Informasi & Software',
            'location' => $c->lokasi ?? 'Jakarta, Indonesia',
            'lokasi' => $c->lokasi ?? 'Jakarta, Indonesia',
            'alamat' => $c->alamat,
            'website' => $c->website,
            'pic_nama' => $c->pic_nama,
            'pic_jabatan' => $c->pic_jabatan,
            'pic_telepon' => $c->pic_telepon,
            'logo_url' => $c->logo,
            'source' => $c->source ?? 'Verified Partner',
            'logo_tag' => $logoTag,
            'open_jobs_count' => $jobsCount,
            'jumlah_lowongan' => $jobsCount,
            'created_at' => $c->created_at?->toDateTimeString(),
        ];
    }
}
