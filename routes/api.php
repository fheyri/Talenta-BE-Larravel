<?php

use App\Http\Controllers\Api\AdminOverviewController;
use App\Http\Controllers\Api\AdminPsikotesController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\ProfileDataController;
use App\Http\Controllers\Api\PsikotesController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TokenController;
use Illuminate\Support\Facades\Route;

// Semua URL berawalan /api/v1
Route::prefix('v1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);          // mobile: siswa & alumni
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('admin/auth/login', [AuthController::class, 'adminLogin']); // web: admin & super_admin
    Route::get('auth/avatar/{filename}', [AuthController::class, 'avatar']);

    // Pengaturan sekolah & preferensi notifikasi web admin
    Route::get('settings', [SettingsController::class, 'index']);
    Route::put('settings', [SettingsController::class, 'update']);

    // Notifikasi Midtrans (publik, diverifikasi signature)
    Route::post('payments/midtrans/webhook', PaymentWebhookController::class);

    // Lowongan kerja & notifikasi
    Route::get('jobs', [JobController::class, 'index']);
    Route::post('jobs', [JobController::class, 'store']);
    Route::get('jobs/poster/{filename}', [JobController::class, 'poster']);
    Route::get('jobs/{job}', [JobController::class, 'show']);
    Route::put('jobs/{job}', [JobController::class, 'update']);
    Route::post('jobs/{job}', [JobController::class, 'update']);
    Route::patch('jobs/{job}/status', [JobController::class, 'updateStatus']);
    Route::delete('jobs/{job}', [JobController::class, 'destroy']);
    Route::get('notifications', [JobController::class, 'notifications']);
    Route::post('notifications/read', [JobController::class, 'markNotificationsRead']);

    // Simpan token FCM perangkat
    Route::post('device-token', [AuthController::class, 'saveDeviceToken']);

    // Perusahaan (DUDI)
    Route::get('companies', [CompanyController::class, 'index']);
    Route::post('companies', [CompanyController::class, 'store']);
    Route::get('companies/{company}', [CompanyController::class, 'show']);
    Route::put('companies/{company}', [CompanyController::class, 'update']);
    Route::delete('companies/{company}', [CompanyController::class, 'destroy']);

    // Manajemen Admin BKK Web (Psikotes, Dashboard, Users, Admin accounts)
    Route::prefix('admin')->group(function () {
        Route::get('dashboard', [AdminOverviewController::class, 'dashboard']);
        Route::get('users', [AdminOverviewController::class, 'users']);
        Route::get('users/{user}', [AdminOverviewController::class, 'showUser']);

        Route::post('admins', [AdminOverviewController::class, 'storeAdmin']);
        Route::put('admins/{user}', [AdminOverviewController::class, 'updateAdmin']);
        Route::patch('admins/{user}/toggle', [AdminOverviewController::class, 'toggleAdmin']);
        Route::delete('admins/{user}', [AdminOverviewController::class, 'destroyAdmin']);

        Route::get('psikotes', [AdminPsikotesController::class, 'index']);
        Route::post('psikotes', [AdminPsikotesController::class, 'store']);
        Route::get('psikotes/{test}', [AdminPsikotesController::class, 'show']);
        Route::put('psikotes/{test}', [AdminPsikotesController::class, 'update']);
        Route::patch('psikotes/{test}/toggle', [AdminPsikotesController::class, 'toggleStatus']);
        Route::delete('psikotes/{test}', [AdminPsikotesController::class, 'destroy']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('me', [AuthController::class, 'updateProfile']);
        Route::post('me', [AuthController::class, 'updateProfile']);
        Route::put('auth/password', [AuthController::class, 'changePassword']);

        // Siswa & alumni (konsep seperti LinkedIn: keduanya boleh lowongan & psikotes)
        Route::middleware('role:siswa,alumni')->group(function () {
            Route::put('profile/complete', [AuthController::class, 'completeProfile']);
            Route::get('profile/details', [ProfileDataController::class, 'details']);
            Route::post('profile/skills', [ProfileDataController::class, 'storeSkill']);
            Route::delete('profile/skills/{skill}', [ProfileDataController::class, 'deleteSkill']);
            Route::post('profile/certificates', [ProfileDataController::class, 'storeCertificate']);
            Route::delete('profile/certificates/{certificate}', [ProfileDataController::class, 'deleteCertificate']);
            Route::post('profile/projects', [ProfileDataController::class, 'storeProject']);
            Route::delete('profile/projects/{project}', [ProfileDataController::class, 'deleteProject']);
            Route::put('profile/career', [ProfileDataController::class, 'updateCareer']);

            // Bookmark & riwayat lowongan kerja
            Route::get('bookmarks', [JobController::class, 'bookmarks']);
            Route::get('jobs-history', [JobController::class, 'histories']);
            Route::post('jobs/{job}/bookmark', [JobController::class, 'toggleBookmark']);

            // Psikotes
            Route::get('psikotes', [PsikotesController::class, 'index']);
            Route::get('psikotes/history', [PsikotesController::class, 'history']);
            Route::post('psikotes/{test}/start', [PsikotesController::class, 'start']);
            Route::get('psikotes/attempts/{attempt}', [PsikotesController::class, 'show']);
            Route::post('psikotes/attempts/{attempt}/answer', [PsikotesController::class, 'answer']);
            Route::post('psikotes/attempts/{attempt}/submit', [PsikotesController::class, 'submit']);

            // Token & pembayaran
            Route::get('tokens/packages', [TokenController::class, 'packages']);
            Route::get('tokens/balance', [TokenController::class, 'balance']);
            Route::post('tokens/purchase', [TokenController::class, 'purchase']);
            Route::post('tokens/purchases/{orderId}/confirm', [TokenController::class, 'confirmSandbox']);
        });
    });
});
