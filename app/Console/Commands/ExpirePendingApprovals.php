<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\ApprovalRequest;
use App\Models\Transaction;
use App\Notifications\FamilyEvent;
use App\Services\FamilyNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan belanja/tagihan yang menunggu persetujuan lebih dari
 * 3 hari ditolak otomatis. Status rejected otomatis melepas
 * reservasi saldo/limit (reservasi dihitung dari transaksi
 * pending), jadi tidak ada saldo yang perlu dikembalikan manual.
 * Idempoten: yang sudah diproses tidak disentuh lagi.
 */
class ExpirePendingApprovals extends Command
{
    protected $signature = 'ayom:expire-pending-approvals';

    protected $description = 'Tolak otomatis pengajuan pending lebih dari 3 hari dan lepas reservasinya';

    public function handle(): int
    {
        $cutoff = now()->subDays(3);
        $expired = 0;

        Transaction::query()
            ->where('status', 'pending')
            ->whereIn('type', ['expense', 'bill_payment'])
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($transactions) use (&$expired, $cutoff) {
                foreach ($transactions as $candidate) {
                    $transaction = DB::transaction(function () use ($candidate, $cutoff) {
                        $locked = Transaction::query()
                            ->lockForUpdate()
                            ->find($candidate->id);

                        // Periksa ulang di dalam lock: bisa saja baru
                        // saja disetujui/ditolak orang tua.
                        if (! $locked
                            || $locked->status !== 'pending'
                            || $locked->created_at->gt($cutoff)) {
                            return null;
                        }

                        ApprovalRequest::query()
                            ->where('transaction_id', $locked->id)
                            ->where('status', 'pending')
                            ->lockForUpdate()
                            ->get()
                            ->each(fn (ApprovalRequest $r) => $r->update([
                                'status' => 'rejected',
                                'reason' => 'Kedaluwarsa: tidak ditanggapi dalam 3 hari.',
                                'reviewed_at' => now(),
                            ]));

                        $locked->update(['status' => 'rejected']);

                        ActivityLog::record(
                            'expire_pending_approval',
                            $locked->user,
                            $locked,
                            ['expired_after_days' => 3]
                        );

                        return $locked->fresh('user');
                    });

                    if (! $transaction) {
                        continue;
                    }

                    $expired++;
                    $requester = $transaction->user;
                    $nominal = 'Rp' . number_format(
                        (float) $transaction->amount, 0, ',', '.'
                    );

                    if ($requester) {
                        FamilyNotifier::eventToUsers(
                            collect([$requester])
                                ->merge(FamilyNotifier::parents($requester)),
                            new FamilyEvent(
                                'approval_expired',
                                'Pengajuan kedaluwarsa',
                                "Pengajuan {$nominal} dari {$requester->name} "
                                    . 'ditolak otomatis karena tidak ditanggapi '
                                    . 'dalam 3 hari. Saldo tidak terpotong dan '
                                    . 'reservasinya sudah dilepas.',
                                null,
                                ['transaction_id' => $transaction->id]
                            )
                        );
                    }
                }
            });

        $this->info("{$expired} pengajuan pending kedaluwarsa ditolak otomatis.");

        return self::SUCCESS;
    }
}
