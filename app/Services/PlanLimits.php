<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Family;
use App\Models\Task;

/**
 * Satu tempat untuk semua aturan paket langganan Ayom.
 *
 * Prinsip: fitur keselamatan dasar (persetujuan transaksi, limit,
 * peringatan anti-penipuan, tombol darurat) gratis untuk semua.
 * Paket berbayar menjual kapasitas: jumlah anggota, tagihan,
 * misi, dan kontak tepercaya.
 */
class PlanLimits
{
    public const GRATIS = 'gratis';
    public const KELUARGA = 'keluarga';
    public const PLUS = 'plus';

    /** null berarti tanpa batas. */
    public const LIMITS = [
        self::GRATIS => [
            'members' => 3,
            'bills' => 3,
            'tasks' => 3,
            'trusted_contacts' => 3,
            'history_days' => 90,
        ],
        self::KELUARGA => [
            'members' => 6,
            'bills' => null,
            'tasks' => null,
            'trusted_contacts' => null,
            'history_days' => 730,
        ],
        self::PLUS => [
            'members' => 12,
            'bills' => null,
            'tasks' => null,
            'trusted_contacts' => null,
            'history_days' => 1825,
        ],
    ];

    public const PRICES = [
        self::GRATIS => 0,
        self::KELUARGA => 29000,
        self::PLUS => 49000,
    ];

    public const LABELS = [
        self::GRATIS => 'Gratis',
        self::KELUARGA => 'Keluarga',
        self::PLUS => 'Keluarga Plus',
    ];

    /**
     * Paket yang benar-benar berlaku saat ini, memperhitungkan
     * masa percobaan 14 hari dan masa tenggang 7 hari setelah
     * langganan berakhir. Lewat dari itu keluarga kembali ke
     * Gratis, tetapi saldo dan data tidak pernah dikunci/dihapus.
     */
    public static function effectivePlan(Family $family): string
    {
        if ($family->trial_ends_at && $family->trial_ends_at->isFuture()) {
            return self::KELUARGA;
        }

        $plan = $family->plan ?: self::GRATIS;

        if ($plan === self::GRATIS || ! isset(self::LIMITS[$plan])) {
            return self::GRATIS;
        }

        if (! $family->plan_expires_at) {
            return $plan;
        }

        // Masa tenggang 7 hari setelah tanggal berakhir.
        return $family->plan_expires_at->copy()->addDays(7)->isFuture()
            ? $plan
            : self::GRATIS;
    }

    public static function isTrial(Family $family): bool
    {
        return (bool) ($family->trial_ends_at && $family->trial_ends_at->isFuture());
    }

    public static function limit(Family $family, string $key): ?int
    {
        return self::LIMITS[self::effectivePlan($family)][$key] ?? null;
    }

    public static function usage(Family $family): array
    {
        return [
            'members' => $family->members()->where('is_active', true)->count(),
            'bills' => Bill::query()
                ->where('is_active', true)
                ->whereIn('user_id', $family->members()->select('id'))
                ->count(),
            'tasks' => Task::query()
                ->where('family_id', $family->id)
                ->whereIn('status', ['open', 'submitted'])
                ->count(),
            'trusted_contacts' => $family->trustedContacts()->count(),
        ];
    }

    /**
     * Pesan penolakan ramah bila batas paket sudah tercapai,
     * atau null bila masih boleh menambah.
     */
    public static function limitError(Family $family, string $key): ?string
    {
        $limit = self::limit($family, $key);

        if ($limit === null) {
            return null;
        }

        $used = self::usage($family)[$key] ?? 0;

        if ($used < $limit) {
            return null;
        }

        $label = self::LABELS[self::effectivePlan($family)];
        $what = [
            'members' => 'anggota keluarga',
            'bills' => 'tagihan aktif',
            'tasks' => 'misi aktif',
            'trusted_contacts' => 'kontak tepercaya',
        ][$key] ?? $key;

        return "Paket {$label} maksimal {$limit} {$what}. "
            . 'Naikkan paket keluarga untuk menambah lagi. '
            . 'Saldo dan data yang sudah ada tetap aman dan bisa dipakai.';
    }
}
