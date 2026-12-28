<?php

namespace App\Notifications;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Notifications\Notification;

class ApprovalRequested extends Notification
{
    public function __construct(
        public Transaction $transaction,
        public User $requester,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $jenis = $this->transaction->type === 'bill_payment'
            ? 'pembayaran tagihan'
            : 'belanja';

        return [
            'kind' => 'approval_requested',
            'title' => 'Ada permintaan persetujuan',
            'message' => "{$this->requester->name} mengajukan {$jenis} "
                . 'Rp' . number_format((float) $this->transaction->amount, 0, ',', '.')
                . ' dan menunggu persetujuan Anda.',
            'transaction_id' => $this->transaction->id,
            'requester_id' => $this->requester->id,
            'amount' => (float) $this->transaction->amount,
            'risk_flag' => (bool) $this->transaction->risk_flag,
            'risk_reason' => $this->transaction->risk_reason,
            'url' => route('orang-tua.approval-center'),
        ];
    }
}
