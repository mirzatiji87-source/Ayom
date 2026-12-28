<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Bill;
use App\Models\Family;
use App\Models\MemberInvitation;
use App\Models\SavingsGoal;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fase 3: aktivasi paket admin, batas riwayat, kedaluwarsa
 * pending 3 hari, auto-pay tagihan, simulasi penipuan, target
 * tabungan, laporan mingguan, undangan anggota.
 */
class PhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    private int $counter = 0;

    private function makeFamily(array $attrs = []): Family
    {
        return Family::create(array_merge([
            'name' => 'Keluarga Uji',
            'balance' => 1_000_000,
            'plan' => 'gratis',
        ], $attrs));
    }

    private function makeUser(string $role, ?Family $family = null, ?array $wallet = null): User
    {
        $this->counter++;
        $user = User::create([
            'name' => 'Pengguna ' . $this->counter,
            'email' => 'pengguna' . $this->counter . '@test.id',
            'password' => 'password',
            'role' => $role,
            'family_id' => $family?->id,
            'is_active' => true,
            'life_status' => 'alive',
        ]);
        if ($wallet !== null) {
            Wallet::create(array_merge([
                'user_id' => $user->id,
                'balance' => 1_000_000,
                'daily_limit' => 5_000_000,
                'monthly_limit' => 10_000_000,
                'approval_threshold' => 100_000,
            ], $wallet));
        }

        return $user->fresh();
    }

    private function familyWithMembers(array $familyAttrs = []): array
    {
        $family = $this->makeFamily($familyAttrs);
        $parent = $this->makeUser('orang_tua', $family);
        $family->update(['owner_id' => $parent->id]);
        $elder = $this->makeUser('lansia', $family, []);
        $teen = $this->makeUser('remaja', $family, []);

        return [$family->fresh(), $parent, $elder, $teen];
    }

    private function makeBill(User $owner, User $creator, array $attrs = []): Bill
    {
        return Bill::create(array_merge([
            'user_id' => $owner->id,
            'created_by' => $creator->id,
            'name' => 'Listrik',
            'category' => 'listrik',
            'amount' => 100_000,
            'frequency' => 'monthly',
            'next_due_date' => now()->toDateString(),
            'auto_pay' => true,
            'is_active' => true,
        ], $attrs));
    }

    // ===== 1. ADMIN AKTIVASI PAKET =====

    public function test_admin_menyetujui_aktivasi_paket_satu_bulan(): void
    {
        [$family, $parent] = $this->familyWithMembers([
            'requested_plan' => 'keluarga',
            'plan_requested_at' => now(),
        ]);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.plan-activations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/PlanActivations')
                ->has('requests', 1));

        $this->actingAs($admin)
            ->put(route('admin.plan-activations.approve', $family))
            ->assertSessionHas('success');

        $family->refresh();
        $this->assertSame('keluarga', $family->plan);
        $this->assertNull($family->requested_plan);
        $this->assertSame($admin->id, $family->plan_reviewed_by);
        $this->assertNotNull($family->plan_reviewed_at);
        $this->assertTrue($family->plan_expires_at->between(
            now()->addDays(27), now()->addDays(32)
        ));
        $this->assertSame(1, $parent->notifications()->count());
    }

    public function test_admin_menolak_aktivasi_paket_tidak_mengubah_paket(): void
    {
        [$family] = $this->familyWithMembers(['requested_plan' => 'plus']);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->put(route('admin.plan-activations.reject', $family))
            ->assertSessionHas('success');

        $family->refresh();
        $this->assertSame('gratis', $family->plan);
        $this->assertNull($family->requested_plan);
        $this->assertSame($admin->id, $family->plan_reviewed_by);
    }

    public function test_orang_tua_tidak_bisa_aktivasi_paket_sendiri(): void
    {
        [$family, $parent] = $this->familyWithMembers(['requested_plan' => 'plus']);

        $this->actingAs($parent)
            ->put(route('admin.plan-activations.approve', $family))
            ->assertForbidden();

        $this->assertSame('gratis', $family->fresh()->plan);
    }

    // ===== 2. BATAS RIWAYAT =====

    public function test_riwayat_gratis_hanya_90_hari_data_lama_tidak_dihapus(): void
    {
        [, , $elder] = $this->familyWithMembers();
        $old = Transaction::create([
            'user_id' => $elder->id, 'family_id' => $elder->family_id,
            'type' => 'expense', 'category' => 'makanan', 'amount' => 10_000,
            'status' => 'completed',
        ]);
        $old->forceFill(['created_at' => now()->subDays(120)])->save();
        Transaction::create([
            'user_id' => $elder->id, 'family_id' => $elder->family_id,
            'type' => 'expense', 'category' => 'makanan', 'amount' => 20_000,
            'status' => 'completed',
        ]);

        $this->actingAs($elder)
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('historyDays', 90)
                ->where('hiddenCount', 1)
                ->has('transactions.data', 1));

        $this->assertDatabaseHas('transactions', ['id' => $old->id]);
    }

    public function test_riwayat_paket_keluarga_dua_tahun(): void
    {
        [, , $elder] = $this->familyWithMembers(['plan' => 'keluarga']);
        $old = Transaction::create([
            'user_id' => $elder->id, 'family_id' => $elder->family_id,
            'type' => 'expense', 'category' => 'makanan', 'amount' => 10_000,
            'status' => 'completed',
        ]);
        $old->forceFill(['created_at' => now()->subDays(120)])->save();

        $this->actingAs($elder)
            ->get(route('transactions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('historyDays', 730)
                ->where('hiddenCount', 0)
                ->has('transactions.data', 1));
    }

    // ===== 3. KEDALUWARSA PENDING =====

    public function test_pending_lebih_dari_tiga_hari_ditolak_otomatis_dan_reservasi_lepas(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $tx = Transaction::create([
            'user_id' => $elder->id, 'family_id' => $elder->family_id,
            'type' => 'expense', 'category' => 'belanja', 'amount' => 900_000,
            'status' => 'pending',
        ]);
        $tx->forceFill(['created_at' => now()->subDays(4)])->save();
        $approval = ApprovalRequest::create([
            'transaction_id' => $tx->id, 'requested_by' => $elder->id,
            'status' => 'pending',
        ]);
        $this->assertSame(100_000.0, $elder->wallet->availableBalance());

        Artisan::call('ayom:expire-pending-approvals');

        $this->assertSame('rejected', $tx->fresh()->status);
        $this->assertSame('rejected', $approval->fresh()->status);
        $this->assertSame(1_000_000.0, $elder->wallet->fresh()->availableBalance());
        $this->assertSame(1, $elder->notifications()->count());
        $this->assertSame(1, $parent->notifications()->count());

        // Idempoten: jalan kedua tidak menambah notifikasi.
        Artisan::call('ayom:expire-pending-approvals');
        $this->assertSame(1, $elder->notifications()->count());
    }

    public function test_pending_baru_tidak_dikedaluwarsakan(): void
    {
        [, , $elder] = $this->familyWithMembers();
        $tx = Transaction::create([
            'user_id' => $elder->id, 'family_id' => $elder->family_id,
            'type' => 'expense', 'category' => 'belanja', 'amount' => 200_000,
            'status' => 'pending',
        ]);

        Artisan::call('ayom:expire-pending-approvals');

        $this->assertSame('pending', $tx->fresh()->status);
    }

    // ===== 4. AUTO-PAY TAGIHAN =====

    public function test_auto_pay_tagihan_jatuh_tempo_terbayar_dan_notifikasi(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $bill = $this->makeBill($elder, $parent);

        Artisan::call('ayom:process-auto-pay-bills');

        $bill->refresh();
        $this->assertNotNull($bill->last_paid_at);
        $this->assertTrue($bill->next_due_date->gt(now()->startOfDay()));
        $this->assertSame(900_000.0, (float) $elder->wallet->fresh()->balance);
        $this->assertDatabaseHas('transactions', [
            'bill_id' => $bill->id, 'type' => 'bill_payment',
            'status' => 'completed', 'payment_mode' => 'simulation',
        ]);
        $this->assertGreaterThanOrEqual(1, $parent->notifications()->count());

        // Jalan kedua tidak membayar lagi (anti-bayar-berulang).
        Artisan::call('ayom:process-auto-pay-bills');
        $this->assertSame(1, Transaction::where('bill_id', $bill->id)->count());
        $this->assertSame(900_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_auto_pay_saldo_kurang_hanya_pengingat_sekali_sehari(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $elder->wallet->update(['balance' => 50_000]);
        $bill = $this->makeBill($elder, $parent);

        Artisan::call('ayom:process-auto-pay-bills');
        Artisan::call('ayom:process-auto-pay-bills');

        $this->assertNull($bill->fresh()->last_paid_at);
        $this->assertSame(50_000.0, (float) $elder->wallet->fresh()->balance);
        $this->assertSame(0, Transaction::where('bill_id', $bill->id)->count());
        $this->assertSame(1, $parent->notifications()->count());
    }

    public function test_auto_pay_dompet_beku_ditunda(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $elder->wallet->update(['is_frozen' => true, 'frozen_at' => now()]);
        $bill = $this->makeBill($elder, $parent);

        Artisan::call('ayom:process-auto-pay-bills');

        $this->assertNull($bill->fresh()->last_paid_at);
        $this->assertSame(1_000_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_tagihan_tanpa_auto_pay_tidak_dibayar_otomatis(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $bill = $this->makeBill($elder, $parent, ['auto_pay' => false]);

        Artisan::call('ayom:process-auto-pay-bills');

        $this->assertNull($bill->fresh()->last_paid_at);
    }

    public function test_auto_pay_menghormati_batas_tagihan_paket_gratis(): void
    {
        [, $parent, $elder] = $this->familyWithMembers();
        $bills = collect(range(1, 4))->map(
            fn () => $this->makeBill($elder, $parent)
        );

        Artisan::call('ayom:process-auto-pay-bills');

        $this->assertSame(3, $bills->filter(
            fn (Bill $b) => $b->fresh()->last_paid_at !== null
        )->count());
        $this->assertNull($bills[3]->fresh()->last_paid_at);
    }

    // ===== 5 & 6. SIMULASI + TARGET TABUNGAN =====

    public function test_halaman_simulasi_penipuan_terbuka_untuk_remaja(): void
    {
        [, , , $teen] = $this->familyWithMembers();

        $this->actingAs($teen)
            ->get(route('remaja.simulasi-penipuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Remaja/SimulasiPenipuan'));
    }

    public function test_target_tabungan_setoran_mengurangi_saldo_dan_tercatat(): void
    {
        [, $parent, , $teen] = $this->familyWithMembers();

        $this->actingAs($teen)->post(route('remaja.target-tabungan.store'), [
            'title' => 'Sepatu futsal',
            'target_amount' => 300_000,
            'deadline' => now()->addMonth()->toDateString(),
        ])->assertSessionHas('success');

        $goal = SavingsGoal::firstOrFail();
        $this->actingAs($teen)
            ->post(route('remaja.target-tabungan.deposit', $goal), [
                'amount' => 100_000,
            ])->assertSessionHas('success');

        $goal->refresh();
        $this->assertSame(100_000.0, (float) $goal->saved_amount);
        $this->assertSame(900_000.0, (float) $teen->wallet->fresh()->balance);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $teen->id, 'type' => 'transfer',
            'amount' => 100_000, 'status' => 'completed',
        ]);
        $this->assertDatabaseHas('savings_deposits', [
            'savings_goal_id' => $goal->id, 'amount' => 100_000,
        ]);

        // Orang tua melihat progres di Guardian View.
        $this->actingAs($parent)
            ->get(route('orang-tua.guardian-view.show', $teen))
            ->assertInertia(fn (Assert $page) => $page
                ->has('savingsGoals', 1)
                ->where('savingsGoals.0.title', 'Sepatu futsal'));
    }

    public function test_setoran_melebihi_saldo_bebas_ditolak_tidak_minus(): void
    {
        [, , , $teen] = $this->familyWithMembers();
        // Reservasi pending 900rb membuat saldo bebas hanya 100rb.
        Transaction::create([
            'user_id' => $teen->id, 'family_id' => $teen->family_id,
            'type' => 'expense', 'category' => 'belanja', 'amount' => 900_000,
            'status' => 'pending',
        ]);
        $goal = SavingsGoal::create([
            'family_id' => $teen->family_id, 'user_id' => $teen->id,
            'title' => 'HP', 'target_amount' => 2_000_000, 'status' => 'active',
        ]);

        $this->actingAs($teen)
            ->post(route('remaja.target-tabungan.deposit', $goal), [
                'amount' => 200_000,
            ])->assertSessionHasErrors('amount');

        $this->assertSame(1_000_000.0, (float) $teen->wallet->fresh()->balance);
        $this->assertSame(0.0, (float) $goal->fresh()->saved_amount);
    }

    public function test_target_tercapai_status_completed(): void
    {
        [, , , $teen] = $this->familyWithMembers();
        $goal = SavingsGoal::create([
            'family_id' => $teen->family_id, 'user_id' => $teen->id,
            'title' => 'Buku', 'target_amount' => 50_000, 'status' => 'active',
        ]);

        $this->actingAs($teen)
            ->post(route('remaja.target-tabungan.deposit', $goal), [
                'amount' => 50_000,
            ])->assertSessionHas('success');

        $this->assertSame('completed', $goal->fresh()->status);
    }

    // ===== 7. LAPORAN MINGGUAN =====

    public function test_laporan_mingguan_terkunci_di_paket_gratis(): void
    {
        [, $parent] = $this->familyWithMembers();

        $this->actingAs($parent)
            ->get(route('orang-tua.laporan-mingguan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrangTua/LaporanMingguan')
                ->where('locked', true)
                ->where('report', null));
    }

    public function test_laporan_mingguan_paket_keluarga_berisi_ringkasan(): void
    {
        [$family, $parent, $elder, $teen] = $this->familyWithMembers([
            'plan' => 'keluarga',
        ]);
        Transaction::create([
            'user_id' => $elder->id, 'family_id' => $family->id,
            'type' => 'expense', 'category' => 'makanan', 'amount' => 50_000,
            'status' => 'completed', 'risk_flag' => true,
        ]);
        Transaction::create([
            'user_id' => $elder->id, 'family_id' => $family->id,
            'type' => 'bill_payment', 'category' => 'tagihan',
            'amount' => 100_000, 'status' => 'completed',
        ]);
        Task::create([
            'family_id' => $family->id, 'assigned_to' => $teen->id,
            'created_by' => $parent->id, 'title' => 'Bantu nenek',
            'reward_amount' => 10_000, 'status' => 'approved',
            'reviewed_at' => now(),
        ]);

        $this->actingAs($parent)
            ->get(route('orang-tua.laporan-mingguan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locked', false)
                ->where('report.total_expense', 50_000)
                ->where('report.bills_paid_count', 1)
                ->where('report.risk_warnings', 1)
                ->where('report.tasks_completed', 1)
                ->has('report.per_member', 1)
                ->has('report.per_category', 1));
    }

    // ===== 8. UNDANGAN + VERIFIKASI EMAIL =====

    public function test_undangan_anggota_diterima_dan_atur_sandi_sendiri(): void
    {
        Mail::fake();
        [$family, $parent] = $this->familyWithMembers(['plan' => 'keluarga']);

        $response = $this->actingAs($parent)
            ->post(route('orang-tua.undangan.store'), [
                'name' => 'Adik Baru',
                'email' => 'adik@test.id',
                'role' => 'remaja',
            ])->assertSessionHas('success');

        $url = session('invitation_url');
        $this->assertNotEmpty($url);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertDatabaseHas('member_invitations', [
            'email' => 'adik@test.id', 'family_id' => $family->id,
        ]);
        // Token asli tidak tersimpan di database.
        $this->assertDatabaseMissing('member_invitations', [
            'token_hash' => $token,
        ]);

        auth()->logout();
        $this->get(route('invitations.accept', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/TerimaUndangan')
                ->where('valid', true));

        $this->post(route('invitations.accept.store', $token), [
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'adik@test.id')->firstOrFail();
        $this->assertSame('remaja', $user->role);
        $this->assertSame($family->id, $user->family_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->wallet);
        $this->assertNotNull(
            MemberInvitation::firstOrFail()->accepted_at
        );

        // Token yang sama tidak bisa dipakai dua kali.
        auth()->logout();
        $this->post(route('invitations.accept.store', $token), [
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('password');
    }

    public function test_undangan_melewati_batas_anggota_gratis_ditolak(): void
    {
        Mail::fake();
        [, $parent] = $this->familyWithMembers(); // gratis, sudah 3 anggota

        $this->actingAs($parent)
            ->post(route('orang-tua.undangan.store'), [
                'name' => 'Keempat',
                'email' => 'keempat@test.id',
                'role' => 'remaja',
            ])->assertSessionHasErrors('name');

        $this->assertSame(0, MemberInvitation::count());
    }

    public function test_pengguna_lama_belum_verifikasi_tidak_dikunci(): void
    {
        [, $parent] = $this->familyWithMembers();
        $this->assertNull($parent->email_verified_at);

        $this->actingAs($parent)
            ->get(route('orang-tua.dashboard'))
            ->assertOk();
        $this->actingAs($parent)
            ->get(route('orang-tua.undangan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('emailVerified', false));
    }
}
