<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BkkSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SettingsController extends Controller
{
    /** Ambil pengaturan sekolah BKK dan preferensi notifikasi web. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => BkkSetting::getPayload(),
        ]);
    }

    /** Simpan pengaturan sekolah BKK dan/atau preferensi notifikasi web. */
    public function update(Request $request): JsonResponse
    {
        if (! Schema::hasTable('bkk_settings')) {
            return response()->json([
                'message' => "Tabel pengaturan (bkk_settings) belum tersedia. Jalankan 'php artisan migrate' di folder talenta-api.",
            ], 503);
        }

        $validated = $request->validate([
            'sekolah' => ['sometimes', 'array'],
            'sekolah.nama' => ['required_with:sekolah', 'string', 'max:150'],
            'sekolah.bkk' => ['required_with:sekolah', 'string', 'max:150'],
            'sekolah.email' => ['nullable', 'email', 'max:150'],
            'sekolah.telp' => ['nullable', 'string', 'max:50'],
            'sekolah.alamat' => ['nullable', 'string', 'max:500'],
            'notif' => ['sometimes', 'array'],
            'notif.lowonganBaru' => ['sometimes', 'boolean'],
            'notif.deadline' => ['sometimes', 'boolean'],
            'notif.alumni' => ['sometimes', 'boolean'],
            'notif.psikotes' => ['sometimes', 'boolean'],
            'notif.email' => ['sometimes', 'boolean'],
        ], [
            'sekolah.nama.required_with' => 'Nama sekolah wajib diisi.',
            'sekolah.bkk.required_with' => 'Nama BKK wajib diisi.',
            'sekolah.email.email' => 'Format email BKK tidak valid.',
        ]);

        if (empty($validated['sekolah']) && ! array_key_exists('notif', $validated)) {
            return response()->json([
                'message' => 'Tidak ada data pengaturan yang dikirim.',
            ], 422);
        }

        DB::transaction(function () use ($validated) {
            if (! empty($validated['sekolah'])) {
                foreach (BkkSetting::SCHOOL_KEY_MAP as $field => $dbKey) {
                    if (array_key_exists($field, $validated['sekolah'])) {
                        BkkSetting::updateOrCreate(
                            ['key' => $dbKey],
                            ['value' => (string) ($validated['sekolah'][$field] ?? '')]
                        );
                    }
                }
            }

            if (array_key_exists('notif', $validated)) {
                foreach (BkkSetting::NOTIF_KEY_MAP as $field => $dbKey) {
                    if (array_key_exists($field, $validated['notif'])) {
                        BkkSetting::updateOrCreate(
                            ['key' => $dbKey],
                            ['value' => $validated['notif'][$field] ? '1' : '0']
                        );
                    }
                }
            }
        });

        return response()->json([
            'message' => 'Pengaturan berhasil disimpan.',
            'data' => BkkSetting::getPayload(),
        ]);
    }
}

