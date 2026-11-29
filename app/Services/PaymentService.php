<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\TokenPackage;
use App\Models\TokenTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\Snap;

class PaymentService
{
    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Buat transaksi pembelian token; pakai Midtrans bila server_key tersedia,
     * atau fallback mode sandbox lokal saat pengembangan.
     */
    public function createPurchase(User $user, TokenPackage $package): Payment
    {
        if (! $package->is_active) {
            throw new ApiException('Paket token tidak tersedia.', 404);
        }

        $amount = (int) round((float) $package->harga);

        $payment = Payment::create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'jumlah_token' => $package->jumlah_token,
            'order_id' => 'TLN-' . $user->id . '-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(4)),
            'amount' => $package->harga,
            'status' => 'pending',
        ]);

        $serverKey = trim((string) config('services.midtrans.server_key'));
        if ($serverKey === '') {
            $payment->update([
                'snap_token' => 'SANDBOX-' . $payment->order_id,
                'raw_response' => ['mode' => 'sandbox_local'],
            ]);

            return $payment;
        }

        $snapToken = Snap::getSnapToken([
            'transaction_details' => [
                'order_id' => $payment->order_id,
                'gross_amount' => $amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => [[
                'id' => 'PKG-' . $package->id,
                'price' => $amount,
                'quantity' => 1,
                'name' => Str::limit($package->nama, 45, ''),
            ]],
        ]);

        $payment->update(['snap_token' => $snapToken]);

        return $payment;
    }

    /**
     * Konfirmasi pembayaran mode sandbox lokal (hanya saat MIDTRANS_SERVER_KEY kosong atau testing).
     */
    public function confirmSandboxPurchase(User $user, string $orderId, string $paymentType = 'qris'): array
    {
        $hasMidtransKey = trim((string) config('services.midtrans.server_key')) !== '';
        if ($hasMidtransKey && ! app()->environment('local', 'testing')) {
            throw new ApiException('Konfirmasi harus melalui webhook Midtrans.', 403);
        }

        return DB::transaction(function () use ($user, $orderId, $paymentType) {
            $payment = Payment::where('order_id', $orderId)->lockForUpdate()->firstOrFail();

            if ($payment->user_id !== $user->id) {
                throw new ApiException('Transaksi ini bukan milikmu.', 403);
            }

            $lockedUser = User::withTrashed()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($payment->status !== 'paid') {
                $payment->update([
                    'status' => 'paid',
                    'payment_type' => $paymentType,
                    'gateway_transaction_id' => 'SBX-' . $payment->order_id,
                    'paid_at' => now(),
                ]);

                $lockedUser->increment('token_balance', (int) $payment->jumlah_token);
                $lockedUser->refresh();

                TokenTransaction::create([
                    'user_id' => $lockedUser->id,
                    'tipe' => 'purchase',
                    'jumlah' => (int) $payment->jumlah_token,
                    'saldo_setelah' => (int) $lockedUser->token_balance,
                    'payment_id' => $payment->id,
                    'keterangan' => 'Pembelian ' . $payment->jumlah_token . ' token (' . strtoupper($paymentType) . ')',
                ]);
            }

            return [
                'order_id' => $payment->order_id,
                'status' => $payment->status,
                'jumlah_token' => (int) $payment->jumlah_token,
                'token_balance' => (int) $lockedUser->token_balance,
            ];
        });
    }

    /**
     * Dipanggil oleh webhook Midtrans. Status "paid" HANYA boleh berubah lewat sini saat produksi.
     */
    public function handleNotification(array $payload): void
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $gross = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        $expected = hash('sha512', $orderId . $statusCode . $gross . config('services.midtrans.server_key'));

        if (! hash_equals($expected, $signature)) {
            throw new ApiException('Signature tidak valid.', 403);
        }

        DB::transaction(function () use ($orderId, $payload, $gross) {
            $payment = Payment::where('order_id', $orderId)->lockForUpdate()->first();

            if (! $payment || $payment->status === 'paid') {
                return;
            }

            if ((int) round((float) $gross) !== (int) round((float) $payment->amount)) {
                throw new ApiException('Nominal pembayaran tidak sesuai.', 422);
            }

            $trx = (string) ($payload['transaction_status'] ?? '');
            $fraud = (string) ($payload['fraud_status'] ?? 'accept');

            $status = match (true) {
                $trx === 'settlement', ($trx === 'capture' && $fraud === 'accept') => 'paid',
                in_array($trx, ['deny', 'failure'], true) => 'failed',
                $trx === 'cancel' => 'cancelled',
                $trx === 'expire' => 'expired',
                default => 'pending',
            };

            $payment->update([
                'status' => $status,
                'payment_type' => $payload['payment_type'] ?? $payment->payment_type,
                'gateway_transaction_id' => $payload['transaction_id'] ?? $payment->gateway_transaction_id,
                'paid_at' => $status === 'paid' ? now() : null,
                'raw_response' => $payload,
            ]);

            if ($status === 'paid') {
                $user = User::withTrashed()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();
                $user->increment('token_balance', (int) $payment->jumlah_token);
                $user->refresh();

                TokenTransaction::create([
                    'user_id' => $user->id,
                    'tipe' => 'purchase',
                    'jumlah' => (int) $payment->jumlah_token,
                    'saldo_setelah' => (int) $user->token_balance,
                    'payment_id' => $payment->id,
                    'keterangan' => 'Pembelian ' . $payment->jumlah_token . ' token',
                ]);
            }
        });
    }
}
