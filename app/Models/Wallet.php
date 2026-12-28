<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wallet extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'balance',
        'daily_limit',
        'monthly_limit',
        'daily_spent',
        'monthly_spent',
        'daily_spent_reset_at',
        'monthly_spent_reset_at',
        'approval_threshold',
        'is_frozen',
        'frozen_at',
        'frozen_by',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'daily_limit' => 'decimal:2',
        'monthly_limit' => 'decimal:2',
        'daily_spent' => 'decimal:2',
        'monthly_spent' => 'decimal:2',
        'approval_threshold' => 'decimal:2',
        'daily_spent_reset_at' => 'date',
        'monthly_spent_reset_at' => 'date',
        'is_frozen' => 'boolean',
        'frozen_at' => 'datetime',
    ];

    // ================= RELATIONS =================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ================= HELPERS =================

    /** Dompet sedang dibekukan darurat oleh pemiliknya. */
    public function isFrozen(): bool
    {
        return (bool) $this->is_frozen;
    }

    /** Apakah nominal transaksi ini butuh approval orang tua */
    public function requiresApproval(float $amount): bool
    {
        return $amount > $this->approval_threshold;
    }

    /**
     * Total nominal transaksi pending (belanja/tagihan) yang sudah
     * "memesan" saldo dompet ini. Transaksi pending belum memotong
     * saldo, tetapi saldonya tidak boleh dipakai transaksi lain.
     * Reservasi lepas otomatis begitu statusnya berubah
     * (disetujui/ditolak), jadi tidak perlu kolom reservasi terpisah.
     */
    public function pendingReservedAmount(?int $excludeTransactionId = null): float
    {
        return (float) Transaction::query()
            ->where('user_id', $this->user_id)
            ->where('status', 'pending')
            ->whereIn('type', ['expense', 'bill_payment'])
            ->when(
                $excludeTransactionId,
                fn ($query) => $query->whereKeyNot($excludeTransactionId)
            )
            ->sum('amount');
    }

    /** Saldo yang benar-benar bebas dipakai (setelah reservasi pending). */
    public function availableBalance(?int $excludeTransactionId = null): float
    {
        return (float) $this->balance
            - $this->pendingReservedAmount($excludeTransactionId);
    }

    public function hasSufficientAvailableBalance(
        float $amount,
        ?int $excludeTransactionId = null
    ): bool {
        return $this->availableBalance($excludeTransactionId) >= $amount;
    }

    /**
     * Total belanja pending pada rentang waktu tertentu, untuk
     * reservasi limit. Tagihan tidak dihitung di sini: tagihan wajib
     * (BPJS/listrik) memang tidak dibatasi limit belanja harian,
     * tetapi tetap memesan saldo lewat pendingReservedAmount().
     */
    protected function pendingExpenseAmount(
        $from,
        $to,
        ?int $excludeTransactionId = null
    ): float {
        return (float) Transaction::query()
            ->where('user_id', $this->user_id)
            ->where('status', 'pending')
            ->where('type', 'expense')
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $excludeTransactionId,
                fn ($query) => $query->whereKeyNot($excludeTransactionId)
            )
            ->sum('amount');
    }

    /** Apakah masih ada sisa limit harian untuk nominal ini */
    public function withinDailyLimit(
        float $amount,
        ?int $excludeTransactionId = null
    ): bool {
        if (is_null($this->daily_limit)) {
            return true;
        }

        $reserved = $this->pendingExpenseAmount(
            now()->startOfDay(),
            now()->endOfDay(),
            $excludeTransactionId
        );

        return ($this->daily_spent + $reserved + $amount) <= $this->daily_limit;
    }

    /** Apakah masih ada sisa limit bulanan untuk nominal ini */
    public function withinMonthlyLimit(
        float $amount,
        ?int $excludeTransactionId = null
    ): bool {
        if (is_null($this->monthly_limit)) {
            return true;
        }

        $reserved = $this->pendingExpenseAmount(
            now()->startOfMonth(),
            now()->endOfMonth(),
            $excludeTransactionId
        );

        return ($this->monthly_spent + $reserved + $amount) <= $this->monthly_limit;
    }

    public function hasSufficientBalance(float $amount): bool
    {
        return $this->balance >= $amount;
    }

    public function recordSpending(float $amount): void
    {
        $this->resetCountersIfNeeded();
        $this->decrement('balance', $amount);
        $this->increment('daily_spent', $amount);
        $this->increment('monthly_spent', $amount);
    }

    /** Reset akumulasi harian/bulanan jika sudah lewat periodenya */
    public function resetCountersIfNeeded(): void
    {
        $today = now()->toDateString();
        $thisMonth = now()->startOfMonth()->toDateString();

        if ($this->daily_spent_reset_at?->toDateString() !== $today) {
            $this->update(['daily_spent' => 0, 'daily_spent_reset_at' => $today]);
        }

        if ($this->monthly_spent_reset_at?->toDateString() !== $thisMonth) {
            $this->update(['monthly_spent' => 0, 'monthly_spent_reset_at' => $thisMonth]);
        }
    }
}
