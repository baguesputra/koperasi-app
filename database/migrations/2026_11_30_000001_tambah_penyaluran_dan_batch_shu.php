<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shu_pencairan_batch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shu_periode_id')->constrained('shu_periode')->cascadeOnDelete();
            $table->string('kode_batch', 40)->unique();
            $table->string('akun', 20)->default('bank');
            $table->date('tanggal_cair');
            $table->unsignedInteger('jumlah_anggota')->default(0);
            $table->decimal('total_nominal', 15, 2)->default(0);
            $table->string('bukti_path')->nullable();
            $table->string('bukti_nama_asli')->nullable();
            $table->string('bukti_mime', 100)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal_kas')->nullOnDelete();
            $table->foreignId('dicairkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('shu_periode_id', 'idx_shu_batch_periode');
        });

        Schema::table('shu_periode', function (Blueprint $table) {
            $table->date('batas_pilihan_at')->nullable()->after('finalized_at');
        });

        Schema::table('shu_detail', function (Blueprint $table) {
            $table->string('pilihan_anggota', 20)->default('belum')->after('shu_bersih');
            $table->boolean('pilihan_otomatis')->default(false)->after('pilihan_anggota');
            $table->timestamp('dipilih_pada')->nullable()->after('pilihan_otomatis');
            $table->string('rekening_bank', 100)->nullable()->after('dipilih_pada');
            $table->string('rekening_nomor', 100)->nullable()->after('rekening_bank');
            $table->string('rekening_atas_nama', 150)->nullable()->after('rekening_nomor');
            $table->string('metode_penyaluran', 20)->nullable()->after('status_bayar');
            $table->date('tanggal_penyaluran')->nullable()->after('dibayar_pada');
            $table->foreignId('shu_pencairan_batch_id')->nullable()->after('jurnal_id')->constrained('shu_pencairan_batch')->nullOnDelete();
            $table->foreignId('tabungan_transaksi_id')->nullable()->after('shu_pencairan_batch_id')->constrained('tabungan_transaksi')->nullOnDelete();

            $table->index(['shu_periode_id', 'pilihan_anggota', 'status_bayar'], 'idx_shu_detail_penyaluran');
        });
    }

    public function down(): void
    {
        Schema::table('shu_detail', function (Blueprint $table) {
            $table->dropIndex('idx_shu_detail_penyaluran');
            $table->dropConstrainedForeignId('tabungan_transaksi_id');
            $table->dropConstrainedForeignId('shu_pencairan_batch_id');
            $table->dropColumn([
                'pilihan_anggota',
                'pilihan_otomatis',
                'dipilih_pada',
                'rekening_bank',
                'rekening_nomor',
                'rekening_atas_nama',
                'metode_penyaluran',
                'tanggal_penyaluran',
            ]);
        });

        Schema::table('shu_periode', function (Blueprint $table) {
            $table->dropColumn('batas_pilihan_at');
        });

        Schema::dropIfExists('shu_pencairan_batch');
    }
};
