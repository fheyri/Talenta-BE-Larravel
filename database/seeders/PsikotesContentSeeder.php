<?php

namespace Database\Seeders;

use App\Models\PsikotesOption;
use App\Models\PsikotesQuestion;
use App\Models\PsikotesResultRange;
use App\Models\PsikotesTest;
use Illuminate\Database\Seeder;

class PsikotesContentSeeder extends Seeder
{
    public function run(): void
    {
        $tests = [
            [
                'match' => ['judul' => 'Matdas'],
                'defaults' => [
                    'kategori' => 'Logika & Numerik',
                    'format_tes' => 'Pilihan Ganda',
                    'deskripsi' => 'Simulasi hitung cepat dan penalaran kuantitatif sebelum seleksi kerja.',
                    'durasi_menit' => 15,
                    'gratis_percobaan' => 1,
                    'token_cost' => 1,
                    'is_active' => true,
                ],
                'questions' => [
                    [
                        'pertanyaan' => 'Jika sebuah mesin produksi mencetak 240 unit dalam 3 jam, berapa unit yang dicetak dalam 5 jam pada kecepatan yang sama?',
                        'options' => [
                            ['teks' => '400 unit', 'skor' => 4],
                            ['teks' => '360 unit', 'skor' => 2],
                            ['teks' => '320 unit', 'skor' => 1],
                            ['teks' => '480 unit', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Kelanjutan deret angka 4, 9, 16, 25, 36, ... adalah:',
                        'options' => [
                            ['teks' => '49', 'skor' => 4],
                            ['teks' => '45', 'skor' => 1],
                            ['teks' => '48', 'skor' => 2],
                            ['teks' => '42', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Harga komponen Rp 250.000 mendapat diskon 20%. Berapa harga yang harus dibayar?',
                        'options' => [
                            ['teks' => 'Rp 200.000', 'skor' => 4],
                            ['teks' => 'Rp 210.000', 'skor' => 2],
                            ['teks' => 'Rp 180.000', 'skor' => 1],
                            ['teks' => 'Rp 225.000', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Semua teknisi jaringan memahami IP addressing. Budi adalah teknisi jaringan. Kesimpulan yang tepat adalah:',
                        'options' => [
                            ['teks' => 'Budi memahami IP addressing', 'skor' => 4],
                            ['teks' => 'Budi hanya bekerja di laboratorium', 'skor' => 1],
                            ['teks' => 'Semua pemilik komputer adalah teknisi', 'skor' => 0],
                            ['teks' => 'Tidak dapat disimpulkan', 'skor' => 1],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Sebuah proyek dikerjakan 6 siswa selesai dalam 12 hari. Jika dikerjakan 9 siswa dengan kecepatan sama, selesai dalam:',
                        'options' => [
                            ['teks' => '8 hari', 'skor' => 4],
                            ['teks' => '9 hari', 'skor' => 2],
                            ['teks' => '10 hari', 'skor' => 1],
                            ['teks' => '18 hari', 'skor' => 0],
                        ],
                    ],
                ],
                'ranges' => [
                    ['min_skor' => 16, 'max_skor' => 20, 'kategori' => 'Logika & Numerik Sangat Unggul', 'deskripsi' => 'Kemampuan analisis kuantitatif dan ketelitian hitung sangat siap untuk tes teknis industri.'],
                    ['min_skor' => 11, 'max_skor' => 15, 'kategori' => 'Logika & Numerik Baik', 'deskripsi' => 'Pemahaman numerik dan penalaran logis cukup kuat untuk mayoritas posisi kerja.'],
                    ['min_skor' => 6, 'max_skor' => 10, 'kategori' => 'Cukup Baik', 'deskripsi' => 'Perlu latihan tambahan pada kecepatan berhitung dan soal cerita.'],
                    ['min_skor' => 0, 'max_skor' => 5, 'kategori' => 'Perlu Pembinaan', 'deskripsi' => 'Disarankan mengulang latihan dasar aritmetika dan logika.'],
                ],
            ],
            [
                'match' => ['judul' => 'Kraepelin'],
                'defaults' => [
                    'kategori' => 'Ketahanan Kerja',
                    'format_tes' => 'Pilihan Ganda',
                    'deskripsi' => 'Jumlahkan dua angka berdekatan secara cepat dan konsisten untuk mengukur fokus dan ketahanan kerja.',
                    'durasi_menit' => 15,
                    'gratis_percobaan' => 1,
                    'token_cost' => 1,
                    'is_active' => true,
                ],
                'questions' => [
                    [
                        'pertanyaan' => 'Hitung digit satuan penjumlahan: 8 + 7 = ...',
                        'options' => [
                            ['teks' => '5', 'skor' => 4],
                            ['teks' => '6', 'skor' => 1],
                            ['teks' => '4', 'skor' => 1],
                            ['teks' => '3', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Hitung digit satuan penjumlahan: 9 + 6 = ...',
                        'options' => [
                            ['teks' => '5', 'skor' => 4],
                            ['teks' => '3', 'skor' => 1],
                            ['teks' => '4', 'skor' => 1],
                            ['teks' => '7', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Saat menghadapi target kerja berulang dengan batas waktu ketat, langkah paling efektif adalah:',
                        'options' => [
                            ['teks' => 'Menjaga ritme stabil dan mengecek hasil secara berkala', 'skor' => 4],
                            ['teks' => 'Mengerjakan secepat mungkin tanpa memeriksa ulang', 'skor' => 2],
                            ['teks' => 'Menunda pekerjaan sulit hingga akhir waktu', 'skor' => 1],
                            ['teks' => 'Sering berpindah tugas sebelum satu tugas selesai', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Hitung digit satuan penjumlahan beruntun (7 + 8) lalu hasilnya ditambah 6: ...',
                        'options' => [
                            ['teks' => '1', 'skor' => 4],
                            ['teks' => '2', 'skor' => 1],
                            ['teks' => '5', 'skor' => 1],
                            ['teks' => '9', 'skor' => 0],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Jika terjadi satu kekeliruan input di kolom tengah saat tes berpacu waktu, sikap terbaik adalah:',
                        'options' => [
                            ['teks' => 'Tetap tenang dan langsung lanjut menjaga konsistensi', 'skor' => 4],
                            ['teks' => 'Berhenti lama untuk mengulang dari awal', 'skor' => 1],
                            ['teks' => 'Memperbaiki seperlunya sambil menjaga fokus', 'skor' => 3],
                            ['teks' => 'Panik dan melewati kolom berikutnya', 'skor' => 0],
                        ],
                    ],
                ],
                'ranges' => [
                    ['min_skor' => 16, 'max_skor' => 20, 'kategori' => 'Ketelitian Sangat Baik (A)', 'deskripsi' => 'Konsistensi kerja stabil, akurat, dan tahan terhadap tekanan ritme cepat.'],
                    ['min_skor' => 11, 'max_skor' => 15, 'kategori' => 'Ketelitian Baik (B)', 'deskripsi' => 'Daya tahan kerja dan akurasi baik untuk tugas operasional maupun administrasi.'],
                    ['min_skor' => 6, 'max_skor' => 10, 'kategori' => 'Ketelitian Cukup (C)', 'deskripsi' => 'Ritme kerja cukup baik namun perlu melatih fokus jangka panjang.'],
                    ['min_skor' => 0, 'max_skor' => 5, 'kategori' => 'Perlu Latihan Fokus', 'deskripsi' => 'Latih konsentrasi bertahap agar kecepatan dan ketelitian meningkat.'],
                ],
            ],
            [
                'match' => ['judul' => 'Tes Minat Karier ( Holland RIASEC )'],
                'defaults' => [
                    'kategori' => 'Minat & Bakat',
                    'format_tes' => 'Pilihan Ganda',
                    'deskripsi' => 'Memetakan kecenderungan minat kerja dan lingkungan karier yang paling selaras dengan potensi diri.',
                    'durasi_menit' => 25,
                    'gratis_percobaan' => 2,
                    'token_cost' => 2,
                    'is_active' => true,
                ],
                'questions' => [
                    [
                        'pertanyaan' => 'Saat mengerjakan proyek kelompok di sekolah atau PKL, peran apa yang paling membuatmu bersemangat?',
                        'options' => [
                            ['teks' => 'Merancang solusi teknis, kode, atau sistem kerja terstruktur', 'skor' => 4],
                            ['teks' => 'Mendesain tampilan visual, antarmuka, dan materi kreatif', 'skor' => 3],
                            ['teks' => 'Berkoordinasi dengan tim dan membimbing rekan lain', 'skor' => 2],
                            ['teks' => 'Mencatat jadwal, dokumen, dan merapikan administrasi', 'skor' => 1],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Bagaimana kamu menghadapi tugas baru dengan teknologi yang belum pernah kamu pakai sebelumnya?',
                        'options' => [
                            ['teks' => 'Langsung membaca dokumentasi resmi dan mencoba prototipe kecil', 'skor' => 4],
                            ['teks' => 'Berdiskusi dengan mentor atau alumni yang sudah berpengalaman', 'skor' => 3],
                            ['teks' => 'Mengikuti template yang sudah ada agar lebih aman', 'skor' => 2],
                            ['teks' => 'Menunggu instruksi rinci langkah demi langkah', 'skor' => 1],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Lingkungan kerja seperti apa yang menurutmu paling mendukung produktivitasmu?',
                        'options' => [
                            ['teks' => 'Kolaboratif, terbuka terhadap ide baru, dan berbasis problem solving', 'skor' => 4],
                            ['teks' => 'Terstruktur jelas dengan SOP dan target harian terukur', 'skor' => 3],
                            ['teks' => 'Fleksibel dengan ruang eksplorasi desain dan inovasi', 'skor' => 3],
                            ['teks' => 'Mandiri dan minim interaksi rapat rutin', 'skor' => 2],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Ketika ada dua deadline pekerjaan bersamaan saat magang, langkah pertamamu adalah:',
                        'options' => [
                            ['teks' => 'Menilai tingkat urgensi dan menyepakati prioritas dengan pembimbing', 'skor' => 4],
                            ['teks' => 'Membuat daftar tugas kecil dan menyelesaikan satu per satu', 'skor' => 3],
                            ['teks' => 'Mengerjakan yang paling cepat selesai lebih dahulu', 'skor' => 2],
                            ['teks' => 'Mengerjakan seadanya agar keduanya terkumpul', 'skor' => 1],
                        ],
                    ],
                    [
                        'pertanyaan' => 'Aktivitas mana yang paling ingin kamu kembangkan sebagai karier setelah lulus SMK?',
                        'options' => [
                            ['teks' => 'Membangun perangkat lunak, jaringan, atau sistem digital', 'skor' => 4],
                            ['teks' => 'Mengelola produk digital, desain UI/UX, atau konten kreatif', 'skor' => 3],
                            ['teks' => 'Mengembangkan usaha mandiri atau menjadi pemimpin tim', 'skor' => 3],
                            ['teks' => 'Menangani operasional kantor dan layanan pelanggan', 'skor' => 2],
                        ],
                    ],
                ],
                'ranges' => [
                    ['min_skor' => 17, 'max_skor' => 20, 'kategori' => 'Investigatif - Realistik (Sangat Siap)', 'deskripsi' => 'Profil minat sangat cocok di bidang rekayasa sistem, IT, dan pemecahan masalah teknis.'],
                    ['min_skor' => 12, 'max_skor' => 16, 'kategori' => 'Adaptif - Profesional (Siap)', 'deskripsi' => 'Memiliki keseimbangan minat teknis, kolaborasi tim, dan kesiapan kerja industri.'],
                    ['min_skor' => 7, 'max_skor' => 11, 'kategori' => 'Cukup Siap', 'deskripsi' => 'Cocok di peran pendukung operasional sambil terus mengeksplorasi minat utama.'],
                    ['min_skor' => 0, 'max_skor' => 6, 'kategori' => 'Eksplorasi Awal', 'deskripsi' => 'Disarankan mengikuti sesi mentoring dengan alumni untuk memetakan minat karier.'],
                ],
            ],
        ];

        foreach ($tests as $spec) {
            $test = PsikotesTest::firstOrCreate($spec['match'], $spec['defaults']);

            // Isi metadata kategori/format bila masih kosong
            $updates = [];
            if (empty($test->kategori)) {
                $updates['kategori'] = $spec['defaults']['kategori'];
            }
            if (empty($test->format_tes)) {
                $updates['format_tes'] = $spec['defaults']['format_tes'];
            }
            if ($updates !== []) {
                $test->update($updates);
            }

            if ($test->questions()->count() === 0) {
                foreach ($spec['questions'] as $index => $qData) {
                    $question = PsikotesQuestion::create([
                        'test_id' => $test->id,
                        'pertanyaan' => $qData['pertanyaan'],
                        'urutan' => $index + 1,
                    ]);
                    foreach ($qData['options'] as $opt) {
                        PsikotesOption::create([
                            'question_id' => $question->id,
                            'teks' => $opt['teks'],
                            'skor' => $opt['skor'],
                        ]);
                    }
                }
            }

            if ($test->resultRanges()->count() === 0) {
                foreach ($spec['ranges'] as $range) {
                    PsikotesResultRange::create([
                        'test_id' => $test->id,
                        'min_skor' => $range['min_skor'],
                        'max_skor' => $range['max_skor'],
                        'kategori' => $range['kategori'],
                        'deskripsi' => $range['deskripsi'],
                    ]);
                }
            }
        }
    }
}

