<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PsikotesAttempt;
use App\Models\PsikotesOption;
use App\Models\PsikotesQuestion;
use App\Models\PsikotesResultRange;
use App\Models\PsikotesTest;
use App\Services\PsikotesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminPsikotesController extends Controller
{
    /** Daftar seluruh tes psikotes + statistik + riwayat pengerjaan untuk Web Admin. */
    public function index(): JsonResponse
    {
        $tests = PsikotesTest::withCount(['questions', 'attempts', 'resultRanges'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (PsikotesTest $t) => $this->formatTestSummary($t));

        $attempts = PsikotesAttempt::with([
            'user:id,name,email,role',
            'test:id,judul,gratis_percobaan,durasi_menit',
        ])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PsikotesAttempt $a) => $this->formatAttemptRow($a));

        return response()->json([
            'data' => $tests,
            'riwayat' => $attempts,
            'meta' => [
                'total' => $tests->count(),
                'aktif' => $tests->where('is_active', true)->count(),
                'nonaktif' => $tests->where('is_active', false)->count(),
                'total_attempts' => PsikotesAttempt::count(),
            ],
        ]);
    }

    /** Detail satu tes beserta soal, opsi+skor, rentang hasil, dan riwayat peserta. */
    public function show(PsikotesTest $test): JsonResponse
    {
        $test->load([
            'questions' => fn ($q) => $q->orderBy('urutan')->with('options'),
            'resultRanges' => fn ($q) => $q->orderByDesc('min_skor'),
            'attempts' => fn ($q) => $q->with(['user:id,name,email,role', 'test:id,judul,gratis_percobaan,durasi_menit'])->orderByDesc('id')->limit(30),
        ]);

        $summary = $this->formatTestSummary($test);
        $summary['created_at'] = $test->created_at?->toIso8601String();
        $summary['updated_at'] = $test->updated_at?->toIso8601String();
        $summary['total_penyelesaian'] = $test->attempts->where('status', 'selesai')->count();

        $summary['questions'] = $test->questions->map(function (PsikotesQuestion $q) {
            return [
                'id' => $q->id,
                'urutan' => (int) $q->urutan,
                'pertanyaan' => $q->pertanyaan,
                'options' => $q->options->map(fn (PsikotesOption $o) => [
                    'id' => $o->id,
                    'teks' => $o->teks,
                    'skor' => (int) $o->skor,
                ])->values(),
            ];
        })->values();

        $summary['result_ranges'] = $test->resultRanges->map(fn (PsikotesResultRange $r) => [
            'id' => $r->id,
            'min_skor' => (int) $r->min_skor,
            'max_skor' => (int) $r->max_skor,
            'kategori' => $r->kategori,
            'deskripsi' => $r->deskripsi,
        ])->values();

        $summary['riwayat'] = $test->attempts->map(
            fn (PsikotesAttempt $a) => $this->formatAttemptRow($a)
        )->values();

        return response()->json(['data' => $summary]);
    }

    /** Tambah tes psikotes baru beserta daftar soal & opsi bobot skor dari Web Admin. */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateTestPayload($request);

        $test = DB::transaction(function () use ($validated) {
            $test = PsikotesTest::create([
                'judul' => $validated['judul'],
                'kategori' => $validated['kategori'],
                'format_tes' => $validated['format_tes'],
                'deskripsi' => $validated['deskripsi'],
                'durasi_menit' => $validated['durasi_menit'],
                'gratis_percobaan' => $validated['gratis_percobaan'],
                'token_cost' => $validated['token_cost'],
                'is_active' => $validated['is_active'],
            ]);

            $this->syncQuestions($test, $validated['questions']);
            $this->syncResultRanges($test, $validated['result_ranges'] ?? []);

            return $test;
        });

        return $this->show($test)->setStatusCode(201);
    }

    /** Perbarui informasi tes psikotes dan/atau soal & opsi jawaban. */
    public function update(Request $request, PsikotesTest $test): JsonResponse
    {
        $validated = $this->validateTestPayload($request, false);

        DB::transaction(function () use ($test, $validated, $request) {
            $test->update([
                'judul' => $validated['judul'],
                'kategori' => $validated['kategori'],
                'format_tes' => $validated['format_tes'],
                'deskripsi' => $validated['deskripsi'],
                'durasi_menit' => $validated['durasi_menit'],
                'gratis_percobaan' => $validated['gratis_percobaan'],
                'token_cost' => $validated['token_cost'],
                'is_active' => $validated['is_active'],
            ]);

            if ($request->has('questions')) {
                $this->syncQuestions($test, $validated['questions']);
            }
            if ($request->has('result_ranges')) {
                $this->syncResultRanges($test, $validated['result_ranges'] ?? []);
            } elseif ($test->resultRanges()->count() === 0) {
                $this->syncResultRanges($test, []);
            }
        });

        return $this->show($test->fresh());
    }

    /** Aktifkan / nonaktifkan tes psikotes. */
    public function toggleStatus(PsikotesTest $test): JsonResponse
    {
        $test->update(['is_active' => ! $test->is_active]);

        return response()->json([
            'message' => 'Status tes berhasil diperbarui.',
            'data' => $this->formatTestSummary($test->loadCount(['questions', 'attempts', 'resultRanges'])),
        ]);
    }

    /** Hapus tes psikotes beserta soal & opsinya. */
    public function destroy(PsikotesTest $test): JsonResponse
    {
        $test->delete();

        return response()->json(['message' => 'Tes psikotes berhasil dihapus.']);
    }

    private function validateTestPayload(Request $request, bool $requireQuestions = true): array
    {
        $questionsRule = $requireQuestions ? ['required', 'array', 'min:1'] : ['sometimes', 'array', 'min:1'];

        $validated = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'format_tes' => ['nullable', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string'],
            'durasi_menit' => ['required', 'integer', 'min:1', 'max:600'],
            'gratis_percobaan' => ['required', 'integer', 'min:0', 'max:100'],
            'token_cost' => ['required', 'integer', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'questions' => $questionsRule,
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.pertanyaan' => ['required', 'string'],
            'questions.*.options' => ['required', 'array', 'min:2'],
            'questions.*.options.*.id' => ['nullable', 'integer'],
            'questions.*.options.*.teks' => ['required', 'string', 'max:500'],
            'questions.*.options.*.skor' => ['required', 'integer', 'min:0', 'max:100'],
            'result_ranges' => ['sometimes', 'array'],
            'result_ranges.*.min_skor' => ['required_with:result_ranges', 'integer'],
            'result_ranges.*.max_skor' => ['required_with:result_ranges', 'integer'],
            'result_ranges.*.kategori' => ['required_with:result_ranges', 'string', 'max:100'],
            'result_ranges.*.deskripsi' => ['nullable', 'string'],
        ], [
            'judul.required' => 'Judul tes wajib diisi.',
            'questions.required' => 'Minimal harus ada 1 soal psikotes.',
            'questions.min' => 'Minimal harus ada 1 soal psikotes.',
            'questions.*.pertanyaan.required' => 'Teks pertanyaan pada semua soal wajib diisi.',
            'questions.*.options.*.teks.required' => 'Semua pilihan jawaban wajib diisi.',
        ]);

        return [
            'judul' => trim($validated['judul']),
            'kategori' => trim((string) ($validated['kategori'] ?? 'Minat & Bakat')) ?: 'Minat & Bakat',
            'format_tes' => trim((string) ($validated['format_tes'] ?? 'Pilihan Ganda')) ?: 'Pilihan Ganda',
            'deskripsi' => $validated['deskripsi'] ?? '',
            'durasi_menit' => (int) $validated['durasi_menit'],
            'gratis_percobaan' => (int) $validated['gratis_percobaan'],
            'token_cost' => (int) $validated['token_cost'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'questions' => $validated['questions'] ?? [],
            'result_ranges' => $validated['result_ranges'] ?? [],
        ];
    }

    private function syncQuestions(PsikotesTest $test, array $questions): void
    {
        $keptQuestionIds = [];

        foreach ($questions as $index => $qData) {
            $qId = ! empty($qData['id']) ? (int) $qData['id'] : null;
            $question = $qId
                ? PsikotesQuestion::where('id', $qId)->where('test_id', $test->id)->first()
                : null;

            if ($question) {
                $question->update([
                    'pertanyaan' => trim((string) $qData['pertanyaan']),
                    'urutan' => $index + 1,
                ]);
            } else {
                $question = PsikotesQuestion::create([
                    'test_id' => $test->id,
                    'pertanyaan' => trim((string) $qData['pertanyaan']),
                    'urutan' => $index + 1,
                ]);
            }

            $keptQuestionIds[] = $question->id;
            $keptOptionIds = [];

            foreach ($qData['options'] as $optData) {
                $optId = ! empty($optData['id']) ? (int) $optData['id'] : null;
                $option = $optId
                    ? PsikotesOption::where('id', $optId)->where('question_id', $question->id)->first()
                    : null;

                if ($option) {
                    $option->update([
                        'teks' => trim((string) $optData['teks']),
                        'skor' => (int) $optData['skor'],
                    ]);
                } else {
                    $option = PsikotesOption::create([
                        'question_id' => $question->id,
                        'teks' => trim((string) $optData['teks']),
                        'skor' => (int) $optData['skor'],
                    ]);
                }

                $keptOptionIds[] = $option->id;
            }

            $question->options()->whereNotIn('id', $keptOptionIds)->delete();
        }

        $test->questions()->whereNotIn('id', $keptQuestionIds)->delete();
    }

    private function syncResultRanges(PsikotesTest $test, array $ranges): void
    {
        $test->resultRanges()->delete();

        if ($ranges === []) {
            $maxSkor = max(4, PsikotesService::computeMaxScore($test->id));
            $t1 = (int) ceil($maxSkor * 0.8);
            $t2 = (int) ceil($maxSkor * 0.65);
            $t3 = (int) ceil($maxSkor * 0.45);

            $ranges = [
                ['min_skor' => $t1, 'max_skor' => $maxSkor, 'kategori' => 'Sangat Siap', 'deskripsi' => 'Menunjukkan kesiapan kerja dan pemahaman yang sangat baik.'],
                ['min_skor' => $t2, 'max_skor' => max($t2, $t1 - 1), 'kategori' => 'Siap', 'deskripsi' => 'Menunjukkan kesiapan kerja yang baik sesuai standar industri.'],
                ['min_skor' => $t3, 'max_skor' => max($t3, $t2 - 1), 'kategori' => 'Cukup Siap', 'deskripsi' => 'Cukup baik namun masih dapat ditingkatkan melalui latihan.'],
                ['min_skor' => 0, 'max_skor' => max(0, $t3 - 1), 'kategori' => 'Perlu Pembinaan', 'deskripsi' => 'Disarankan mengikuti pendampingan dan latihan lanjutan.'],
            ];
        }

        foreach ($ranges as $r) {
            PsikotesResultRange::create([
                'test_id' => $test->id,
                'min_skor' => (int) $r['min_skor'],
                'max_skor' => (int) $r['max_skor'],
                'kategori' => trim((string) $r['kategori']),
                'deskripsi' => $r['deskripsi'] ?? null,
            ]);
        }
    }

    private function formatTestSummary(PsikotesTest $t): array
    {
        $questionsCount = (int) ($t->questions_count ?? $t->questions()->count());
        $rangesCount = (int) ($t->result_ranges_count ?? $t->resultRanges()->count());
        $attemptsCount = (int) ($t->attempts_count ?? $t->attempts()->count());

        return [
            'id' => $t->id,
            'judul' => $t->judul,
            'kategori' => $t->kategori ?: 'Minat & Bakat',
            'format_tes' => $t->format_tes ?: 'Pilihan Ganda',
            'deskripsi' => $t->deskripsi ?? '',
            'durasi_menit' => (int) $t->durasi_menit,
            'gratis_percobaan' => (int) $t->gratis_percobaan,
            'token_cost' => (int) $t->token_cost,
            'is_active' => (bool) $t->is_active,
            'jumlah_soal' => $questionsCount,
            'rentang_skoring' => $rangesCount,
            'jumlah_percobaan' => $attemptsCount,
        ];
    }

    private function formatAttemptRow(PsikotesAttempt $a): array
    {
        $role = $a->user?->role?->value ?? 'siswa';
        $durasiMenit = ($a->started_at && $a->finished_at)
            ? max(1, (int) $a->started_at->diffInMinutes($a->finished_at))
            : null;

        return [
            'id' => $a->id,
            'nama' => $a->user?->name ?? 'Pengguna',
            'email' => $a->user?->email ?? '-',
            'tipe' => ucfirst($role),
            'tes_judul' => $a->test?->judul ?? 'Tes Psikotes',
            'percobaan' => (int) $a->attempt_ke,
            'total_percobaan' => (int) ($a->test?->gratis_percobaan ?? 1),
            'status' => match ($a->status) {
                'selesai' => 'Selesai',
                'kedaluwarsa' => 'Kedaluwarsa',
                default => 'Berjalan',
            },
            'skor' => $a->total_skor,
            'max_skor' => max(1, PsikotesService::computeMaxScore($a->test_id)),
            'hasil' => $a->hasil,
            'durasi_pengerjaan' => $durasiMenit !== null ? "{$durasiMenit} Menit" : '-',
            'mulai' => $a->started_at?->locale('id')->translatedFormat('d M Y, H:i') . ' WIB',
            'selesai' => $a->finished_at ? $a->finished_at->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : '-',
        ];
    }
}

