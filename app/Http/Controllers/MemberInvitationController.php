<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\MemberInvitation;
use App\Models\User;
use App\Models\Wallet;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Undangan anggota keluarga dengan token.
 *
 * Orang tua membuat undangan; anggota menerima lewat tautan dan
 * mengatur kata sandinya sendiri, jadi orang tua tidak lagi
 * membuatkan kata sandi untuk anggota. Pengiriman email memakai
 * mailer yang dikonfigurasi (log/array di lokal); pengiriman
 * sungguhan menunggu SMTP produksi. Tautan juga ditampilkan sekali
 * ke orang tua agar bisa diteruskan manual selama masa pilot.
 * Pengguna lama yang belum verifikasi email TIDAK dikunci.
 */
class MemberInvitationController extends Controller
{
    public function index(): Response
    {
        $actor = Auth::user();
        $family = $actor->family;
        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        return Inertia::render('OrangTua/UndanganAnggota', [
            'invitations' => $family->memberInvitations()
                ->latest()
                ->get(['id', 'name', 'email', 'role', 'expires_at',
                    'accepted_at', 'created_at']),
            'emailVerified' => $actor->hasVerifiedEmail(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'in:lansia,remaja'],
        ]);

        $actor = $request->user();
        $family = $actor->family;
        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        // Anggota aktif + undangan yang masih berlaku tidak boleh
        // melewati batas paket.
        $limit = PlanLimits::limit($family, 'members');
        if ($limit !== null) {
            $pending = $family->memberInvitations()
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->count();
            $used = PlanLimits::usage($family)['members'] + $pending;
            if ($used >= $limit) {
                return back()->withErrors(['name' =>
                    PlanLimits::limitError($family, 'members')
                    ?? 'Batas anggota paket sudah tercapai (termasuk undangan yang menunggu).',
                ])->withInput();
            }
        }

        $token = Str::random(64);
        $invitation = MemberInvitation::create([
            'family_id' => $family->id,
            'invited_by' => $actor->id,
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'role' => $data['role'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        $url = route('invitations.accept', ['token' => $token]);

        // Mailer lokal adalah log/array; email sungguhan menunggu
        // SMTP produksi. Kegagalan kirim tidak membatalkan undangan.
        try {
            Mail::raw(
                "Halo {$data['name']}, Anda diundang bergabung ke keluarga "
                . "{$family->name} di Ayom sebagai {$data['role']}. "
                . "Buka tautan ini dalam 7 hari untuk mengatur kata sandi Anda: {$url}",
                fn ($message) => $message
                    ->to($data['email'])
                    ->subject('Undangan bergabung ke Ayom')
            );
        } catch (\Throwable $e) {
            report($e);
        }

        ActivityLog::record('invite_member', $actor, $invitation, [
            'role' => $data['role'],
        ]);

        return back()
            ->with('success',
                'Undangan dibuat dan berlaku 7 hari. Pengiriman email '
                . 'sungguhan menunggu SMTP produksi; teruskan tautan ini '
                . 'manual ke anggota: ' . $url)
            ->with('invitation_url', $url);
    }

    public function acceptForm(string $token): Response
    {
        $invitation = $this->findByToken($token);

        return Inertia::render('Auth/TerimaUndangan', [
            'token' => $token,
            'valid' => $invitation !== null && $invitation->isUsable(),
            'name' => $invitation?->name,
            'email' => $invitation?->email,
            'role' => $invitation?->role,
            'familyName' => $invitation?->family?->name,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $result = DB::transaction(function () use ($token, $data): array {
            $invitation = MemberInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if (! $invitation || ! $invitation->isUsable()) {
                return ['error' => 'Tautan undangan tidak berlaku atau sudah kedaluwarsa.'];
            }

            if (User::where('email', $invitation->email)->exists()) {
                return ['error' => 'Email ini sudah terdaftar di Ayom.'];
            }

            $family = $invitation->family;
            if ($family && ($error = PlanLimits::limitError($family, 'members'))) {
                return ['error' => $error];
            }

            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => Hash::make($data['password']),
                'role' => $invitation->role,
                'family_id' => $invitation->family_id,
                'created_by' => $invitation->invited_by,
                'is_active' => true,
                'life_status' => 'alive',
            ]);
            // Menerima tautan undangan membuktikan akses ke email itu.
            $user->forceFill(['email_verified_at' => now()])->save();

            Wallet::create([
                'user_id' => $user->id,
                'daily_limit' => 50000,
                'monthly_limit' => 1000000,
                'approval_threshold' => 100000,
            ]);

            $invitation->update([
                'accepted_at' => now(),
                'accepted_user_id' => $user->id,
            ]);

            ActivityLog::record('accept_invitation', $user, $invitation);

            return ['user' => $user];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['password' => $result['error']]);
        }

        Auth::login($result['user']);

        return redirect(route('dashboard', absolute: false))
            ->with('success', 'Selamat datang di Ayom! Akun Anda sudah aktif.');
    }

    private function findByToken(string $token): ?MemberInvitation
    {
        return MemberInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->with('family:id,name')
            ->first();
    }
}
