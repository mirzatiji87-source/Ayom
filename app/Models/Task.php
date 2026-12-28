<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'family_id',
        'assigned_to',
        'created_by',
        'title',
        'description',
        'reward_amount',
        'status',
        'rejection_reason',
        'submitted_at',
        'reviewed_at',
        'reviewed_by',
        'due_date',
    ];

    protected $casts = [
        'reward_amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'due_date' => 'date',
    ];

    // ================= RELATIONS =================

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    // ================= SCOPES =================

    public function scopeInFamily($query, int $familyId)
    {
        return $query->where(function ($q) use ($familyId) {
            $q->where('family_id', $familyId)
                ->orWhereIn(
                    'assigned_to',
                    User::where('family_id', $familyId)->select('id')
                );
        });
    }
    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeSubmitted($query)
    {
        return $query->where('status', 'submitted');
    }

    public function scopeForAssignee($query, int $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    // ================= HELPERS =================

    /*
     * Semua transisi status misi mengunci baris misi dan memeriksa
     * ulang status di dalam transaksi DB, supaya aksi bersamaan
     * (misalnya approve dua kali) tidak bisa sama-sama lolos.
     */

    public function submit(): void
    {
        DB::transaction(function () {
            $task = static::query()->lockForUpdate()->findOrFail($this->id);

            if ($task->status !== 'open') {
                throw new \RuntimeException('Misi ini sudah tidak berstatus open.');
            }

            $task->update([
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            $this->refresh();
        });
    }

    public function approve(User $reviewer): void
    {
        DB::transaction(function () use ($reviewer) {
            $task = static::query()->lockForUpdate()->findOrFail($this->id);

            if ($task->status !== 'submitted') {
                throw new \RuntimeException('Misi belum disubmit atau sudah diproses sebelumnya.');
            }

            $family = $task->family()->lockForUpdate()->first();

            if (! $family || $family->balance < $task->reward_amount) {
                throw new \RuntimeException('Saldo keluarga tidak cukup untuk menyetujui misi ini.');
            }

            $wallet = $task->assignee?->wallet()->lockForUpdate()->first();

            if (! $wallet) {
                throw new \RuntimeException('Dompet remaja penerima reward tidak tersedia.');
            }

            $family->decrement('balance', $task->reward_amount);

            $task->update([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $wallet->increment('balance', $task->reward_amount);

            $task->transactions()->create([
                'user_id' => $task->assigned_to,
                'family_id' => $task->family_id,
                'type' => 'allowance',
                'category' => 'lainnya',
                'amount' => $task->reward_amount,
                'description' => 'Reward misi: ' . $task->title,
                'status' => 'completed',
                'approved_by' => $reviewer->id,
                'approved_at' => now(),
            ]);

            $this->refresh();
        });
    }

    public function reject(User $reviewer, ?string $reason = null): void
    {
        DB::transaction(function () use ($reviewer, $reason) {
            $task = static::query()->lockForUpdate()->findOrFail($this->id);

            /*
             * Misi yang sudah disetujui tidak boleh ditolak: reward
             * sudah terkirim dan statusnya adalah catatan final.
             */
            if (! in_array($task->status, ['open', 'submitted'], true)) {
                throw new \RuntimeException('Misi yang sudah diproses tidak dapat ditolak.');
            }

            $task->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->refresh();
        });
    }
}
