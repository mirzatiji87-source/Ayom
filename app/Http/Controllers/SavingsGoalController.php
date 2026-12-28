<?php

namespace App\Http\Controllers;

use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Target tabungan remaja. Setoran mengurangi saldo belanja dompet
 * remaja dan tercatat sebagai transaksi transfer ke target, jadi
 * uang tidak tercipta dari ketiadaan dan tidak bisa minus.
 * Setoran menghormati reservasi pengajuan pending dan dompet beku.
 */
class SavingsGoalController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Remaja/TargetTabungan', [
            'goals' => $user->savingsGoals()
                ->with(['deposits' => fn ($q) => $q->latest()->limit(5)])
                ->latest()
                ->get(),
            'walletBalance' => (float) ($user->wallet?->balance ?? 0),
            'availableBalance' => (float) ($user->wallet?->availableBalance() ?? 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'target_amount' => ['required', 'numeric', 'min:1000'],
            'deadline' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $user = $request->user();
        SavingsGoal::create([
            'family_id' => $user->family_id,
            'user_id' => $user->id,
            'title' => $data['title'],
            'target_amount' => $data['target_amount'],
            'deadline' => $data['deadline'] ?? null,
            'status' => 'active',
        ]);

        return back()->with('success', 'Target tabungan dibuat. Semangat menabung!');
    }

    public function deposit(Request $request, SavingsGoal $goal): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1000'],
        ]);

        $user = $request->user();
        abort_unless((int) $goal->user_id === (int) $user->id, 403);
        $amount = (float) $data['amount'];

        $error = DB::transaction(function () use ($goal, $user, $amount): ?string {
            $lockedGoal = SavingsGoal::query()->lockForUpdate()->findOrFail($goal->id);
            if ($lockedGoal->status !== 'active') {
                return 'Target ini sudah tercapai.';
            }

            $wallet = $user->wallet()->lockForUpdate()->first();
            if (! $wallet) {
                return 'Dompetmu belum diatur. Hubungi keluarga.';
            }
            if ($wallet->isFrozen()) {
                return 'Dompetmu sedang dibekukan darurat. Uangmu aman; '
                    . 'hubungi keluarga untuk membuka bekukannya.';
            }
            // Saldo yang dipesan pengajuan pending tidak boleh ditabung.
            if (! $wallet->hasSufficientAvailableBalance($amount)) {
                return 'Saldo bebasmu tidak cukup untuk setoran ini.';
            }

            $remaining = (float) $lockedGoal->target_amount
                - (float) $lockedGoal->saved_amount;
            if ($amount > $remaining) {
                return 'Setoran melebihi sisa target (Rp'
                    . number_format($remaining, 0, ',', '.') . ').';
            }

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'family_id' => $user->family_id,
                'type' => 'transfer',
                'category' => 'lainnya',
                'amount' => $amount,
                'description' => 'Setoran target tabungan: ' . $lockedGoal->title,
                'status' => 'completed',
            ]);

            // Kurangi saldo belanja saja; setoran bukan belanja,
            // jadi tidak memakan limit harian/bulanan.
            $wallet->decrement('balance', $amount);

            SavingsDeposit::create([
                'savings_goal_id' => $lockedGoal->id,
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'amount' => $amount,
            ]);

            $lockedGoal->increment('saved_amount', $amount);
            $lockedGoal->refresh();
            if ((float) $lockedGoal->saved_amount >= (float) $lockedGoal->target_amount) {
                $lockedGoal->update(['status' => 'completed']);
            }

            return null;
        });

        if ($error !== null) {
            return back()->withErrors(['amount' => $error]);
        }

        return back()->with('success',
            'Setoran tercatat. Saldo belanjamu berkurang dan progres target bertambah.');
    }
}
