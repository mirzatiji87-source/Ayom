<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\Transaction;
use App\Services\AntiScamCheck;
use App\Services\FamilyNotifier;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    /**
     * Simpan transaksi belanja (dipakai oleh form belanja lansia dan remaja).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'category' => 'required|in:makanan,transportasi,hiburan,tagihan,kesehatan,pendidikan,pakaian,belanja,lainnya',
            'description' => 'nullable|string|max:255',
            'risk_confirmed' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $amount = (float) $validated['amount'];

        /*
         * Peringatan anti-penipuan: transaksi tidak biasa berhenti
         * dulu di layar peringatan. Pengguna harus menegaskan
         * bahwa ia sudah memeriksa dan menghubungi keluarga
         * sebelum transaksi benar-benar diajukan. Transaksi yang
         * ditandai selalu menunggu persetujuan orang tua, berapa
         * pun nominalnya, dan tandanya terlihat di Approval Center.
         */
        $risk = AntiScamCheck::assess(
            $user,
            $amount,
            $validated['category'],
            $validated['description'] ?? null
        );

        if ($risk['flag'] && ! $request->boolean('risk_confirmed')) {
            return back()
                ->withInput()
                ->with('risk_warning', $risk['reason']
                    . ' Berhenti dulu: penipu sering menyuruh transfer '
                    . 'cepat dan melarang memberi tahu keluarga. '
                    . 'Hubungi keluarga Anda untuk memastikan sebelum '
                    . 'melanjutkan.');
        }

        /*
         * Semua pemeriksaan dan pencatatan dilakukan sambil mengunci
         * baris wallet, supaya dua permintaan bersamaan tidak bisa
         * sama-sama lolos dari pemeriksaan saldo/limit yang sama.
         * Transaksi pending memesan saldo dan limit (lihat
         * Wallet::pendingReservedAmount), jadi belanja berikutnya
         * hanya bisa memakai sisa yang benar-benar bebas.
         */
        $result = DB::transaction(function () use ($validated, $user, $amount, $risk): array {
            $wallet = $user->wallet()->lockForUpdate()->first();

            if (!$wallet) {
                return ['error' => 'Dompet Anda belum diatur. Hubungi keluarga Anda.'];
            }

            if ($wallet->isFrozen()) {
                return ['error' => 'Dompet Anda sedang dibekukan darurat. '
                    . 'Uang Anda aman. Hubungi keluarga untuk membuka bekukannya.'];
            }

            // Reset hitungan harian/bulanan kalau sudah ganti hari/bulan
            $wallet->resetCountersIfNeeded();

            // Validasi ulang di backend (jangan andalkan frontend saja)
            if (!$wallet->withinDailyLimit($amount)) {
                return ['error' => 'Belanja hari ini sudah mencapai batas harian Anda.'];
            }

            if (!$wallet->withinMonthlyLimit($amount)) {
                return ['error' => 'Belanja bulan ini sudah mencapai batas bulanan Anda.'];
            }

            if (!$wallet->hasSufficientAvailableBalance($amount)) {
                return ['error' => 'Saldo Anda tidak mencukupi.'];
            }

            $butuhApproval = $wallet->requiresApproval($amount) || $risk['flag'];

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'family_id' => $user->family_id,
                'type' => 'expense',
                'category' => $validated['category'],
                'amount' => $validated['amount'],
                'description' => $validated['description'] ?? null,
                'status' => $butuhApproval ? 'pending' : 'completed',
                'risk_flag' => $risk['flag'],
                'risk_reason' => $risk['reason'],
                'trusted_contact_id' => $risk['trusted_contact_id'],
            ]);

            if ($butuhApproval) {
                ApprovalRequest::create([
                    'transaction_id' => $transaction->id,
                    'requested_by' => $user->id,
                    'status' => 'pending',
                ]);
            } else {
                // Transaksi kecil (di bawah approval_threshold) langsung dipotong dari saldo
                $wallet->recordSpending($amount);
            }

            return ['transaction' => $transaction];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['amount' => $result['error']]);
        }

        $transaction = $result['transaction'];

        if ($transaction->status === 'pending') {
            FamilyNotifier::approvalRequested($transaction, $user);
        }

        $pesan = $transaction->status === 'pending'
            ? ($transaction->risk_flag
                ? 'Belanja dicatat dan ditandai tidak biasa, menunggu persetujuan keluarga. Saldo belum terpotong.'
                : 'Belanja dicatat, menunggu persetujuan keluarga karena nominalnya cukup besar.')
            : 'Belanja berhasil dicatat.';

        return back()->with('success', $pesan);
    }

    /**
     * Riwayat transaksi milik user yang sedang login.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $family = $user->family;

        // Batas lama riwayat per paket: data lama tidak dihapus,
        // hanya tidak ditampilkan di paket yang lebih kecil.
        $historyDays = $family
            ? PlanLimits::limit($family, 'history_days')
            : null;
        $cutoff = $historyDays ? now()->subDays($historyDays) : null;

        $base = Transaction::where('user_id', $user->id);
        $hiddenCount = $cutoff
            ? (clone $base)->where('created_at', '<', $cutoff)->count()
            : 0;

        $transactions = $base
            ->when($cutoff, fn ($q) => $q->where('created_at', '>=', $cutoff))
            ->latest()
            ->paginate(20);

        return inertia('Shared/Transactions', [
            'transactions' => $transactions,
            'historyDays' => $historyDays,
            'hiddenCount' => $hiddenCount,
            'planLabel' => $family
                ? PlanLimits::LABELS[PlanLimits::effectivePlan($family)]
                : null,
        ]);
    }
}