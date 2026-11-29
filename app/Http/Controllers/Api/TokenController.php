<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TokenPackage;
use App\Models\TokenTransaction;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    public function packages(): JsonResponse
    {
        $rows = TokenPackage::where('is_active', true)
            ->orderBy('jumlah_token')
            ->get(['id', 'nama', 'jumlah_token', 'harga']);

        return response()->json(['data' => $rows]);
    }

    public function balance(Request $request): JsonResponse
    {
        $user = $request->user();

        $riwayat = TokenTransaction::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'tipe', 'jumlah', 'saldo_setelah', 'keterangan', 'created_at']);

        return response()->json([
            'token_balance' => (int) $user->token_balance,
            'riwayat' => $riwayat,
        ]);
    }

    /** Buat transaksi pembelian token; mendukung Midtrans & mode sandbox lokal. */
    public function purchase(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:token_packages,id'],
        ]);

        $package = TokenPackage::findOrFail($data['package_id']);
        $payment = $payments->createPurchase($request->user(), $package);
        $isSandbox = str_starts_with((string) $payment->snap_token, 'SANDBOX-');

        return response()->json([
            'order_id' => $payment->order_id,
            'amount' => $payment->amount,
            'jumlah_token' => (int) $payment->jumlah_token,
            'snap_token' => $payment->snap_token,
            'payment_mode' => $isSandbox ? 'sandbox' : 'midtrans',
        ], 201);
    }

    /** Konfirmasi pembayaran sandbox lokal sehingga saldo token & transaksi tercatat ke DB. */
    public function confirmSandbox(Request $request, string $orderId, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'payment_type' => ['nullable', 'string', 'max:50'],
        ]);

        $result = $payments->confirmSandboxPurchase(
            $request->user(),
            $orderId,
            $data['payment_type'] ?? 'qris'
        );

        return response()->json($result);
    }
}
