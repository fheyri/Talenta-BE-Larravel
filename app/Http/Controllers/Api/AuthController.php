<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompleteProfileRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\AlumniProfile;
use App\Models\SiswaProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $isComplete = !empty($data['sekolah']) && !empty($data['jurusan']);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => Role::from($data['role']),
                'is_profile_complete' => $isComplete,
            ]);

            $profile = [
                'user_id' => $user->id,
                'sekolah' => $data['sekolah'] ?? null,
                'jurusan' => $data['jurusan'] ?? null,
            ];

            if ($data['role'] === 'siswa') {
                SiswaProfile::create($profile);
            } else {
                AlumniProfile::create($profile);
            }

            return $user;
        });

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken,
            'user' => $this->userPayload($user),
        ], 201);
    }

    /** Login aplikasi mobile: siswa & alumni. */
    public function login(LoginRequest $request): JsonResponse
    {
        return $this->attempt($request, ['siswa', 'alumni']);
    }

    /** Login dashboard web: admin & super_admin. */
    public function adminLogin(LoginRequest $request): JsonResponse
    {
        return $this->attempt($request, ['admin', 'super_admin']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    /** Untuk akun yang melengkapi data dirinya. */
    public function completeProfile(CompleteProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $noHp = $data['no_hp'] ?? $data['phone'] ?? null;

        if ($user->role === Role::Siswa) {
            $profile = $user->siswaProfile()->firstOrCreate([]);
            $profileData = array_filter([
                'sekolah' => $data['sekolah'] ?? null,
                'jurusan' => $data['jurusan'] ?? null,
                'nis' => $data['nis'] ?? null,
                'kelas' => $data['kelas'] ?? null,
                'no_hp' => $noHp,
                'bio' => $data['bio'] ?? null,
                'alamat' => $data['alamat'] ?? null,
            ], fn($v) => !is_null($v));
        } else {
            $profile = $user->alumniProfile()->firstOrCreate([]);
            $statusKarier = $data['status_karier'] ?? null;
            if ($statusKarier === 'kuliah') {
                $statusKarier = 'pendidikan';
            } elseif ($statusKarier === 'mencari_kerja') {
                $statusKarier = 'lainnya';
            }

            $profileData = array_filter([
                'sekolah' => $data['sekolah'] ?? null,
                'jurusan' => $data['jurusan'] ?? null,
                'no_hp' => $noHp,
                'bio' => $data['bio'] ?? null,
                'angkatan' => $data['angkatan'] ?? null,
                'status_karier' => $statusKarier,
            ], fn($v) => !is_null($v));
        }

        if (!empty($profileData)) {
            $profile->update($profileData);
        }

        $user->update([
            'name' => $data['name'] ?? $user->name,
            'is_profile_complete' => true,
        ]);

        return response()->json(['user' => $this->userPayload($user->fresh())]);
    }

    /** Endpoint Lupa Kata Sandi (mengirim kode verifikasi pemulihan akses). */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string'],
        ]);

        $loginInput = $validated['email'];
        $user = User::where('email', $loginInput)
            ->orWhere('name', $loginInput)
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Akun dengan email atau username tersebut tidak ditemukan.'],
            ]);
        }

        return response()->json([
            'message' => 'Kode verifikasi pemulihan kata sandi telah dikirim ke email terdaftar.',
        ]);
    }

    private function attempt(LoginRequest $request, array $allowedRoles): JsonResponse
    {
        $data = $request->validated();
        $loginInput = $data['email'];

        $user = User::where('email', $loginInput)
            ->orWhere('name', $loginInput)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email / Nama atau kata sandi salah.']]);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun kamu dinonaktifkan. Hubungi admin.'], 403);
        }

        if (! in_array($user->role->value, $allowedRoles, true)) {
            return response()->json(['message' => 'Akun ini tidak bisa masuk lewat aplikasi ini.'], 403);
        }

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    public function saveDeviceToken(Request $request): JsonResponse
    {
        $token = $request->input('token');
        if (empty($token)) {
            return response()->json(['message' => 'Token wajib diisi.'], 422);
        }

        $platform = strtolower($request->input('platform', 'android'));
        if (!in_array($platform, ['android', 'ios'], true)) {
            $platform = 'android';
        }

        $userId = $request->user()?->id;

        \App\Models\DeviceToken::updateOrCreate(
            ['token' => $token],
            [
                'user_id' => $userId,
                'platform' => $platform,
                'last_used_at' => now(),
            ]
        );

        return response()->json(['message' => 'Device token berhasil disimpan.']);
    }

    /** Perbarui profil akun yang sedang login (nama, email, nomor HP, avatar). */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email tersebut sudah digunakan oleh akun lain.',
            'avatar.image' => 'Foto profil harus berupa file gambar.',
            'avatar.max' => 'Ukuran foto profil maksimal 2 MB.',
        ]);

        $updates = [
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
        ];

        $hasPhone = Schema::hasColumn('users', 'phone');
        $hasAvatar = Schema::hasColumn('users', 'avatar_path');

        if (($request->exists('phone') || $request->hasFile('avatar')) && (! $hasPhone || ! $hasAvatar)) {
            return response()->json([
                'message' => "Kolom kontak/avatar pada tabel users belum tersedia. Jalankan 'php artisan migrate' di folder talenta-api.",
            ], 503);
        }

        if ($hasPhone && $request->exists('phone')) {
            $updates['phone'] = $validated['phone'] !== null ? trim((string) $validated['phone']) : null;
        }

        if ($hasAvatar && $request->hasFile('avatar')) {
            if (! empty($user->avatar_path)) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $updates['avatar_path'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update($updates);

        return response()->json([
            'message' => 'Profil akun berhasil diperbarui.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    /** Ambil file avatar pengguna tanpa bergantung pada symlink storage public. */
    public function avatar(string $filename)
    {
        $safeName = basename($filename);
        $path = Storage::disk('public')->path('avatars/' . $safeName);
        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    /** Ganti kata sandi akun yang sedang login dengan verifikasi kata sandi lama. */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'different:current_password'],
            'new_password_confirmation' => ['required', 'same:new_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'new_password.required' => 'Kata sandi baru wajib diisi.',
            'new_password.min' => 'Kata sandi baru minimal 8 karakter.',
            'new_password.different' => 'Kata sandi baru tidak boleh sama dengan yang lama.',
            'new_password_confirmation.required' => 'Konfirmasi kata sandi wajib diisi.',
            'new_password_confirmation.same' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Kata sandi saat ini tidak sesuai.'],
            ]);
        }

        $user->update([
            'password' => $validated['new_password'],
        ]);

        return response()->json([
            'message' => 'Kata sandi berhasil diperbarui.',
        ]);
    }

    private function userPayload(User $user): array
    {
        $profile = match ($user->role) {
            Role::Siswa => $user->siswaProfile,
            Role::Alumni => $user->alumniProfile,
            default => null,
        };

        $baseHost = app()->bound('request') && request()
            ? request()->getSchemeAndHttpHost()
            : 'http://localhost';

        $avatarUrl = ! empty($user->avatar_path)
            ? rtrim($baseHost, '/') . '/api/v1/auth/avatar/' . rawurlencode(basename($user->avatar_path))
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? null,
            'avatar_url' => $avatarUrl,
            'role' => $user->role->value,
            'is_profile_complete' => $user->is_profile_complete,
            'token_balance' => $user->token_balance,
            'profile' => $profile,
        ];
    }
}
