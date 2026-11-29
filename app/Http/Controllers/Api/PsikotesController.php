<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PsikotesAnswer;
use App\Models\PsikotesAttempt;
use App\Models\PsikotesQuestion;
use App\Models\PsikotesResultRange;
use App\Models\PsikotesTest;
use App\Services\PsikotesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PsikotesController extends Controller
{
    public function __construct(private PsikotesService $service)
    {
    }

    /** Daftar tes aktif + jumlah soal + sisa percobaan gratis + biaya token. */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $tests = PsikotesTest::where('is_active', true)
            ->withCount([
                'questions',
                'attempts as percobaan_user' => fn ($q) => $q->where('user_id', $userId),
            ])
            ->orderBy('id')
            ->get()
            ->map(function (PsikotesTest $t) {
                $sisaGratis = max(0, (int) $t->gratis_percobaan - (int) $t->percobaan_user);
                $maxSkor = PsikotesService::computeMaxScore($t->id);

                return [
                    'id' => $t->id,
                    'judul' => $t->judul,
                    'kategori' => $t->kategori ?: 'Minat & Bakat',
                    'format_tes' => $t->format_tes ?: 'Pilihan Ganda',
                    'deskripsi' => $t->deskripsi,
                    'durasi_menit' => (int) $t->durasi_menit,
                    'durasi' => $t->durasi_menit . ' Menit',
                    'jumlah_soal' => (int) $t->questions_count,
                    'gratis_percobaan' => (int) $t->gratis_percobaan,
                    'percobaan_user' => (int) $t->percobaan_user,
                    'sisa_gratis' => $sisaGratis,
                    'token_cost' => (int) $t->token_cost,
                    'total_skor_maks' => $maxSkor,
                ];
            });

        return response()->json(['data' => $tests]);
    }

    public function start(Request $request, PsikotesTest $test): JsonResponse
    {
        $attempt = $this->service->start($request->user(), $test);

        return response()->json($this->attemptPayload($attempt, true));
    }

    public function show(Request $request, PsikotesAttempt $attempt): JsonResponse
    {
        $this->ensureOwner($request, $attempt);

        return response()->json($this->attemptPayload($attempt, $attempt->status === 'berjalan'));
    }

    public function answer(Request $request, PsikotesAttempt $attempt): JsonResponse
    {
        $this->ensureOwner($request, $attempt);

        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'option_id' => ['required', 'integer'],
        ]);

        $this->service->answer($attempt, (int) $data['question_id'], (int) $data['option_id']);

        return response()->json(['ok' => true]);
    }

    public function submit(Request $request, PsikotesAttempt $attempt): JsonResponse
    {
        $this->ensureOwner($request, $attempt);

        $attempt = $this->service->submit($attempt);

        return response()->json($this->attemptPayload($attempt, false));
    }

    public function history(Request $request): JsonResponse
    {
        $rows = PsikotesAttempt::where('user_id', $request->user()->id)
            ->with('test:id,judul,kategori,durasi_menit')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (PsikotesAttempt $a) {
                $maxSkor = PsikotesService::computeMaxScore($a->test_id);

                return [
                    'id' => $a->id,
                    'test_id' => $a->test_id,
                    'tes' => $a->test?->judul ?? 'Tes Psikotes',
                    'kategori' => $a->test?->kategori ?? 'Minat & Bakat',
                    'durasi_menit' => (int) ($a->test?->durasi_menit ?? 15),
                    'attempt_ke' => (int) $a->attempt_ke,
                    'token_used' => (int) $a->token_used,
                    'status' => $a->status,
                    'total_skor' => $a->total_skor,
                    'max_skor' => $maxSkor > 0 ? $maxSkor : 100,
                    'hasil' => $a->hasil,
                    'started_at' => $a->started_at?->toIso8601String(),
                    'finished_at' => $a->finished_at?->toIso8601String(),
                ];
            });

        return response()->json(['data' => $rows]);
    }

    private function ensureOwner(Request $request, PsikotesAttempt $attempt): void
    {
        abort_unless($attempt->user_id === $request->user()->id, 403, 'Ini bukan sesi tesmu.');
    }

    private function attemptPayload(PsikotesAttempt $attempt, bool $withQuestions): array
    {
        $attempt->loadMissing(['test:id,judul,kategori,durasi_menit', 'user:id,token_balance']);
        $running = $attempt->status === 'berjalan';
        $maxSkor = PsikotesService::computeMaxScore($attempt->test_id);

        $rangeDescription = null;
        if (! $running && $attempt->total_skor !== null) {
            $range = PsikotesResultRange::where('test_id', $attempt->test_id)
                ->where('min_skor', '<=', $attempt->total_skor)
                ->where('max_skor', '>=', $attempt->total_skor)
                ->first();
            $rangeDescription = $range?->deskripsi;
        }

        $data = [
            'id' => $attempt->id,
            'test_id' => $attempt->test_id,
            'test_judul' => $attempt->test?->judul,
            'test_kategori' => $attempt->test?->kategori ?? 'Minat & Bakat',
            'attempt_ke' => (int) $attempt->attempt_ke,
            'token_used' => (int) $attempt->token_used,
            'token_balance' => (int) ($attempt->user?->token_balance ?? 0),
            'status' => $attempt->status,
            'started_at' => $attempt->started_at?->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'finished_at' => $attempt->finished_at?->toIso8601String(),
            'sisa_detik' => $running && $attempt->expires_at !== null
                ? max(0, $attempt->expires_at->getTimestamp() - now()->getTimestamp())
                : 0,
            'total_skor' => $attempt->total_skor,
            'max_skor' => $maxSkor > 0 ? $maxSkor : 100,
            'hasil' => $attempt->hasil,
            'result_description' => $rangeDescription,
        ];

        $savedAnswers = PsikotesAnswer::where('attempt_id', $attempt->id)
            ->pluck('option_id', 'question_id');

        if ($withQuestions) {
            // Skor opsi TIDAK dikirim saat sesi masih berjalan
            $data['questions'] = PsikotesQuestion::where('test_id', $attempt->test_id)
                ->orderBy('urutan')
                ->with('options:id,question_id,teks')
                ->get(['id', 'test_id', 'pertanyaan', 'urutan'])
                ->map(fn ($q) => [
                    'id' => $q->id,
                    'pertanyaan' => $q->pertanyaan,
                    'urutan' => (int) $q->urutan,
                    'options' => $q->options->map(fn ($o) => [
                        'id' => $o->id,
                        'teks' => $o->teks,
                    ])->values(),
                ])->values();

            $data['jawaban_tersimpan'] = $savedAnswers;
        } else {
            // Setelah submit, kirim ringkasan jawaban & skor tiap soal untuk halaman pembahasan
            $questions = PsikotesQuestion::where('test_id', $attempt->test_id)
                ->orderBy('urutan')
                ->with('options:id,question_id,teks,skor')
                ->get(['id', 'test_id', 'pertanyaan', 'urutan']);

            $data['pembahasan'] = $questions->map(function (PsikotesQuestion $q) use ($savedAnswers) {
                $chosenOptionId = $savedAnswers->get($q->id);
                $chosen = $chosenOptionId ? $q->options->firstWhere('id', (int) $chosenOptionId) : null;
                $best = $q->options->sortByDesc('skor')->first();

                return [
                    'question_id' => $q->id,
                    'urutan' => (int) $q->urutan,
                    'pertanyaan' => $q->pertanyaan,
                    'jawaban_user' => $chosen?->teks,
                    'skor_user' => (int) ($chosen?->skor ?? 0),
                    'opsi_terbaik' => $best?->teks,
                    'skor_maks' => (int) ($best?->skor ?? 0),
                ];
            })->values();
        }

        return $data;
    }
}
