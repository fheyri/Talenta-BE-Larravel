<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class BkkSetting extends Model
{
    protected $table = 'bkk_settings';

    protected $fillable = ['key', 'value'];

    public const DEFAULT_SCHOOL = [
        'nama' => 'SMK Negeri 1 Cibinong',
        'bkk' => 'Bursa Kerja Khusus SMKN 1 Cibinong',
        'email' => 'bkk@smkn1cibinong.sch.id',
        'telp' => '(021) 8750 0000',
        'alamat' => 'Jl. Raya Karadenan, Cibinong, Kabupaten Bogor, Jawa Barat',
    ];

    public const DEFAULT_NOTIF = [
        'lowonganBaru' => true,
        'deadline' => true,
        'alumni' => true,
        'psikotes' => false,
        'email' => false,
    ];

    public const SCHOOL_KEY_MAP = [
        'nama' => 'school_name',
        'bkk' => 'bkk_name',
        'email' => 'school_email',
        'telp' => 'school_phone',
        'alamat' => 'school_address',
    ];

    public const NOTIF_KEY_MAP = [
        'lowonganBaru' => 'notif_lowongan_baru',
        'deadline' => 'notif_deadline',
        'alumni' => 'notif_alumni',
        'psikotes' => 'notif_psikotes',
        'email' => 'notif_email',
    ];

    /** Ambil payload pengaturan sekolah & notifikasi dengan fallback nilai default. */
    public static function getPayload(): array
    {
        $sekolah = self::DEFAULT_SCHOOL;
        $notif = self::DEFAULT_NOTIF;

        if (! Schema::hasTable('bkk_settings')) {
            return [
                'sekolah' => $sekolah,
                'notif' => $notif,
                'table_ready' => false,
            ];
        }

        $stored = self::query()->pluck('value', 'key')->all();

        foreach (self::SCHOOL_KEY_MAP as $field => $dbKey) {
            if (array_key_exists($dbKey, $stored) && $stored[$dbKey] !== null) {
                $sekolah[$field] = (string) $stored[$dbKey];
            }
        }

        foreach (self::NOTIF_KEY_MAP as $field => $dbKey) {
            if (array_key_exists($dbKey, $stored)) {
                $notif[$field] = filter_var($stored[$dbKey], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return [
            'sekolah' => $sekolah,
            'notif' => $notif,
            'table_ready' => true,
        ];
    }
}

