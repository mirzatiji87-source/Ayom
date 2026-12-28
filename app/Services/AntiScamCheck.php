<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\TrustedContact;
use App\Models\User;

/**
 * Penilaian sederhana transaksi tidak biasa untuk peringatan
 * anti-penipuan. Ayom tidak punya field penerima transfer, jadi
 * penilaian memakai yang benar-benar ada: nominal dibanding
 * kebiasaan anggota, kategori yang belum pernah dipakai, dan
 * kata-kata khas penipuan pada keterangan. Keterangan yang
 * menyebut kontak tepercaya keluarga menenangkan penilaian
 * kategori baru.
 */
class AntiScamCheck
{
    private const SUSPICIOUS_WORDS = [
        'kode otp', 'otp', 'hadiah', 'undian', 'transfer cepat',
        'akun diblokir', 'rekening diblokir', 'pinjaman online',
        'jangan bilang', 'rahasia', 'biaya admin hadiah',
    ];

    /**
     * @return array{flag: bool, reason: ?string, trusted_contact_id: ?int}
     */
    public static function assess(
        User $user,
        float $amount,
        string $category,
        ?string $description
    ): array {
        $description = trim((string) $description);
        $lower = mb_strtolower($description);

        $trustedContact = null;
        if ($user->family_id && $description !== '') {
            $trustedContact = TrustedContact::query()
                ->where('family_id', $user->family_id)
                ->get()
                ->first(fn (TrustedContact $contact) => $contact->name !== ''
                    && str_contains($lower, mb_strtolower($contact->name)));
        }

        foreach (self::SUSPICIOUS_WORDS as $word) {
            if ($lower !== '' && str_contains($lower, $word)) {
                return [
                    'flag' => true,
                    'reason' => 'Keterangan transaksi mengandung kata yang sering '
                        . 'dipakai penipu ("' . $word . '").',
                    'trusted_contact_id' => $trustedContact?->id,
                ];
            }
        }

        $history = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereIn('status', ['completed', 'pending'])
            ->latest()
            ->limit(20)
            ->get(['amount', 'category']);

        if ($history->count() >= 3) {
            $average = (float) $history->avg('amount');

            if ($average > 0 && $amount >= 50000 && $amount >= $average * 3) {
                return [
                    'flag' => true,
                    'reason' => 'Nominal ini jauh lebih besar dari belanja '
                        . 'biasanya (rata-rata sekitar Rp'
                        . number_format($average, 0, ',', '.') . ').',
                    'trusted_contact_id' => $trustedContact?->id,
                ];
            }
        }

        $knownCategories = $history->pluck('category')->unique();

        if (
            $history->count() >= 3
            && ! $knownCategories->contains($category)
            && $amount >= 100000
            && ! $trustedContact
        ) {
            return [
                'flag' => true,
                'reason' => 'Kategori belanja ini belum pernah dipakai '
                    . 'sebelumnya dan nominalnya cukup besar.',
                'trusted_contact_id' => null,
            ];
        }

        return [
            'flag' => false,
            'reason' => null,
            'trusted_contact_id' => $trustedContact?->id,
        ];
    }
}
