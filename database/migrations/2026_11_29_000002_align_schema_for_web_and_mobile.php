<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            if (! Schema::hasColumn('job_listings', 'durasi')) {
                $table->string('durasi', 100)->nullable()->after('tipe');
            }
            if (! Schema::hasColumn('job_listings', 'gaji')) {
                $table->string('gaji', 100)->nullable()->after('durasi');
            }
            if (! Schema::hasColumn('job_listings', 'kuota')) {
                $table->unsignedInteger('kuota')->nullable()->after('lokasi');
            }
            if (! Schema::hasColumn('job_listings', 'tanggung_jawab')) {
                $table->text('tanggung_jawab')->nullable()->after('deskripsi');
            }
            if (! Schema::hasColumn('job_listings', 'skills')) {
                $table->text('skills')->nullable()->after('kualifikasi');
            }
        });

        Schema::table('job_histories', function (Blueprint $table) {
            if (! Schema::hasColumn('job_histories', 'viewed_at')) {
                $table->timestamp('viewed_at')->nullable()->after('aksi');
            }
        });

        Schema::table('companies', function (Blueprint $table) {
            if (! Schema::hasColumn('companies', 'alamat')) {
                $table->text('alamat')->nullable()->after('lokasi');
            }
            if (! Schema::hasColumn('companies', 'pic_nama')) {
                $table->string('pic_nama', 150)->nullable()->after('website');
            }
            if (! Schema::hasColumn('companies', 'pic_jabatan')) {
                $table->string('pic_jabatan', 150)->nullable()->after('pic_nama');
            }
            if (! Schema::hasColumn('companies', 'pic_telepon')) {
                $table->string('pic_telepon', 40)->nullable()->after('pic_jabatan');
            }
            if (! Schema::hasColumn('companies', 'logo')) {
                $table->string('logo', 255)->nullable()->after('pic_telepon');
            }
        });

        Schema::table('psikotes_tests', function (Blueprint $table) {
            if (! Schema::hasColumn('psikotes_tests', 'kategori')) {
                $table->string('kategori', 100)->nullable()->after('judul');
            }
            if (! Schema::hasColumn('psikotes_tests', 'format_tes')) {
                $table->string('format_tes', 100)->nullable()->default('Pilihan Ganda')->after('kategori');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['durasi', 'gaji', 'kuota', 'tanggung_jawab', 'skills'],
                fn (string $c) => Schema::hasColumn('job_listings', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('job_histories', function (Blueprint $table) {
            if (Schema::hasColumn('job_histories', 'viewed_at')) {
                $table->dropColumn('viewed_at');
            }
        });

        Schema::table('companies', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['alamat', 'pic_nama', 'pic_jabatan', 'pic_telepon', 'logo'],
                fn (string $c) => Schema::hasColumn('companies', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('psikotes_tests', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['kategori', 'format_tes'],
                fn (string $c) => Schema::hasColumn('psikotes_tests', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};

