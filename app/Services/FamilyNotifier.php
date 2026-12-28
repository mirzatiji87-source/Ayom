<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use App\Notifications\FamilyEvent;
use App\Notifications\WalletFrozen;
use Illuminate\Support\Facades\Notification;

/**
 * Mengirim notifikasi database ke orang tua dalam keluarga.
 * Ini notifikasi di dalam aplikasi Ayom (badge + daftar),
 * bukan WhatsApp/SMS/push ke HP.
 */
class FamilyNotifier
{
    public static function approvalRequested(Transaction $transaction, User $requester): void
    {
        $parents = self::parentsOf($requester);

        if ($parents->isNotEmpty()) {
            Notification::send(
                $parents,
                new ApprovalRequested($transaction, $requester)
            );
        }
    }

    public static function walletFrozen(User $member): void
    {
        $parents = self::parentsOf($member);

        if ($parents->isNotEmpty()) {
            Notification::send($parents, new WalletFrozen($member));
        }
    }

    /** Kirim peristiwa umum ke orang tua anggota ini. */
    public static function eventToParents(User $member, FamilyEvent $event): void
    {
        $parents = self::parentsOf($member);
        if ($parents->isNotEmpty()) {
            Notification::send($parents, $event);
        }
    }

    /** Kirim peristiwa umum ke pengguna tertentu (tanpa duplikat). */
    public static function eventToUsers($users, FamilyEvent $event): void
    {
        $users = collect($users)->filter()->unique('id')->values();
        if ($users->isNotEmpty()) {
            Notification::send($users, $event);
        }
    }

    public static function parents(User $member)
    {
        return self::parentsOf($member);
    }

    private static function parentsOf(User $member)
    {
        if (! $member->family_id) {
            return collect();
        }

        return User::query()
            ->where('family_id', $member->family_id)
            ->where('role', 'orang_tua')
            ->where('is_active', true)
            ->whereKeyNot($member->id)
            ->get();
    }
}
