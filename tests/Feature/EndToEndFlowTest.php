<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\PsikotesTest;
use App\Models\TokenPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EndToEndFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Role $role, string $email, int $tokens = 0): User
    {
        return User::create([
            'name' => ucfirst($role->value) . ' Tester',
            'email' => $email,
            'password' => 'password123',
            'role' => $role,
            'is_active' => true,
            'is_profile_complete' => true,
            'token_balance' => $tokens,
        ]);
    }

    public function test_admin_creating_job_creates_db_notifications_and_student_view_tracks_history(): void
    {
        $siswa = $this->makeUser(Role::Siswa, 'siswa.notif@talenta.test');
        $alumni = $this->makeUser(Role::Alumni, 'alumni.notif@talenta.test');

        $createRes = $this->postJson('/api/v1/jobs', [
            'posisi' => 'Mobile Flutter Intern',
            'perusahaan' => 'PT Nusantara Tech',
            'kategori' => 'Teknologi Informasi & Software',
            'jenis' => 'Internship / PKL',
            'lokasi' => 'Bogor',
            'kuota' => '5',
            'uangSaku' => 'Rp 1.500.000 / Bulan',
            'tanggungJawab' => 'Membangun fitur Flutter dan integrasi REST API.',
            'persyaratan' => 'Menguasai Dart dasar.',
            'skills' => ['Flutter', 'Dart', 'REST API'],
            'deadline' => now()->addDays(30)->format('Y-m-d'),
            'pesan_notifikasi' => 'Lowongan Flutter baru sudah dibuka!',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.judul', 'Mobile Flutter Intern')
            ->assertJsonPath('data.kuota', 5)
            ->assertJsonPath('data.gaji', 'Rp 1.500.000 / Bulan');

        $jobId = (int) $createRes->json('data.id');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $siswa->id,
            'tipe' => 'lowongan',
            'isi' => 'Lowongan Flutter baru sudah dibuka!',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $alumni->id,
            'tipe' => 'lowongan',
        ]);

        // Siswa login: menerima notifikasi, melihat detail (menyimpan job_histories.viewed_at), bookmark
        Sanctum::actingAs($siswa);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.job_id', $jobId)
            ->assertJsonPath('data.0.message', 'Lowongan Flutter baru sudah dibuka!')
            ->assertJsonPath('data.0.is_read', false);

        $this->postJson('/api/v1/notifications/read')->assertOk();

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.is_read', true);

        $this->getJson("/api/v1/jobs/{$jobId}")
            ->assertOk()
            ->assertJsonPath('data.judul', 'Mobile Flutter Intern')
            ->assertJsonPath('data.tanggung_jawab', 'Membangun fitur Flutter dan integrasi REST API.');

        $this->assertDatabaseHas('job_histories', [
            'user_id' => $siswa->id,
            'job_id' => $jobId,
            'aksi' => 'view',
        ]);

        $this->getJson('/api/v1/jobs-history')
            ->assertOk()
            ->assertJsonPath('data.0.id', $jobId);

        $this->postJson("/api/v1/jobs/{$jobId}/bookmark")
            ->assertOk()
            ->assertJsonPath('is_bookmarked', true);

        $this->getJson('/api/v1/bookmarks')
            ->assertOk()
            ->assertJsonPath('data.0.id', $jobId);

        // Admin arsipkan lowongan -> hilang dari feed siswa, masih terlihat di admin status=semua
        $this->patchJson("/api/v1/jobs/{$jobId}/status", ['status' => 'expired'])
            ->assertOk()
            ->assertJsonPath('data.status', 'expired');

        $this->getJson('/api/v1/jobs')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/jobs?status=semua')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_psikotes_creation_syncs_to_mobile_exam_scoring_and_history(): void
    {
        $siswa = $this->makeUser(Role::Siswa, 'siswa.psikotes@talenta.test', 2);

        $createRes = $this->postJson('/api/v1/admin/psikotes', [
            'judul' => 'Tes Logika Sistem Web ke Mobile',
            'kategori' => 'Logika & Numerik',
            'deskripsi' => 'Dibuat oleh admin web untuk dikerjakan di aplikasi mobile.',
            'durasi_menit' => 30,
            'gratis_percobaan' => 1,
            'token_cost' => 1,
            'is_active' => true,
            'questions' => [
                [
                    'pertanyaan' => 'Soal 1: Apa output 2 + 2 * 3?',
                    'options' => [
                        ['teks' => '8', 'skor' => 4],
                        ['teks' => '12', 'skor' => 1],
                        ['teks' => '6', 'skor' => 0],
                        ['teks' => '10', 'skor' => 0],
                    ],
                ],
                [
                    'pertanyaan' => 'Soal 2: Mana pendekatan kerja terbaik?',
                    'options' => [
                        ['teks' => 'Terstruktur & teruji', 'skor' => 4],
                        ['teks' => 'Asal jalan', 'skor' => 1],
                        ['teks' => 'Menunggu terus', 'skor' => 0],
                        ['teks' => 'Tidak dokumentasi', 'skor' => 0],
                    ],
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.judul', 'Tes Logika Sistem Web ke Mobile')
            ->assertJsonPath('data.jumlah_soal', 2);

        $testId = (int) $createRes->json('data.id');

        Sanctum::actingAs($siswa);

        $this->getJson('/api/v1/psikotes')
            ->assertOk()
            ->assertJsonPath('data.0.id', $testId)
            ->assertJsonPath('data.0.jumlah_soal', 2)
            ->assertJsonPath('data.0.sisa_gratis', 1);

        $startRes = $this->postJson("/api/v1/psikotes/{$testId}/start")
            ->assertOk()
            ->assertJsonPath('token_used', 0)
            ->assertJsonCount(2, 'questions');

        $questions = $startRes->json('questions');
        // Pastikan skor opsi tidak bocor ke client saat sesi berjalan
        $this->assertArrayNotHasKey('skor', $questions[0]['options'][0]);

        $attemptId = (int) $startRes->json('id');

        foreach ($questions as $q) {
            $this->postJson("/api/v1/psikotes/attempts/{$attemptId}/answer", [
                'question_id' => $q['id'],
                'option_id' => $q['options'][0]['id'],
            ])->assertOk();
        }

        $submitRes = $this->postJson("/api/v1/psikotes/attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'selesai')
            ->assertJsonPath('total_skor', 8)
            ->assertJsonPath('max_skor', 8)
            ->assertJsonCount(2, 'pembahasan');

        $this->assertNotEmpty($submitRes->json('hasil'));

        $this->getJson('/api/v1/psikotes/history')
            ->assertOk()
            ->assertJsonPath('data.0.id', $attemptId)
            ->assertJsonPath('data.0.total_skor', 8);

        $this->getJson('/api/v1/admin/psikotes')
            ->assertOk()
            ->assertJsonPath('riwayat.0.id', $attemptId)
            ->assertJsonPath('riwayat.0.skor', 8);
    }

    public function test_starting_psikotes_without_questions_fails_without_deducting_tokens(): void
    {
        $siswa = $this->makeUser(Role::Siswa, 'siswa.kosong@talenta.test', 5);
        $test = PsikotesTest::create([
            'judul' => 'Tes Tanpa Soal',
            'durasi_menit' => 15,
            'gratis_percobaan' => 0,
            'token_cost' => 2,
            'is_active' => true,
        ]);

        Sanctum::actingAs($siswa);

        $this->postJson("/api/v1/psikotes/{$test->id}/start")
            ->assertStatus(422);

        $this->assertSame(5, $siswa->fresh()->token_balance);
    }

    public function test_token_sandbox_purchase_and_confirmation_credit_balance_in_db(): void
    {
        $siswa = $this->makeUser(Role::Siswa, 'siswa.token@talenta.test', 1);
        $package = TokenPackage::create([
            'nama' => '5 Token',
            'jumlah_token' => 5,
            'harga' => 20000,
            'is_active' => true,
        ]);

        Sanctum::actingAs($siswa);

        $purchaseRes = $this->postJson('/api/v1/tokens/purchase', [
            'package_id' => $package->id,
        ])->assertStatus(201)
            ->assertJsonPath('jumlah_token', 5)
            ->assertJsonPath('payment_mode', 'sandbox');

        $orderId = (string) $purchaseRes->json('order_id');

        $this->postJson("/api/v1/tokens/purchases/{$orderId}/confirm", [
            'payment_type' => 'qris',
        ])->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('token_balance', 6);

        $this->assertSame(6, $siswa->fresh()->token_balance);
        $this->assertDatabaseHas('payments', ['order_id' => $orderId, 'status' => 'paid']);
        $this->assertDatabaseHas('token_transactions', [
            'user_id' => $siswa->id,
            'tipe' => 'purchase',
            'jumlah' => 5,
            'saldo_setelah' => 6,
        ]);
    }

    public function test_company_pic_fields_persist_and_admin_overview_returns_real_counts(): void
    {
        $siswa = $this->makeUser(Role::Siswa, 'siswa.overview@talenta.test');

        $compRes = $this->postJson('/api/v1/companies', [
            'nama' => 'PT Mitra Baru',
            'industri' => 'Teknologi Informasi',
            'lokasi' => 'Bogor',
            'alamat' => 'Jl. Pajajaran No. 1',
            'pic_nama' => 'Ibu Sari',
            'pic_jabatan' => 'HR Lead',
            'pic_telepon' => '08123456789',
        ])->assertStatus(201)
            ->assertJsonPath('data.pic_nama', 'Ibu Sari')
            ->assertJsonPath('data.alamat', 'Jl. Pajajaran No. 1');

        $compId = (int) $compRes->json('data.id');
        JobListing::create([
            'company_id' => $compId,
            'judul' => 'QA Engineer',
            'status' => 'aktif',
        ]);

        $this->getJson("/api/v1/companies/{$compId}")
            ->assertOk()
            ->assertJsonPath('data.pic_nama', 'Ibu Sari')
            ->assertJsonCount(1, 'data.jobs')
            ->assertJsonPath('data.jobs.0.nama_perusahaan', 'PT Mitra Baru');

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.total_perusahaan', 1)
            ->assertJsonPath('data.stats.total_lowongan', 1)
            ->assertJsonPath('data.stats.total_siswa', 1);

        Sanctum::actingAs($siswa);

        $this->postJson('/api/v1/profile/skills', ['nama' => 'Laravel'])
            ->assertStatus(201)
            ->assertJsonPath('data.nama', 'Laravel');

        $this->getJson('/api/v1/profile/details')
            ->assertOk()
            ->assertJsonPath('data.skills.0.nama', 'Laravel');
    }
}

