<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Bill;
use App\Models\Family;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test integritas aliran uang Ayom: reservasi transaksi pending,
 * idempotency top-up, pencegahan pembayaran/reward dobel, dan
 * otorisasi lintas keluarga.
 */
class MoneyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private int $emailCounter = 0;

    private function makeFamily(float $balance = 0): Family
    {
        return Family::create([
            'name' => 'Keluarga Uji',
            'balance' => $balance,
        ]);
    }

    private function makeUser(
        string $role,
        ?Family $family,
        ?array $wallet = null
    ): User {
        $this->emailCounter++;

        $user = User::create([
            'name' => 'Pengguna ' . $role . ' ' . $this->emailCounter,
            'email' => $role . $this->emailCounter . '@test.id',
            'password' => 'password',
            'role' => $role,
            'family_id' => $family?->id,
            'is_active' => true,
            'life_status' => 'alive',
        ]);

        if ($wallet !== null) {
            Wallet::create(array_merge([
                'user_id' => $user->id,
                'balance' => 0,
                'daily_limit' => 500_000,
                'monthly_limit' => 5_000_000,
                'approval_threshold' => 100_000,
            ], $wallet));
        }

        return $user->fresh();
    }

    /** Keluarga dengan orang tua + lansia berdompet. */
    private function makeScenario(array $wallet = [], float $pool = 0): array
    {
        $family = $this->makeFamily($pool);
        $parent = $this->makeUser('orang_tua', $family);
        $elder = $this->makeUser('lansia', $family, array_merge([
            'balance' => 1_000_000,
        ], $wallet));

        return [$family, $parent, $elder];
    }

    private function spend(User $user, float $amount)
    {
        return $this->actingAs($user)->post(route('transactions.store'), [
            'amount' => $amount,
            'category' => 'belanja',
            'description' => 'Belanja uji',
        ]);
    }

    // ================= TOP-UP MIDTRANS =================

    private function midtransWebhook(string $orderId, string $grossAmount)
    {
        config(['midtrans.server_key' => 'server-key-uji']);

        return $this->postJson(route('midtrans.notification'), [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'signature_key' => hash(
                'sha512',
                $orderId . '200' . $grossAmount . 'server-key-uji'
            ),
        ]);
    }

    public function test_topup_webhook_berulang_tidak_mengkredit_saldo_dua_kali(): void
    {
        [$family, $parent] = $this->makeScenario([], 50_000);

        Transaction::create([
            'midtrans_order_id' => 'TOPUP-UJI-1',
            'user_id' => $parent->id,
            'family_id' => $family->id,
            'type' => 'topup',
            'category' => 'lainnya',
            'amount' => 100_000,
            'status' => 'pending',
        ]);

        $this->midtransWebhook('TOPUP-UJI-1', '100000.00')->assertOk();
        // Webhook yang sama datang lagi (retry Midtrans / verify bersamaan).
        $this->midtransWebhook('TOPUP-UJI-1', '100000.00')->assertOk();

        $this->assertSame(150_000.0, (float) $family->fresh()->balance);
        $this->assertSame(
            'completed',
            Transaction::where('midtrans_order_id', 'TOPUP-UJI-1')->value('status')
        );
    }

    public function test_topup_langsung_ke_wallet_lansia_juga_idempotent(): void
    {
        [$family, $parent, $elder] = $this->makeScenario(['balance' => 10_000]);

        Transaction::create([
            'midtrans_order_id' => 'TOPUP-UJI-2',
            'user_id' => $elder->id,
            'family_id' => $family->id,
            'type' => 'topup',
            'category' => 'lainnya',
            'amount' => 75_000,
            'status' => 'pending',
        ]);

        $this->midtransWebhook('TOPUP-UJI-2', '75000.00')->assertOk();
        $this->midtransWebhook('TOPUP-UJI-2', '75000.00')->assertOk();

        $this->assertSame(85_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_topup_nominal_tidak_cocok_tidak_dikredit(): void
    {
        [$family, $parent] = $this->makeScenario([], 0);

        Transaction::create([
            'midtrans_order_id' => 'TOPUP-UJI-3',
            'user_id' => $parent->id,
            'family_id' => $family->id,
            'type' => 'topup',
            'category' => 'lainnya',
            'amount' => 100_000,
            'status' => 'pending',
        ]);

        $this->midtransWebhook('TOPUP-UJI-3', '50000.00')->assertOk();

        $this->assertSame(0.0, (float) $family->fresh()->balance);
        $this->assertSame(
            'pending',
            Transaction::where('midtrans_order_id', 'TOPUP-UJI-3')->value('status')
        );
    }

    // ================= BELANJA & RESERVASI =================

    public function test_transaksi_pending_memesan_saldo(): void
    {
        [, , $elder] = $this->makeScenario(['balance' => 150_000]);

        // Di atas ambang approval -> pending, memesan 120 ribu.
        $this->spend($elder, 120_000)->assertSessionHas('success');

        // Sisa bebas hanya 30 ribu, belanja 50 ribu harus ditolak
        // walaupun saldo tercatat masih 150 ribu.
        $this->spend($elder, 50_000)->assertSessionHasErrors('amount');

        // Belanja tepat sebesar sisa bebas boleh.
        $this->spend($elder, 30_000)->assertSessionHas('success');

        $this->assertSame(120_000.0, (float) $elder->wallet->fresh()->balance);
        $this->assertSame(1, Transaction::where('status', 'pending')->count());
    }

    public function test_transaksi_pending_memesan_limit_harian(): void
    {
        [, , $elder] = $this->makeScenario([
            'balance' => 1_000_000,
            'daily_limit' => 150_000,
            'approval_threshold' => 50_000,
        ]);

        $this->spend($elder, 100_000)->assertSessionHas('success');

        // 100 ribu sudah dipesan pending; tambahan 60 ribu melewati
        // limit harian 150 ribu.
        $this->spend($elder, 60_000)->assertSessionHasErrors('amount');
    }

    public function test_penolakan_approval_melepas_reservasi(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 150_000]);

        $this->spend($elder, 120_000)->assertSessionHas('success');
        $approval = ApprovalRequest::firstOrFail();

        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.reject', $approval), [
                'reason' => 'Tidak perlu',
            ])
            ->assertSessionHas('success');

        // Reservasi lepas: belanja yang sama bisa diajukan lagi.
        $this->spend($elder, 120_000)->assertSessionHas('success');
        $this->assertSame(150_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_approval_memeriksa_ulang_limit_dan_tidak_dobel_potong(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 500_000]);

        $this->spend($elder, 120_000)->assertSessionHas('success');
        $approval = ApprovalRequest::firstOrFail();

        // Orang tua menurunkan limit harian di bawah nominal pending.
        $elder->wallet->update(['daily_limit' => 80_000]);

        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('error');

        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertSame(500_000.0, (float) $elder->wallet->fresh()->balance);

        // Limit dinaikkan lagi: approve berhasil dan memotong sekali.
        $elder->wallet->update(['daily_limit' => 500_000]);

        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('success');

        $this->assertSame(380_000.0, (float) $elder->wallet->fresh()->balance);

        // Approve kedua tidak memotong lagi.
        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('error');

        $this->assertSame(380_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_approval_ditolak_bila_saldo_sudah_tidak_cukup(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 150_000]);

        $this->spend($elder, 120_000)->assertSessionHas('success');
        $approval = ApprovalRequest::firstOrFail();

        // Saldo berubah di luar aliran belanja (mis. koreksi manual).
        $elder->wallet->update(['balance' => 50_000]);

        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('error');

        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertSame(50_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_orang_tua_keluarga_lain_tidak_bisa_approve(): void
    {
        [, , $elder] = $this->makeScenario(['balance' => 500_000]);
        $otherFamily = $this->makeFamily();
        $otherParent = $this->makeUser('orang_tua', $otherFamily);

        $this->spend($elder, 120_000)->assertSessionHas('success');
        $approval = ApprovalRequest::firstOrFail();

        $this->actingAs($otherParent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertForbidden();

        $this->assertSame('pending', $approval->fresh()->status);
    }

    // ================= MISI =================

    public function test_misi_tidak_bisa_diberikan_ke_keluarga_lain_atau_non_remaja(): void
    {
        [$family, $parent, $elder] = $this->makeScenario();
        $teen = $this->makeUser('remaja', $family, ['balance' => 0]);
        $otherFamily = $this->makeFamily();
        $otherTeen = $this->makeUser('remaja', $otherFamily, ['balance' => 0]);

        $payload = [
            'title' => 'Bantu cuci piring',
            'reward_amount' => 20_000,
        ];

        $this->actingAs($parent)
            ->post(route('tasks.store'), $payload + ['assigned_to' => $otherTeen->id])
            ->assertSessionHasErrors('assigned_to');

        $this->actingAs($parent)
            ->post(route('tasks.store'), $payload + ['assigned_to' => $elder->id])
            ->assertSessionHasErrors('assigned_to');

        $this->actingAs($parent)
            ->post(route('tasks.store'), $payload + ['assigned_to' => $teen->id])
            ->assertSessionHas('success');

        $this->assertSame(1, Task::count());
        $this->assertSame($family->id, Task::first()->family_id);
    }

    public function test_reward_misi_tidak_dobel_dan_misi_approved_tidak_bisa_ditolak(): void
    {
        [$family, $parent] = $this->makeScenario([], 100_000);
        $teen = $this->makeUser('remaja', $family, ['balance' => 0]);

        $task = Task::create([
            'family_id' => $family->id,
            'assigned_to' => $teen->id,
            'created_by' => $parent->id,
            'title' => 'Misi uji',
            'reward_amount' => 25_000,
            'status' => 'open',
        ]);

        $this->actingAs($teen)
            ->put(route('remaja.tasks.submit', $task))
            ->assertSessionHas('success');

        // Submit kedua ditolak.
        $this->actingAs($teen)
            ->put(route('remaja.tasks.submit', $task))
            ->assertSessionHas('error');

        $this->actingAs($parent)
            ->put(route('tasks.approve', $task))
            ->assertSessionHas('success');

        $this->assertSame(25_000.0, (float) $teen->wallet->fresh()->balance);
        $this->assertSame(75_000.0, (float) $family->fresh()->balance);

        // Approve kedua tidak mengirim reward lagi.
        $this->actingAs($parent)
            ->put(route('tasks.approve', $task))
            ->assertSessionHas('error');

        // Reject setelah approved tidak mengubah status.
        $this->actingAs($parent)
            ->put(route('tasks.reject', $task), ['reason' => 'Berubah pikiran'])
            ->assertSessionHas('error');

        $this->assertSame('approved', $task->fresh()->status);
        $this->assertSame(25_000.0, (float) $teen->wallet->fresh()->balance);
        $this->assertSame(75_000.0, (float) $family->fresh()->balance);
    }

    // ================= TAGIHAN =================

    private function makeBill(User $owner, User $creator, float $amount): Bill
    {
        return Bill::create([
            'user_id' => $owner->id,
            'created_by' => $creator->id,
            'name' => 'BPJS Uji',
            'category' => 'bpjs',
            'amount' => $amount,
            'frequency' => 'monthly',
            'next_due_date' => now()->toDateString(),
            'auto_pay' => false,
            'is_active' => true,
        ]);
    }

    public function test_tagihan_pending_tidak_bisa_diajukan_dua_kali_dan_tidak_dibayar_dua_kali(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 500_000]);
        $bill = $this->makeBill($elder, $parent, 150_000);

        // Di atas ambang approval -> pending.
        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHas('success');

        // Pengajuan kedua untuk tagihan yang sama ditolak.
        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHasErrors('amount');

        $this->assertSame(
            1,
            Transaction::where('bill_id', $bill->id)
                ->where('status', 'pending')
                ->count()
        );

        $approval = ApprovalRequest::firstOrFail();
        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('success');

        $this->assertSame(350_000.0, (float) $elder->wallet->fresh()->balance);

        // Periode ini sudah dibayar; bayar lagi sebelum jatuh tempo
        // berikutnya ditolak.
        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHasErrors('amount');

        $this->assertSame(350_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_tagihan_langsung_tidak_bisa_dibayar_dua_kali(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 500_000]);
        $bill = $this->makeBill($elder, $parent, 50_000);

        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHas('success');

        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHasErrors('amount');

        $this->assertSame(450_000.0, (float) $elder->wallet->fresh()->balance);
    }

    // ================= ALOKASI SALDO POOL =================

    public function test_alokasi_tidak_membuat_pool_negatif(): void
    {
        [, $parent, $elder] = $this->makeScenario(['balance' => 0], 80_000);

        $this->actingAs($parent)
            ->post(route('wallet.allocate', $elder), ['amount' => 100_000])
            ->assertSessionHasErrors('amount');

        $this->actingAs($parent)
            ->post(route('wallet.allocate', $elder), ['amount' => 80_000])
            ->assertSessionHas('success');

        // Pool sudah habis; alokasi berikutnya ditolak.
        $this->actingAs($parent)
            ->post(route('wallet.allocate', $elder), ['amount' => 1_000])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0.0, (float) $elder->family->fresh()->balance);
        $this->assertSame(80_000.0, (float) $elder->wallet->fresh()->balance);
    }

    // ================= UPDATE ANGGOTA =================

    public function test_update_anggota_tanpa_password_dan_email_tetap_berhasil(): void
    {
        [, $parent, $elder] = $this->makeScenario();

        $this->actingAs($parent)
            ->put(route('dependents.update', $elder), [
                'name' => 'Nama Baru',
                'email' => $elder->email,
                'phone' => '081234567890',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Nama Baru', $elder->fresh()->name);
    }

    public function test_update_anggota_ke_email_milik_orang_lain_ditolak(): void
    {
        [, $parent, $elder] = $this->makeScenario();

        $this->actingAs($parent)
            ->put(route('dependents.update', $elder), [
                'name' => $elder->name,
                'email' => $parent->email,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_buat_anggota_tetap_mewajibkan_password(): void
    {
        [, $parent] = $this->makeScenario();

        $this->actingAs($parent)
            ->post(route('dependents.store'), [
                'name' => 'Remaja Baru',
                'email' => 'remaja-baru@test.id',
                'role' => 'remaja',
            ])
            ->assertSessionHasErrors('password');
    }
}
