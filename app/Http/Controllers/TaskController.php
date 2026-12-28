<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\User;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function store(StoreTaskRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /*
         * Misi selalu tercatat di keluarga remaja penerimanya.
         * Untuk orang tua ini sama dengan keluarganya sendiri
         * (sudah divalidasi di StoreTaskRequest); untuk admin yang
         * membuat misi lintas keluarga, reward tetap diambil dari
         * pool keluarga remaja tersebut, bukan keluarga admin.
         */
        $assignee = User::findOrFail($request->validated('assigned_to'));

        $family = $assignee->family;

        if ($family && ($error = PlanLimits::limitError($family, 'tasks'))) {
            return back()->withErrors(['title' => $error])->withInput();
        }

        $task = Task::create($request->validated() + [
            'family_id' => $assignee->family_id,
            'created_by' => $actor->id,
        ]);

        ActivityLog::record('create_task', $actor, $task);

        return redirect()->back()->with('success', 'Misi berhasil dibuat.');
    }

    public function myTasks(): Response
    {
        /** @var User $actor */
        $actor = Auth::user();

        return Inertia::render('Remaja/Tasks', [
            'tasks' => $actor->tasksAssigned()
                ->latest()
                ->get(),
        ]);
    }
    public function familyIndex(): Response
    {
        /** @var User $actor */
        $actor = Auth::user();

        return Inertia::render('OrangTua/Tasks', [
            'tasks' => Task::inFamily($actor->family_id)
                ->with('assignee:id,name')
                ->latest()
                ->get(),

            'dependents' => User::where('family_id', $actor->family_id)
                ->where('role', 'remaja')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function submit(Task $task): RedirectResponse
    {
        abort_unless($task->assigned_to === Auth::id(), 403);

        try {
            $task->submit();
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            'Misi ditandai selesai, menunggu persetujuan.'
        );
    }

    public function approve(Task $task): RedirectResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        $this->authorizeOverTask($task);

        try {
            $task->approve($actor);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        ActivityLog::record(
            'approve_task',
            $actor,
            $task
        );

        return redirect()->back()->with(
            'success',
            'Misi disetujui, reward dikirim.'
        );
    }

    public function reject(Task $task): RedirectResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        $this->authorizeOverTask($task);

        try {
            $task->reject(
                $actor,
                request('reason')
            );
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            'Misi ditolak.'
        );
    }

    protected function authorizeOverTask(Task $task): void
    {
        /** @var User $actor */
        $actor = Auth::user();

        abort_unless(
            $actor->isAdmin() ||
            $actor->isGuardianOf($task->assignee),
            403,
            'Anda tidak berhak meninjau misi ini.'
        );
    }
}