<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\SavingsGoal;
use App\Models\Task;
use App\Models\Transaction;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Laporan keluarga mingguan di dalam aplikasi (paket Keluarga/Plus).
 * Paket Gratis melihat ajakan naik paket, datanya tidak dihitung.
 */
class WeeklyReportController extends Controller
{
    public function index(): Response
    {
        $actor = Auth::user();
        $family = $actor->family;
        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        $plan = PlanLimits::effectivePlan($family);
        if ($plan === PlanLimits::GRATIS) {
            return Inertia::render('OrangTua/LaporanMingguan', [
                'locked' => true,
                'currentPlan' => $plan,
                'report' => null,
            ]);
        }

        $from = now()->subDays(7);
        $tx = Transaction::query()
            ->where('family_id', $family->id)
            ->where('created_at', '>=', $from);

        $completed = (clone $tx)->where('status', 'completed');

        $perMember = (clone $completed)
            ->whereIn('type', ['expense', 'bill_payment'])
            ->with('user:id,name,role')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($rows) => [
                'name' => $rows->first()->user?->name ?? 'Anggota',
                'role' => $rows->first()->user?->role,
                'total' => (float) $rows->sum('amount'),
                'count' => $rows->count(),
            ])->values();

        $perCategory = (clone $completed)
            ->where('type', 'expense')
            ->selectRaw('category, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => [
                'category' => $r->category,
                'total' => (float) $r->total,
                'count' => (int) $r->count,
            ]);

        $approvals = ApprovalRequest::query()
            ->whereHas('requester', fn ($q) => $q->where('family_id', $family->id))
            ->where('reviewed_at', '>=', $from)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $report = [
            'period_from' => $from->toDateString(),
            'period_to' => now()->toDateString(),
            'total_expense' => (float) (clone $completed)
                ->where('type', 'expense')->sum('amount'),
            'bills_paid_count' => (clone $completed)
                ->where('type', 'bill_payment')->count(),
            'bills_paid_total' => (float) (clone $completed)
                ->where('type', 'bill_payment')->sum('amount'),
            'risk_warnings' => (clone $tx)->where('risk_flag', true)->count(),
            'approvals_approved' => (int) ($approvals['approved'] ?? 0),
            'approvals_rejected' => (int) ($approvals['rejected'] ?? 0),
            'tasks_completed' => Task::query()
                ->where('family_id', $family->id)
                ->where('status', 'approved')
                ->where('reviewed_at', '>=', $from)
                ->count(),
            'per_member' => $perMember,
            'per_category' => $perCategory,
            'savings_goals' => SavingsGoal::query()
                ->where('family_id', $family->id)
                ->with('user:id,name')
                ->latest()
                ->get(['id', 'user_id', 'title', 'target_amount',
                    'saved_amount', 'deadline', 'status']),
        ];

        return Inertia::render('OrangTua/LaporanMingguan', [
            'locked' => false,
            'currentPlan' => $plan,
            'report' => $report,
        ]);
    }
}
