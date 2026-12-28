<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'owner_id',
        'balance',
        'plan',
        'plan_expires_at',
        'trial_ends_at',
        'requested_plan',
        'plan_requested_at',
        'plan_reviewed_by',
        'plan_reviewed_at',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'plan_expires_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'plan_requested_at' => 'datetime',
        'plan_reviewed_at' => 'datetime',
    ];

    // ================= RELATIONS =================

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function lansiaMembers(): HasMany
    {
        return $this->members()->where('role', 'lansia');
    }

    public function remajaMembers(): HasMany
    {
        return $this->members()->where('role', 'remaja');
    }

    public function orangTuaMembers(): HasMany
    {
        return $this->members()->where('role', 'orang_tua');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function trustedContacts(): HasMany
    {
        return $this->hasMany(TrustedContact::class);
    }

    public function planReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'plan_reviewed_by');
    }

    public function savingsGoals(): HasMany
    {
        return $this->hasMany(SavingsGoal::class);
    }

    public function memberInvitations(): HasMany
    {
        return $this->hasMany(MemberInvitation::class);
    }

    /** Paket yang berlaku saat ini (termasuk masa percobaan/tenggang). */
    public function effectivePlan(): string
    {
        return \App\Services\PlanLimits::effectivePlan($this);
    }

    // ================= HELPERS =================

    public function topUp(float $amount): void
    {
        $this->increment('balance', $amount);
    }

    public function hasSufficientBalance(float $amount): bool
    {
        return $this->balance >= $amount;
    }
}
