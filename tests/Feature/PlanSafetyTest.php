<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Family;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\TrustedContact;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\ApprovalRequested;
use App\Notifications\WalletFrozen;
use App\Services\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Test paket langganan dan fitur keselamatan Ayom:
 * batas paket, masa percobaan, turun paket, tombol darurat,
 * notifikasi persetujuan, peringatan anti-penipuan, kontak
 * tepercaya, dan penghapusan profil BPJS.
 */
class PlanSafetyTest extends TestCase
{
    use RefreshDatabase;

    private int $counter = 0;

    private function makeFamily(array $attrs = []): Family
    {
        return Family::create(array_merge([
            'name' => 'Keluarga Uji',
            'balance' => 0,
            'plan' => 'gratis',
        ], $attrs));
    }

    private function makeUser(string $role, Family $family, ?array $wallet = null): User
    {
        $this->counter++;

        $user = User::create([
            'name' => 'Pengguna ' . $this->counter,
            'email' => 'pengguna' . $this->counter . '@test.id',
            'password' => 'password',
            'role' => $role,
            'family_id' => $family->id,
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

    /** Keluarga gratis penuh: orang tua + lansia + remaja (3 anggota). */
    private function fullFreeFamily(): array
    {
        $family = $this->makeFamily();
        $parent = $this->makeUser('orang_tua', $family);
        $elder = $this->makeUser('lansia', $family, []);
        $teen = $this->makeUser('remaja', $family, []);

        return [$family, $parent, $elder, $teen];
    }

    // ================= BATAS PAKET =================

    public function test_paket_gratis_menolak_anggota_keempat(): void
    {
        [, $parent] = $this->fullFreeFamily();

        $this->actingAs($parent)
            ->post(route('dependents.store'), [
                'name' => 'Anggota Keempat',
                'email' => 'keempat@test.id',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'remaja',
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('users', ['email' => 'keempat@test.id']);
    }

    public function test_paket_keluarga_boleh_enam_anggota(): void
    {
        $family = $this->makeFamily(['plan' => 'keluarga']);
        $parent = $this->makeUser('orang_tua', $family);
        $this->makeUser('lansia', $family);
        $this->makeUser('remaja', $family);

        $this->actingAs($parent)
            ->post(route('dependents.store'), [
                'name' => 'Anggota Keempat',
                'email' => 'keempat@test.id',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'lansia',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'keempat@test.id']);
    }

    public function test_paket_gratis_menolak_tagihan_aktif_keempat(): void
    {
        [$family, $parent, $elder] = $this->fullFreeFamily();

        foreach (range(1, 3) as $i) {
            Bill::create([
                'user_id' => $elder->id,
                'created_by' => $parent->id,
                'name' => 'Tagihan ' . $i,
                'category' => 'listrik',
                'amount' => 100_000,
                'frequency' => 'monthly',
                'next_due_date' => now()->addDays(5)->toDateString(),
                'is_active' => true,
            ]);
        }

        $this->actingAs($parent)
            ->post(route('bills.store'), [
                'user_id' => $elder->id,
                'name' => 'Iuran BPJS Ibu',
                'category' => 'bpjs',
                'amount' => 90_000,
                'frequency' => 'monthly',
                'next_due_date' => now()->addDays(5)->toDateString(),
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(3, Bill::where('is_active', true)->count());
    }

    public function test_paket_gratis_menolak_misi_aktif_keempat(): void
    {
        [$family, $parent, , $teen] = $this->fullFreeFamily();

        foreach (range(1, 3) as $i) {
            Task::create([
                'family_id' => $family->id,
                'assigned_to' => $teen->id,
                'created_by' => $parent->id,
                'title' => 'Misi ' . $i,
                'reward_amount' => 10_000,
                'status' => 'open',
            ]);
        }

        $this->actingAs($parent)
            ->post(route('tasks.store'), [
                'assigned_to' => $teen->id,
                'title' => 'Misi keempat',
                'reward_amount' => 10_000,
            ])
            ->assertSessionHasErrors('title');

        $this->assertSame(3, Task::count());
    }

    public function test_paket_gratis_menolak_kontak_tepercaya_keempat(): void
    {
        [$family, $parent] = $this->fullFreeFamily();

        foreach (range(1, 3) as $i) {
            TrustedContact::create([
                'family_id' => $family->id,
                'created_by' => $parent->id,
                'name' => 'Kontak ' . $i,
            ]);
        }

        $this->actingAs($parent)
            ->post(route('trusted-contacts.store'), ['name' => 'Kontak 4'])
            ->assertSessionHasErrors('name');

        $this->assertSame(3, TrustedContact::count());
    }

    // ================= MASA PERCOBAAN & TURUN PAKET =================

    public function test_keluarga_baru_mendapat_percobaan_14_hari(): void
    {
        $this->post(route('register'), [
            'name' => 'Orang Tua Baru',
            'email' => 'baru@test.id',
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $family = User::where('email', 'baru@test.id')->firstOrFail()->family;

        $this->assertNotNull($family->trial_ends_at);
        $this->assertTrue($family->trial_ends_at->between(
            now()->addDays(13),
            now()->addDays(15)
        ));
        $this->assertSame(
            PlanLimits::KELUARGA,
            PlanLimits::effectivePlan($family)
        );
        $this->assertSame(6, PlanLimits::limit($family, 'members'));
    }

    public function test_percobaan_habis_kembali_ke_gratis(): void
    {
        $family = $this->makeFamily([
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->assertSame(
            PlanLimits::GRATIS,
            PlanLimits::effectivePlan($family)
        );
    }

    public function test_masa_tenggang_tujuh_hari_setelah_langganan_berakhir(): void
    {
        $family = $this->makeFamily([
            'plan' => 'keluarga',
            'plan_expires_at' => now()->subDays(3),
        ]);

        $this->assertSame(
            PlanLimits::KELUARGA,
            PlanLimits::effectivePlan($family)
        );

        $family->update(['plan_expires_at' => now()->subDays(8)]);

        $this->assertSame(
            PlanLimits::GRATIS,
            PlanLimits::effectivePlan($family->fresh())
        );
    }

    public function test_turun_paket_tidak_mengunci_saldo_dan_data(): void
    {
        $family = $this->makeFamily([
            'plan' => 'keluarga',
            'plan_expires_at' => now()->subDays(30),
            'balance' => 500_000,
        ]);
        $parent = $this->makeUser('orang_tua', $family);
        $elder = $this->makeUser('lansia', $family, ['balance' => 300_000]);
        // Anggota melebihi batas gratis (4 anggota) tetap ada.
        $this->makeUser('remaja', $family, []);
        $this->makeUser('lansia', $family, []);

        $this->assertSame(
            PlanLimits::GRATIS,
            PlanLimits::effectivePlan($family->fresh())
        );
        $this->assertSame(4, $family->members()->count());
        $this->assertSame(500_000.0, (float) $family->fresh()->balance);

        // Belanja kecil tetap bisa, saldo tidak dikunci turun paket.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 20_000,
                'category' => 'makanan',
                'description' => 'Makan siang',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(280_000.0, (float) $elder->wallet->fresh()->balance);
    }

    public function test_permintaan_aktivasi_paket_tercatat_tanpa_menagih(): void
    {
        [$family, $parent] = $this->fullFreeFamily();

        $this->actingAs($parent)
            ->post(route('orang-tua.paket.request-activation'), [
                'plan' => 'keluarga',
            ])
            ->assertSessionHas('success');

        $family->refresh();
        $this->assertSame('keluarga', $family->requested_plan);
        // Paket belum berubah sebelum konfirmasi manual admin.
        $this->assertSame('gratis', $family->plan);
    }

    // ================= TOMBOL DARURAT =================

    public function test_bekukan_dompet_memblokir_belanja_dan_tagihan(): void
    {
        [$family, $parent, $elder] = $this->fullFreeFamily();

        $bill = Bill::create([
            'user_id' => $elder->id,
            'created_by' => $parent->id,
            'name' => 'Listrik',
            'category' => 'listrik',
            'amount' => 50_000,
            'frequency' => 'monthly',
            'next_due_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $this->actingAs($elder)
            ->post(route('wallet.freeze'))
            ->assertSessionHas('success');

        $this->assertTrue($elder->wallet->fresh()->isFrozen());

        // Orang tua menerima notifikasi darurat.
        $this->assertSame(
            1,
            $parent->notifications()
                ->where('type', WalletFrozen::class)
                ->count()
        );

        // Belanja terblokir, saldo utuh.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 10_000,
                'category' => 'makanan',
                'description' => 'Jajan',
            ])
            ->assertSessionHasErrors('amount');

        // Bayar tagihan terblokir.
        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHasErrors('amount');

        $this->assertSame(1_000_000.0, (float) $elder->wallet->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    public function test_orang_tua_bisa_membuka_bekukan_dompet(): void
    {
        [, $parent, $elder] = $this->fullFreeFamily();

        $elder->wallet->update([
            'is_frozen' => true,
            'frozen_at' => now(),
            'frozen_by' => $elder->id,
        ]);

        $this->actingAs($parent)
            ->put(route('wallet.unfreeze', $elder))
            ->assertSessionHas('success');

        $this->assertFalse($elder->wallet->fresh()->isFrozen());

        // Setelah dibuka, belanja kecil berjalan lagi.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 10_000,
                'category' => 'makanan',
                'description' => 'Jajan',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_persetujuan_terblokir_saat_dompet_beku(): void
    {
        [$family, $parent, $elder] = $this->fullFreeFamily();

        $this->actingAs($elder)->post(route('transactions.store'), [
            'amount' => 200_000,
            'category' => 'belanja',
            'description' => 'Belanja besar',
        ]);

        $approval = \App\Models\ApprovalRequest::firstOrFail();
        $elder->wallet->update(['is_frozen' => true, 'frozen_at' => now()]);

        $this->actingAs($parent)
            ->put(route('orang-tua.approval-center.approve', $approval))
            ->assertSessionHas('error');

        $this->assertSame(
            'pending',
            Transaction::firstOrFail()->status
        );
        $this->assertSame(1_000_000.0, (float) $elder->wallet->fresh()->balance);
    }

    // ================= NOTIFIKASI PERSETUJUAN =================

    public function test_notifikasi_persetujuan_terkirim_ke_orang_tua(): void
    {
        [, $parent, $elder] = $this->fullFreeFamily();

        $this->actingAs($elder)->post(route('transactions.store'), [
            'amount' => 200_000,
            'category' => 'belanja',
            'description' => 'Belanja besar',
        ]);

        $notification = $parent->notifications()
            ->where('type', ApprovalRequested::class)
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame(
            'approval_requested',
            $notification->data['kind']
        );
        $this->assertSame(1, $parent->unreadNotifications()->count());
    }

    public function test_notifikasi_tagihan_menunggu_persetujuan_terkirim(): void
    {
        [, $parent, $elder] = $this->fullFreeFamily();

        $bill = Bill::create([
            'user_id' => $elder->id,
            'created_by' => $parent->id,
            'name' => 'Listrik',
            'category' => 'listrik',
            'amount' => 200_000,
            'frequency' => 'monthly',
            'next_due_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $this->actingAs($elder)
            ->post(route('lansia.bills.pay-now', $bill))
            ->assertSessionHas('success');

        $this->assertSame(
            1,
            $parent->notifications()
                ->where('type', ApprovalRequested::class)
                ->count()
        );
    }

    // ================= PERINGATAN ANTI-PENIPUAN =================

    public function test_transaksi_tidak_biasa_berhenti_di_peringatan(): void
    {
        [, $parent, $elder] = $this->fullFreeFamily();

        // Riwayat belanja kecil yang biasa.
        foreach (range(1, 3) as $i) {
            Transaction::create([
                'user_id' => $elder->id,
                'family_id' => $elder->family_id,
                'type' => 'expense',
                'category' => 'makanan',
                'amount' => 20_000,
                'description' => 'Makan',
                'status' => 'completed',
            ]);
        }

        // Nominal 10x kebiasaan: berhenti di peringatan, belum tercatat.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 200_000,
                'category' => 'makanan',
                'description' => 'Belanja besar',
            ])
            ->assertSessionHas('risk_warning');

        $this->assertSame(3, Transaction::count());

        // Setelah menegaskan sudah memeriksa, transaksi diajukan
        // dengan tanda risiko dan menunggu persetujuan orang tua.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 200_000,
                'category' => 'makanan',
                'description' => 'Belanja besar',
                'risk_confirmed' => true,
            ])
            ->assertSessionHas('success');

        $transaction = Transaction::latest('id')->firstOrFail();
        $this->assertTrue((bool) $transaction->risk_flag);
        $this->assertNotNull($transaction->risk_reason);
        $this->assertSame('pending', $transaction->status);

        // Tanda risiko ikut terkirim ke notifikasi orang tua.
        $notification = $parent->notifications()
            ->where('type', ApprovalRequested::class)
            ->firstOrFail();
        $this->assertTrue($notification->data['risk_flag']);
    }

    public function test_kata_khas_penipuan_ditandai_walau_nominal_kecil(): void
    {
        [, , $elder] = $this->fullFreeFamily();

        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 50_000,
                'category' => 'lainnya',
                'description' => 'Biaya admin hadiah undian, transfer cepat',
            ])
            ->assertSessionHas('risk_warning');

        $this->assertSame(0, Transaction::count());
    }

    public function test_kontak_tepercaya_menenangkan_kategori_baru(): void
    {
        [$family, $parent, $elder] = $this->fullFreeFamily();

        TrustedContact::create([
            'family_id' => $family->id,
            'created_by' => $parent->id,
            'name' => 'Toko Bu Sari',
        ]);

        foreach (range(1, 3) as $i) {
            Transaction::create([
                'user_id' => $elder->id,
                'family_id' => $family->id,
                'type' => 'expense',
                'category' => 'makanan',
                'amount' => 150_000,
                'description' => 'Belanja',
                'status' => 'completed',
            ]);
        }

        // Kategori baru nominal besar, tetapi menyebut kontak
        // tepercaya dan nominalnya tidak jauh dari kebiasaan.
        $this->actingAs($elder)
            ->post(route('transactions.store'), [
                'amount' => 150_000,
                'category' => 'pakaian',
                'description' => 'Baju di Toko Bu Sari',
            ])
            ->assertSessionMissing('risk_warning');

        $transaction = Transaction::latest('id')->firstOrFail();
        $this->assertFalse((bool) $transaction->risk_flag);
        $this->assertNotNull($transaction->trusted_contact_id);
    }

    // ================= PROFIL BPJS DIHAPUS =================

    public function test_profil_bpjs_sudah_tidak_ada(): void
    {
        $this->assertFalse(Schema::hasTable('bpjs_profiles'));
        $this->assertFalse(Route::has('orang-tua.bpjs.index'));
        $this->assertFalse(Route::has('bpjs.upsert'));
        $this->assertFalse(class_exists(\App\Models\BpjsProfile::class, false)
            && file_exists(app_path('Models/BpjsProfile.php')));
        $this->assertFileDoesNotExist(
            app_path('Http/Controllers/BpjsProfileController.php')
        );
        $this->assertFileDoesNotExist(
            resource_path('js/Pages/OrangTua/BpjsOverview.jsx')
        );
    }

    public function test_pengingat_iuran_bpjs_tetap_bisa_sebagai_tagihan_biasa(): void
    {
        [, $parent, $elder] = $this->fullFreeFamily();

        $this->actingAs($parent)
            ->post(route('bills.store'), [
                'user_id' => $elder->id,
                'name' => 'Iuran BPJS Ibu',
                'category' => 'bpjs',
                'amount' => 90_000,
                'frequency' => 'monthly',
                'next_due_date' => now()->addDays(5)->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bills', [
            'name' => 'Iuran BPJS Ibu',
            'category' => 'bpjs',
        ]);
    }

    // ================= HALAMAN BARU =================

    public function test_halaman_paket_dan_notifikasi_bisa_dibuka_orang_tua(): void
    {
        [, $parent] = $this->fullFreeFamily();

        $this->actingAs($parent)
            ->get(route('orang-tua.paket.index'))
            ->assertOk();

        $this->actingAs($parent)
            ->get(route('orang-tua.notifikasi.index'))
            ->assertOk();
    }

    public function test_kuis_anti_penipuan_bisa_dibuka_remaja(): void
    {
        [, , , $teen] = $this->fullFreeFamily();

        $this->actingAs($teen)
            ->get(route('remaja.kuis-anti-penipuan'))
            ->assertOk();
    }
}
