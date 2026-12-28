<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\Family;
use App\Models\Transaction;
use App\Notifications\FamilyEvent;
use App\Services\FamilyNotifier;
use App\Services\PlanLimits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Auto-pay tagihan simulasi dompet internal Ayom.
 *
 * Hanya tagihan bertanda auto_pay yang sudah jatuh tempo.
 * Dibayar bila saldo bebas cukup dan dompet tidak beku;
 * bila tidak, kirim pengingat (maksimal sekali sehari per
 * tagihan) dan biarkan tagihan menunggu. Aturan anti-bayar-
 * berulang fase P0 tetap berlaku, dan pada paket berbatas
 * hanya tagihan aktif sejumlah batas paket yang diproses
 * otomatis (sisanya diingatkan untuk naik paket/diproses manual).
 * Ini pencatatan simulasi, bukan pembayaran ke penyedia tagihan.
 */
class ProcessAutoPayBills extends Command
{
    protected $signature = 'ayom:process-auto-pay-bills';

    protected $description = 'Bayar otomatis tagihan auto-pay yang jatuh tempo (simulasi dompet Ayom)';

    public function handle(): int
    {
        $paid = 0;
        $reminded = 0;

        Bill::query()
            ->where('auto_pay', true)
            ->where('is_active', true)
            ->whereDate('next_due_date', '<=', now()->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($bills) use (&$paid, &$reminded) {
                foreach ($bills as $candidate) {
                    $outcome = $this->processOne($candidate->id);
                    if ($outcome === 'paid') {
                        $paid++;
                    } elseif ($outcome === 'reminded') {
                        $reminded++;
                    }
                }
            });

        $this->info("Auto-pay selesai: {$paid} tagihan terbayar, {$reminded} pengingat terkirim.");

        return self::SUCCESS;
    }

    private function processOne(int $billId): string
    {
        $result = DB::transaction(function () use ($billId): array {
            $bill = Bill::query()->lockForUpdate()->find($billId);

            if (! $bill
                || ! $bill->auto_pay
                || ! $bill->is_active
                || ! $bill->next_due_date
                || $bill->next_due_date->gt(now()->startOfDay())) {
                return ['outcome' => 'skipped'];
            }

            $owner = $bill->user;
            if (! $owner) {
                return ['outcome' => 'skipped'];
            }

            // Anti-bayar-berulang fase P0.
            if ($bill->hasPendingPayment() || $bill->alreadyPaidForCurrentPeriod()) {
                return ['outcome' => 'skipped'];
            }

            $blocked = $bill->processBlockedReason();
            if ($blocked !== null) {
                return $this->reminder($bill, $blocked);
            }

            // Hormati batas paket: pada paket berbatas, hanya
            // sejumlah batas tagihan aktif pertama yang auto-pay.
            $family = $owner->family;
            if ($family) {
                $limit = PlanLimits::limit($family, 'bills');
                if ($limit !== null) {
                    $allowedIds = Bill::query()
                        ->where('is_active', true)
                        ->whereIn('user_id', $family->members()->select('id'))
                        ->orderBy('id')
                        ->limit($limit)
                        ->pluck('id');
                    if (! $allowedIds->contains($bill->id)) {
                        return $this->reminder($bill,
                            'Tagihan ini di luar batas tagihan aktif paket '
                            . PlanLimits::LABELS[PlanLimits::effectivePlan($family)]
                            . ', jadi tidak dibayar otomatis. Naikkan paket '
                            . 'atau bayar manual.');
                    }
                }
            }

            $amount = (float) $bill->amount;

            if ($owner->role === 'orang_tua') {
                $lockedFamily = Family::query()->lockForUpdate()->find($owner->family_id);
                if (! $lockedFamily || (float) $lockedFamily->balance < $amount) {
                    return $this->reminder($bill,
                        'Saldo keluarga belum cukup untuk auto-pay tagihan ini.');
                }

                $transaction = $this->recordPayment($bill, $owner);
                $lockedFamily->decrement('balance', $amount);
            } else {
                $wallet = $owner->wallet()->lockForUpdate()->first();
                if (! $wallet) {
                    return $this->reminder($bill, 'Dompet pemilik tagihan belum tersedia.');
                }
                if ($wallet->isFrozen()) {
                    return $this->reminder($bill,
                        'Dompet pemilik tagihan sedang dibekukan darurat, '
                        . 'jadi auto-pay ditunda.');
                }
                if (! $wallet->hasSufficientAvailableBalance($amount)) {
                    return $this->reminder($bill,
                        'Saldo bebas belum cukup untuk auto-pay tagihan ini '
                        . '(sebagian saldo mungkin sedang dipesan pengajuan lain).');
                }

                $transaction = $this->recordPayment($bill, $owner);
                $wallet->recordSpending($amount);
            }

            $bill->markAsPaid();
            ActivityLog::record('auto_pay_bill', $owner, $bill, [
                'payment_mode' => Transaction::MODE_SIMULATION,
            ]);

            return ['outcome' => 'paid', 'bill' => $bill->fresh('user'),
                'transaction' => $transaction];
        });

        $bill = $result['bill'] ?? null;
        if (! $bill || ! $bill->user) {
            return $result['outcome'];
        }

        $owner = $bill->user;
        $nominal = 'Rp' . number_format((float) $bill->amount, 0, ',', '.');
        $recipients = collect([$owner])->merge(FamilyNotifier::parents($owner));

        if ($result['outcome'] === 'paid') {
            FamilyNotifier::eventToUsers($recipients, new FamilyEvent(
                'bill_auto_paid',
                'Tagihan dibayar otomatis',
                "Tagihan {$bill->name} sebesar {$nominal} tercatat dibayar "
                    . 'otomatis dari dompet Ayom (simulasi). Tagihan ke penyedia '
                    . 'belum dibayar; pembayaran sungguhan lewat kanal resmi.',
                null,
                ['bill_id' => $bill->id]
            ));
        } elseif ($result['outcome'] === 'reminded') {
            FamilyNotifier::eventToUsers($recipients, new FamilyEvent(
                'bill_auto_pay_reminder',
                'Auto-pay tagihan menunggu',
                "Tagihan {$bill->name} sebesar {$nominal} belum dibayar otomatis. "
                    . ($result['reason'] ?? ''),
                null,
                ['bill_id' => $bill->id]
            ));
        }

        return $result['outcome'];
    }

    private function recordPayment(Bill $bill, $owner): Transaction
    {
        return Transaction::create([
            'user_id' => $bill->user_id,
            'family_id' => $owner->family_id,
            'bill_id' => $bill->id,
            'type' => 'bill_payment',
            'category' => 'tagihan',
            'amount' => $bill->amount,
            'description' => $bill->name . ' (auto-pay)',
            'status' => 'completed',
            'payment_mode' => Transaction::MODE_SIMULATION,
        ]);
    }

    /** Pengingat maksimal sekali sehari per tagihan. */
    private function reminder(Bill $bill, string $reason): array
    {
        if ($bill->auto_pay_last_reminded_at
            && $bill->auto_pay_last_reminded_at->isToday()) {
            return ['outcome' => 'skipped'];
        }

        $bill->update(['auto_pay_last_reminded_at' => now()]);

        return ['outcome' => 'reminded', 'bill' => $bill->fresh('user'),
            'reason' => $reason];
    }
}
