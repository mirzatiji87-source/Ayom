<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kategori 'pakaian' dan 'belanja' sudah dipakai UI dan
     * validasi TransactionController, tetapi belum ada di enum
     * database, sehingga belanja dengan kategori tersebut gagal
     * disimpan. Migration ini menyelaraskan enum dengan aplikasi.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('category', [
                'makanan', 'transportasi', 'hiburan', 'tagihan',
                'kesehatan', 'pendidikan', 'pakaian', 'belanja',
                'lainnya',
            ])->default('lainnya')->change();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('category', [
                'makanan', 'transportasi', 'hiburan', 'tagihan',
                'kesehatan', 'pendidikan', 'lainnya',
            ])->default('lainnya')->change();
        });
    }
};
