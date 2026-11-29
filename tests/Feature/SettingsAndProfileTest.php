<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SettingsAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_settings_returns_defaults(): void
    {
        $response = $this->getJson('/api/v1/settings');

        $response->assertOk()
            ->assertJsonPath('data.sekolah.nama', 'SMK Negeri 1 Cibinong')
            ->assertJsonPath('data.notif.lowonganBaru', true)
            ->assertJsonPath('data.table_ready', true);
    }

    public function test_update_school_and_notification_settings_persists(): void
    {
        $payload = [
            'sekolah' => [
                'nama' => 'SMKN 1 Cibinong Unggul',
                'bkk' => 'BKK Talenta Cibinong',
                'email' => 'kontak@bkk.sch.id',
                'telp' => '021-8751234',
                'alamat' => 'Jl. Karadenan No. 10',
            ],
            'notif' => [
                'lowonganBaru' => false,
                'deadline' => true,
                'alumni' => false,
                'psikotes' => true,
                'email' => true,
            ],
        ];

        $this->putJson('/api/v1/settings', $payload)
            ->assertOk()
            ->assertJsonPath('data.sekolah.nama', 'SMKN 1 Cibinong Unggul')
            ->assertJsonPath('data.notif.lowonganBaru', false)
            ->assertJsonPath('data.notif.psikotes', true);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.sekolah.bkk', 'BKK Talenta Cibinong')
            ->assertJsonPath('data.sekolah.email', 'kontak@bkk.sch.id')
            ->assertJsonPath('data.notif.email', true);
    }

    public function test_update_settings_rejects_invalid_email(): void
    {
        $this->putJson('/api/v1/settings', [
            'sekolah' => [
                'nama' => 'SMKN 1 Cibinong',
                'bkk' => 'BKK SMKN 1 Cibinong',
                'email' => 'bukan-email-valid',
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['sekolah.email']);
    }

    public function test_authenticated_admin_can_update_profile_and_avatar(): void
    {
        Storage::fake('public');

        $admin = User::create([
            'name' => 'Admin Lama',
            'email' => 'admin.lama@talenta.test',
            'password' => 'rahasia123',
            'role' => Role::Admin,
            'is_active' => true,
            'is_profile_complete' => true,
        ]);

        Sanctum::actingAs($admin);

        // Minimal valid 1x1 PNG binary so avatar image validation passes without needing ext-gd
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );
        $avatar = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);

        $res = $this->post('/api/v1/me', [
            'name' => 'Fachry Ahmad Baru',
            'email' => 'fachry.baru@talenta.test',
            'phone' => '+62 812 9999 0000',
            'avatar' => $avatar,
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('user.name', 'Fachry Ahmad Baru')
            ->assertJsonPath('user.email', 'fachry.baru@talenta.test')
            ->assertJsonPath('user.phone', '+62 812 9999 0000');

        $avatarUrl = $res->json('user.avatar_url');
        $this->assertNotEmpty($avatarUrl);
        $this->assertStringContainsString('/api/v1/auth/avatar/', $avatarUrl);

        $fresh = $admin->fresh();
        $this->assertNotNull($fresh->avatar_path);
        Storage::disk('public')->assertExists($fresh->avatar_path);
    }

    public function test_authenticated_admin_can_change_password(): void
    {
        $admin = User::create([
            'name' => 'Admin Password Test',
            'email' => 'pw.test@talenta.test',
            'password' => 'passwordLama123',
            'role' => Role::SuperAdmin,
            'is_active' => true,
            'is_profile_complete' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'salah_nih',
            'new_password' => 'passwordBaru456',
            'new_password_confirmation' => 'passwordBaru456',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'passwordLama123',
            'new_password' => 'passwordBaru456',
            'new_password_confirmation' => 'passwordBaru456',
        ])->assertOk();

        $this->assertTrue(Hash::check('passwordBaru456', $admin->fresh()->password));
    }

    public function test_guest_cannot_update_profile_or_password(): void
    {
        $this->putJson('/api/v1/me', [
            'name' => 'Anon',
            'email' => 'anon@example.com',
        ])->assertStatus(401);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => '12345678',
            'new_password' => '87654321',
            'new_password_confirmation' => '87654321',
        ])->assertStatus(401);
    }
}

