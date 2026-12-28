<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Family;
use App\Notifications\FamilyEvent;
use App\Services\FamilyNotifier;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aktivasi paket manual masa pilot: admin menyetujui/menolak
 * permintaan keluarga. Belum ada pembayaran otomatis; persetujuan
 * di sini mengaktifkan paket 1 bulan setelah pembayaran di luar
 * aplikasi dikonfirmasi admin.
 */
class PlanActivationController extends Controller
{
    public function index(): Response
    {
        $requests = Family::query()
            ->whereNotNull('requested_plan')
            ->with(['owner:id,name,email', 'planReviewer:id,name'])
            ->withCount('members')
            ->orderBy('plan_requested_at')
            ->get()
            ->map(fn (Family $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'owner' => $f->owner,
                'members_count' => $f->members_count,
                'current_plan' => PlanLimits::effectivePlan($f),
                'requested_plan' => $f->requested_plan,
                'requested_label' => PlanLimits::LABELS[$f->requested_plan] ?? $f->requested_plan,
                'plan_requested_at' => $f->plan_requested_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/PlanActivations', [
            'requests' => $requests,
        ]);
    }

    public function approve(Request $request, Family $family): RedirectResponse
    {
        abort_unless(
            in_array($family->requested_plan, [PlanLimits::KELUARGA, PlanLimits::PLUS], true),
            404,
            'Tidak ada permintaan aktivasi untuk keluarga ini.'
        );

        $plan = $family->requested_plan;
        $family->update([
            'plan' => $plan,
            'plan_expires_at' => now()->addMonth(),
            'requested_plan' => null,
            'plan_requested_at' => null,
            'plan_reviewed_by' => $request->user()->id,
            'plan_reviewed_at' => now(),
        ]);

        ActivityLog::record('approve_plan_activation', $request->user(), $family, [
            'plan' => $plan,
        ]);

        $this->notifyOwner($family, true, $plan);

        return back()->with('success',
            'Paket ' . PlanLimits::LABELS[$plan] . " untuk {$family->name} aktif 1 bulan.");
    }

    public function reject(Request $request, Family $family): RedirectResponse
    {
        abort_unless($family->requested_plan !== null, 404,
            'Tidak ada permintaan aktivasi untuk keluarga ini.');

        $plan = $family->requested_plan;
        $family->update([
            'requested_plan' => null,
            'plan_requested_at' => null,
            'plan_reviewed_by' => $request->user()->id,
            'plan_reviewed_at' => now(),
        ]);

        ActivityLog::record('reject_plan_activation', $request->user(), $family, [
            'plan' => $plan,
        ]);

        $this->notifyOwner($family, false, $plan);

        return back()->with('success',
            "Permintaan aktivasi {$family->name} ditolak. Paket keluarga tidak berubah.");
    }

    private function notifyOwner(Family $family, bool $approved, string $plan): void
    {
        $owner = $family->owner;
        if (! $owner) {
            return;
        }

        $label = PlanLimits::LABELS[$plan] ?? $plan;
        FamilyNotifier::eventToUsers([$owner], new FamilyEvent(
            $approved ? 'plan_activated' : 'plan_activation_rejected',
            $approved ? 'Paket keluarga aktif' : 'Permintaan paket ditolak',
            $approved
                ? "Paket {$label} keluarga Anda aktif selama 1 bulan."
                : "Permintaan aktivasi paket {$label} belum disetujui. "
                    . 'Paket keluarga Anda tidak berubah dan saldo tetap aman.',
            route('orang-tua.paket.index')
        ));
    }
}
