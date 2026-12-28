<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\FamilyNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WalletFreezeController extends Controller
{
    /**
     * Tombol darurat: lansia/remaja membekukan dompetnya sendiri.
     * Selama beku, transaksi keluar dan pembayaran tagihan
     * terblokir. Saldo tidak hilang dan tidak berpindah.
     */
    public function freeze(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $wallet = $actor->wallet;

        if (! $wallet) {
            return back()->withErrors([
                'amount' => 'Dompet Anda belum diatur. Hubungi keluarga Anda.',
            ]);
        }

        if (! $wallet->isFrozen()) {
            $wallet->update([
                'is_frozen' => true,
                'frozen_at' => now(),
                'frozen_by' => $actor->id,
            ]);

            ActivityLog::record('freeze_wallet', $actor, $wallet);
            FamilyNotifier::walletFrozen($actor);
        }

        return back()->with(
            'success',
            'Dompet Anda dibekukan. Uang Anda aman dan tidak bisa '
                . 'keluar sampai keluarga membuka bekukannya. '
                . 'Keluarga sudah diberi tahu.'
        );
    }

    /** Orang tua/admin membuka bekukan dompet anggota keluarga. */
    public function unfreeze(User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        abort_unless(
            $actor->isAdmin() || $actor->isGuardianOf($user),
            403,
            'Anda tidak berhak membuka bekukan dompet ini.'
        );

        $wallet = $user->wallet;

        if ($wallet && $wallet->isFrozen()) {
            $wallet->update([
                'is_frozen' => false,
                'frozen_at' => null,
                'frozen_by' => null,
            ]);

            ActivityLog::record('unfreeze_wallet', $actor, $wallet);
        }

        return back()->with(
            'success',
            "Bekukan dompet {$user->name} sudah dibuka."
        );
    }
}
