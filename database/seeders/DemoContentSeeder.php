<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\JobListing;
use App\Models\PsikotesTest;
use App\Models\SiswaProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $demoUser = User::firstOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'El Razqa Chaeruzzaman',
                'password' => Hash::make('admin123'),
                'role' => 'siswa',
                'token_balance' => 3,
                'is_active' => true,
                'is_profile_complete' => true,
            ]
        );

        SiswaProfile::firstOrCreate(
            ['user_id' => $demoUser->id],
            [
                'nis' => '20241001',
                'kelas' => 'XIII',
                'jurusan' => 'SIJA (Sistem Informasi Jaringan dan Aplikasi)',
                'sekolah' => 'SMK Negeri 1 Cibinong',
                'no_hp' => '081234567890',
                'bio' => 'Siswa jurusan SIJA yang antusias di bidang UI/UX Design & Mobile Development.',
            ]
        );

        $bca = Company::firstOrCreate(
            ['nama' => 'Bank Central Asia ( BCA )'],
            [
                'industri' => 'Perbankan & Finansial',
                'lokasi' => 'Jakarta Pusat, DKI Jakarta',
                'website' => 'https://www.bca.co.id',
                'source' => 'Verified Partner',
            ]
        );

        $solu = Company::firstOrCreate(
            ['nama' => 'PT Solu Filantropi'],
            [
                'industri' => 'Teknologi & Filantropi Digital',
                'lokasi' => 'Jakarta Selatan, DKI Jakarta',
                'website' => 'https://solu.co.id',
                'source' => 'Verified Partner',
            ]
        );

        $telkom = Company::firstOrCreate(
            ['nama' => 'PT Telkom Indonesia'],
            [
                'industri' => 'Telekomunikasi & Digital',
                'lokasi' => 'Bandung & Jakarta',
                'website' => 'https://www.telkom.co.id',
                'source' => 'Verified Partner',
            ]
        );

        JobListing::firstOrCreate(
            [
                'company_id' => $bca->id,
                'judul' => 'UIUX Designer',
            ],
            [
                'deskripsi' => 'Merancang antarmuka pengguna aplikasi mobile banking dan ekosistem digital BCA.',
                'kualifikasi' => 'Menguasai Figma, Prototyping, Design System, dan riset pengguna.',
                'lokasi' => 'Jakarta Pusat, DKI Jakarta',
                'tipe' => 'magang',
                'kategori' => 'UIUX Designer',
                'deadline' => '2027-12-31',
                'status' => 'aktif',
            ]
        );

        JobListing::create([
            'company_id' => $telkom->id,
            'judul' => 'Frontend Developer',
            'deskripsi' => 'Membangun aplikasi mobile dan web skala nasional di ekosistem Telkom Digital.',
            'kualifikasi' => 'Menguasai Flutter, React, dan integrasi API modern.',
            'lokasi' => 'Bandung & Jakarta',
            'tipe' => 'magang',
            'kategori' => 'Frontend Dev',
                'deadline' => '2027-12-31',
            'status' => 'aktif',
        ]);

        JobListing::create([
            'company_id' => $solu->id,
            'judul' => 'Backend Engineer',
            'deskripsi' => 'Merancang arsitektur REST API dan microservices platform filantropi digital.',
            'kualifikasi' => 'Menguasai Laravel, PostgreSQL/MySQL, dan Docker.',
            'lokasi' => 'Jakarta Selatan, DKI Jakarta',
            'tipe' => 'magang',
            'kategori' => 'Backend Dev',
                'deadline' => '2027-12-31',
            'status' => 'aktif',
        ]);

        JobListing::create([
            'company_id' => $solu->id,
            'judul' => 'Front-End Developer ( Internship )',
            'deskripsi' => 'Mengembangkan antarmuka web dan aplikasi interaktif menggunakan Laravel, Next.js, dan Figma.',
            'kualifikasi' => 'Menguasai Laravel, Next.js, dan implementasi desain dari Figma.',
            'lokasi' => 'Jakarta Selatan, DKI Jakarta',
            'tipe' => 'magang',
            'kategori' => 'Frontend Dev',
                'deadline' => '2027-12-31',
            'status' => 'aktif',
        ]);

        JobListing::create([
            'company_id' => $solu->id,
            'judul' => 'Front-End Developer ( Internship )',
            'deskripsi' => 'Membangun sistem desain dan komponen UI responsif bersama tim engineering.',
            'kualifikasi' => 'Menguasai Laravel, Next.js, dan Figma.',
            'lokasi' => 'Jakarta Selatan, DKI Jakarta',
            'tipe' => 'magang',
            'kategori' => 'Frontend Dev',
                'deadline' => '2027-12-31',
            'status' => 'aktif',
        ]);

        JobListing::create([
            'company_id' => $solu->id,
            'judul' => 'Front-End Developer ( Internship )',
            'deskripsi' => 'Mengintegrasikan REST API dengan antarmuka pengguna modern.',
            'kualifikasi' => 'Menguasai Laravel, Next.js, dan Figma.',
            'lokasi' => 'Jakarta Selatan, DKI Jakarta',
            'tipe' => 'magang',
            'kategori' => 'Frontend Dev',
                'deadline' => '2027-12-31',
            'status' => 'aktif',
        ]);

        PsikotesTest::firstOrCreate(
            ['judul' => 'Matdas'],
            [
                'deskripsi' => 'Simulasi hitung cepat sebelum tes kerja.',
                'durasi_menit' => 15,
                'gratis_percobaan' => 1,
                'token_cost' => 1,
                'is_active' => true,
            ]
        );

        PsikotesTest::firstOrCreate(
            ['judul' => 'Kraepelin'],
            [
                'deskripsi' => 'Jumlahkan dua angka berdekatan dari bawah ke atas.',
                'durasi_menit' => 15,
                'gratis_percobaan' => 0,
                'token_cost' => 1,
                'is_active' => true,
            ]
        );
    }
}

