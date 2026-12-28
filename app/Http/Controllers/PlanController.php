<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(): Response
    {
        /** @var User $actor */
        $actor = Auth::user();
        $family = $actor->family;

        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        return Inertia::render('OrangTua/Paket', [
            'currentPlan' => PlanLimits::effectivePlan($family),
            'storedPlan' => $family->plan ?: PlanLimits::GRATIS,
            'isTrial' => PlanLimits::isTrial($family),
            'trialEndsAt' => $family->trial_ends_at?->toDateString(),
            'planExpiresAt' => $family->plan_expires_at?->toDateString(),
            'requestedPlan' => $family->requested_plan,
            'usage' => PlanLimits::usage($family),
            'limits' => PlanLimits::LIMITS[PlanLimits::effectivePlan($family)],
            'trustedContacts' => $family->trustedContacts()
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'note']),
        ]);
    }

    /**
     * Permintaan aktivasi paket secara manual untuk masa pilot.
     * Pembayaran langganan sungguhan belum disambungkan, jadi
     * Ayom tidak menagih uang di sini; admin mengonfirmasi dan
     * mengaktifkan paket setelah pembayaran di luar aplikasi.
     */
    public function requestActivation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'in:keluarga,plus'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $family = $actor->family;

        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        $family->update([
            'requested_plan' => $data['plan'],
            'plan_requested_at' => now(),
        ]);

        ActivityLog::record('request_plan_activation', $actor, $family, [
            'requested_plan' => $data['plan'],
        ]);

        $label = PlanLimits::LABELS[$data['plan']];

        return back()->with(
            'success',
            "Permintaan aktivasi paket {$label} tercatat. "
                . 'Pembayaran langganan otomatis belum tersedia; '
                . 'tim Ayom akan mengonfirmasi secara manual. '
                . 'Belum ada uang yang ditagih dari aplikasi ini.'
        );
    }
}
