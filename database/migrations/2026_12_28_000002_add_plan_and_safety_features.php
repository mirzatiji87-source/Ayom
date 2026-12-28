<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            // Paket langganan keluarga: gratis / keluarga / plus.
            $table->string('plan')->default('gratis');
            $table->timestamp('plan_expires_at')->nullable();
            // Masa percobaan paket Keluarga 14 hari untuk keluarga baru.
            $table->timestamp('trial_ends_at')->nullable();
            // Permintaan aktivasi manual (pilot): belum ada pembayaran otomatis.
            $table->string('requested_plan')->nullable();
            $table->timestamp('plan_requested_at')->nullable();
        });

        Schema::create('trusted_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index('family_id');
        });

        Schema::table('wallets', function (Blueprint $table) {
            // Tombol darurat: dompet dibekukan pemiliknya saat merasa tidak aman.
            $table->boolean('is_frozen')->default(false);
            $table->timestamp('frozen_at')->nullable();
            $table->foreignId('frozen_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('transactions', function (Blueprint $table) {
            // Tanda peringatan anti-penipuan agar terlihat orang tua.
            $table->boolean('risk_flag')->default(false);
            $table->string('risk_reason')->nullable();
            $table->foreignId('trusted_contact_id')->nullable()
                ->constrained('trusted_contacts')->nullOnDelete();
        });

        // Tabel notifikasi database standar Laravel.
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        // Profil BPJS dihapus: menyimpan data sensitif tanpa koneksi
        // resmi ke BPJS Kesehatan. Pengingat iuran tetap bisa dibuat
        // sebagai tagihan biasa berkategori bpjs.
        Schema::dropIfExists('bpjs_profiles');
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trusted_contact_id');
            $table->dropColumn(['risk_flag', 'risk_reason']);
        });

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('frozen_by');
            $table->dropColumn(['is_frozen', 'frozen_at']);
        });

        Schema::dropIfExists('trusted_contacts');
        Schema::dropIfExists('notifications');

        Schema::table('families', function (Blueprint $table) {
            $table->dropColumn([
                'plan', 'plan_expires_at', 'trial_ends_at',
                'requested_plan', 'plan_requested_at',
            ]);
        });

        // bpjs_profiles sengaja tidak dibuat ulang saat rollback:
        // data peserta yang sudah dihapus tidak boleh hidup lagi diam-diam.
    }
};
