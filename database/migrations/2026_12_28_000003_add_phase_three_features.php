<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            // Jejak peninjauan permintaan aktivasi paket oleh admin.
            $table->foreignId('plan_reviewed_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('plan_reviewed_at')->nullable();
        });

        Schema::table('bills', function (Blueprint $table) {
            // Mencegah pengingat auto-pay terkirim berulang pada hari yang sama.
            $table->timestamp('auto_pay_last_reminded_at')->nullable();
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('target_amount', 15, 2);
            $table->decimal('saved_amount', 15, 2)->default(0);
            $table->date('deadline')->nullable();
            $table->string('status')->default('active'); // active|completed
            $table->timestamps();
            $table->index(['family_id', 'user_id']);
        });

        Schema::create('savings_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()
                ->constrained('transactions')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('member_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('role'); // lansia|remaja
            // Token asli hanya dikirim/ditampilkan sekali; database menyimpan hash-nya.
            $table->string('token_hash')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['family_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_invitations');
        Schema::dropIfExists('savings_deposits');
        Schema::dropIfExists('savings_goals');

        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('auto_pay_last_reminded_at');
        });

        Schema::table('families', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_reviewed_by');
            $table->dropColumn('plan_reviewed_at');
        });
    }
};
