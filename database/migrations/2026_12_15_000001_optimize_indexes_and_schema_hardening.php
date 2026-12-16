<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Hapus index duplikat / redundant leftmost prefix (dijaga ketersediaan penggantinya).
        $this->dropIndexIfExists('simpanan', 'idx_simpanan_jenis_tgl', 'idx_simpanan_jenis_tanggal');
        $this->dropIndexIfExists('simpanan', 'idx_simpanan_anggota_jenis', 'idx_simpanan_anggota_jenis_periode');
        $this->dropIndexIfExists('anggota', 'idx_anggota_no_karyawan', 'anggota_no_karyawan_unique');
        $this->dropIndexIfExists('anggota', 'idx_anggota_status', 'idx_anggota_status_cabang');
        $this->dropIndexIfExists('users', 'idx_users_no_karyawan', 'users_no_karyawan_unique');
        $this->dropIndexIfExists('angsuran', 'idx_angsuran_pinjaman_status', 'idx_angsuran_pin_status_jt');
        $this->dropIndexIfExists('pengajuan_percepatan', 'idx_pengajuan_percepatan_status', 'idx_pp_status_tgl');

        // 2. Tambah index komposit/covering P0-P2 terlebih dahulu sebelum menghapus index yang tergantikan.
        $this->addIndexIfMissing('gate_sync_logs', ['kind', 'source', 'created_at'], 'idx_gate_sync_kind_src_created');
        $this->addIndexIfMissing('gate_sync_logs', 'created_at', 'idx_gate_sync_created');

        $this->addIndexIfMissing('jurnal_kas', ['referensi_id', 'kategori'], 'idx_jurnal_kas_referensi_kategori');
        $this->dropIndexIfExists('jurnal_kas', 'idx_jurnal_kas_referensi_id', 'idx_jurnal_kas_referensi_kategori');
        $this->addIndexIfMissing('jurnal_kas', ['kantong', 'tanggal', 'id'], 'idx_jurnal_kantong_tanggal_id');
        $this->addIndexIfMissing('jurnal_kas', ['kantong', 'dibatalkan_pada', 'koreksi_dari_id', 'tipe', 'jumlah'], 'idx_jurnal_kantong_saldo');
        $this->addIndexIfMissing('jurnal_kas', ['tanggal', 'kantong', 'tipe', 'jumlah'], 'idx_jurnal_tanggal_saldo');

        $this->addIndexIfMissing('pinjaman', ['tanggal_pengajuan', 'id'], 'idx_pinjaman_tgl_id');
        $this->addIndexIfMissing('pinjaman', ['status', 'updated_at'], 'idx_pinjaman_status_updated');
        $this->addIndexIfMissing('pinjaman', ['anggota_id', 'status', 'tanggal_pengajuan'], 'idx_pinjaman_anggota_status_tgl');
        $this->dropIndexIfExists('pinjaman', 'idx_pinjaman_anggota_status', 'idx_pinjaman_anggota_status_tgl');

        $this->addIndexIfMissing('pengajuan_penghapusan_pinjaman', ['pinjaman_id', 'status'], 'idx_ppp_pinjaman_status');
        $this->addIndexIfMissing('pengajuan_penghapusan_pinjaman', ['status', 'created_at'], 'idx_ppp_status_created');
        $this->dropIndexIfExists('pengajuan_penghapusan_pinjaman', 'pengajuan_penghapusan_pinjaman_status_index', 'idx_ppp_status_created');

        DB::table('users')->where('gate_id', '')->update(['gate_id' => null]);

        $dupGateIds = DB::table('users')
            ->select('gate_id')
            ->whereNotNull('gate_id')
            ->groupBy('gate_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('gate_id');

        foreach ($dupGateIds as $dupGateId) {
            $keepId = DB::table('users')
                ->where('gate_id', $dupGateId)
                ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->value('id');

            DB::table('users')
                ->where('gate_id', $dupGateId)
                ->where('id', '!=', $keepId)
                ->update(['gate_id' => null]);
        }

        $this->addIndexIfMissing('users', 'gate_id', 'users_gate_id_unique', true);

        $this->addIndexIfMissing('shu_detail', ['shu_periode_id', 'status_bayar', 'pilihan_anggota'], 'idx_shu_detail_periode_bayar_pilihan');
        $this->dropIndexIfExists('shu_detail', 'idx_shu_detail_periode_bayar', 'idx_shu_detail_periode_bayar_pilihan');
        $this->dropIndexIfExists('shu_detail', 'idx_shu_detail_penyaluran', 'idx_shu_detail_periode_bayar_pilihan');

        $this->addIndexIfMissing('angsuran_percepatan', ['pengajuan_percepatan_id', 'status', 'tanggal_jatuh_tempo'], 'idx_angperc_pp_status_jt');
        $this->addIndexIfMissing('angsuran_percepatan', ['pengajuan_percepatan_id', 'cicilan_ke'], 'idx_angperc_pp_cicilan');

        $this->addIndexIfMissing('angsuran', ['pinjaman_id', 'cicilan_ke'], 'idx_angsuran_pin_cicilan');
        $this->addIndexIfMissing('angsuran', ['pinjaman_id', 'status', 'tanggal_konfirmasi_bayar'], 'idx_angsuran_pin_status_konf');

        $this->addIndexIfMissing('simpanan', ['anggota_id', 'jenis', 'tanggal_input', 'jumlah'], 'idx_simpanan_anggota_jenis_tgl_jml');

        $this->addIndexIfMissing('pengeluaran', ['dibatalkan_pada', 'tanggal'], 'idx_pengeluaran_batal_tanggal');

        $this->addIndexIfMissing('tabungan_transaksi', ['rekening_tabungan_id', 'jenis', 'tanggal'], 'idx_tt_rekening_jenis_tanggal');
        $this->addIndexIfMissing('tabungan_transaksi', 'koreksi_dari_id', 'idx_tt_koreksi_dari');
        $this->addIndexIfMissing('tabungan_transaksi', 'pengajuan_id', 'idx_tt_pengajuan');
        $this->addIndexIfMissing('tabungan_transaksi', 'created_at', 'idx_tt_created_at');

        $this->addIndexIfMissing('rekening_tabungan', ['status', 'tanggal_buka'], 'idx_rt_status_tanggal_buka');
        $this->dropIndexIfExists('rekening_tabungan', 'idx_rekening_tabungan_status', 'idx_rt_status_tanggal_buka');
        $this->addIndexIfMissing('rekening_tabungan', ['status', 'updated_at'], 'idx_rt_status_updated');

        $this->addIndexIfMissing('pengajuan_transaksi_tabungan', ['rekening_tabungan_id', 'status', 'jenis'], 'idx_ptt_rekening_status_jenis');
        $this->dropIndexIfExists('pengajuan_transaksi_tabungan', 'idx_ptt_rekening_status', 'idx_ptt_rekening_status_jenis');
        $this->addIndexIfMissing('pengajuan_transaksi_tabungan', ['status', 'updated_at'], 'idx_ptt_status_updated');
        $this->addIndexIfMissing('pengajuan_transaksi_tabungan', 'transaksi_id', 'idx_ptt_transaksi_id');

        $this->addIndexIfMissing('rekening_anggota', ['anggota_id', 'is_default', 'id'], 'idx_rekening_anggota_default');

        $this->addIndexIfMissing('anggota', ['status_pencairan_resign', 'tanggal_pencairan_resign'], 'idx_anggota_status_tgl_pencairan_resign');
        $this->dropIndexIfExists('anggota', 'anggota_status_pencairan_resign_index', 'idx_anggota_status_tgl_pencairan_resign');
        $this->addIndexIfMissing('anggota', 'tanggal_resign', 'idx_anggota_tanggal_resign');

        $this->addIndexIfMissing('wa_logs', 'created_at', 'idx_wa_logs_created_at');
        $this->addIndexIfMissing('personal_access_tokens', 'created_at', 'idx_pat_created_at');

        $this->addIndexIfMissing('jobs', ['queue', 'reserved_at', 'available_at'], 'idx_jobs_queue_reserved_avail');
        $this->dropIndexIfExists('jobs', 'jobs_queue_index', 'idx_jobs_queue_reserved_avail');

        // 3. Perlebar kolom rawan strict-mode truncation VARCHAR(255) -> TEXT.
        Schema::table('tabungan_transaksi', function (Blueprint $table) {
            $table->text('keterangan')->nullable()->change();
        });

        Schema::table('wa_logs', function (Blueprint $table) {
            $table->text('error')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Kembalikan kolom TEXT ke string(255) secara aman.
        DB::table('tabungan_transaksi')->whereNull('keterangan')->update(['keterangan' => '']);
        DB::table('tabungan_transaksi')->select('id', 'keterangan')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                if (mb_strlen((string) $row->keterangan) > 255) {
                    DB::table('tabungan_transaksi')
                        ->where('id', $row->id)
                        ->update(['keterangan' => mb_substr((string) $row->keterangan, 0, 255)]);
                }
            }
        });
        Schema::table('tabungan_transaksi', function (Blueprint $table) {
            $table->string('keterangan')->nullable(false)->change();
        });

        DB::table('wa_logs')->whereNotNull('error')->select('id', 'error')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                if (mb_strlen((string) $row->error) > 255) {
                    DB::table('wa_logs')
                        ->where('id', $row->id)
                        ->update(['error' => mb_substr((string) $row->error, 0, 255)]);
                }
            }
        });
        Schema::table('wa_logs', function (Blueprint $table) {
            $table->string('error')->nullable()->change();
        });

        // Kembalikan index lama sebelum menghapus index baru (menghindari kegagalan FK InnoDB).
        $this->addIndexIfMissing('jobs', 'queue', 'jobs_queue_index');
        $this->dropIndexIfExists('jobs', 'idx_jobs_queue_reserved_avail', 'jobs_queue_index');

        $this->dropIndexIfExists('personal_access_tokens', 'idx_pat_created_at');
        $this->dropIndexIfExists('wa_logs', 'idx_wa_logs_created_at');

        $this->dropIndexIfExists('anggota', 'idx_anggota_tanggal_resign');
        $this->addIndexIfMissing('anggota', 'status_pencairan_resign', 'anggota_status_pencairan_resign_index');
        $this->dropIndexIfExists('anggota', 'idx_anggota_status_tgl_pencairan_resign', 'anggota_status_pencairan_resign_index');

        $this->dropIndexIfExists('rekening_anggota', 'idx_rekening_anggota_default');

        $this->dropIndexIfExists('pengajuan_transaksi_tabungan', 'idx_ptt_transaksi_id');
        $this->dropIndexIfExists('pengajuan_transaksi_tabungan', 'idx_ptt_status_updated');
        $this->addIndexIfMissing('pengajuan_transaksi_tabungan', ['rekening_tabungan_id', 'status'], 'idx_ptt_rekening_status');
        $this->dropIndexIfExists('pengajuan_transaksi_tabungan', 'idx_ptt_rekening_status_jenis', 'idx_ptt_rekening_status');

        $this->dropIndexIfExists('rekening_tabungan', 'idx_rt_status_updated');
        $this->addIndexIfMissing('rekening_tabungan', 'status', 'idx_rekening_tabungan_status');
        $this->dropIndexIfExists('rekening_tabungan', 'idx_rt_status_tanggal_buka', 'idx_rekening_tabungan_status');

        $this->dropIndexIfExists('tabungan_transaksi', 'idx_tt_created_at');
        $this->dropIndexIfExists('tabungan_transaksi', 'idx_tt_pengajuan');
        $this->dropIndexIfExists('tabungan_transaksi', 'idx_tt_koreksi_dari');
        $this->dropIndexIfExists('tabungan_transaksi', 'idx_tt_rekening_jenis_tanggal');

        $this->dropIndexIfExists('pengeluaran', 'idx_pengeluaran_batal_tanggal');
        $this->dropIndexIfExists('simpanan', 'idx_simpanan_anggota_jenis_tgl_jml');

        $this->dropIndexIfExists('angsuran', 'idx_angsuran_pin_status_konf');
        $this->dropIndexIfExists('angsuran', 'idx_angsuran_pin_cicilan');

        $this->dropIndexIfExists('angsuran_percepatan', 'idx_angperc_pp_cicilan');
        $this->dropIndexIfExists('angsuran_percepatan', 'idx_angperc_pp_status_jt');

        $this->addIndexIfMissing('shu_detail', ['shu_periode_id', 'status_bayar'], 'idx_shu_detail_periode_bayar');
        $this->addIndexIfMissing('shu_detail', ['shu_periode_id', 'pilihan_anggota', 'status_bayar'], 'idx_shu_detail_penyaluran');
        $this->dropIndexIfExists('shu_detail', 'idx_shu_detail_periode_bayar_pilihan', 'idx_shu_detail_periode_bayar');

        $this->dropIndexIfExists('users', 'users_gate_id_unique');

        $this->addIndexIfMissing('pengajuan_penghapusan_pinjaman', 'status', 'pengajuan_penghapusan_pinjaman_status_index');
        $this->dropIndexIfExists('pengajuan_penghapusan_pinjaman', 'idx_ppp_status_created', 'pengajuan_penghapusan_pinjaman_status_index');
        $this->dropIndexIfExists('pengajuan_penghapusan_pinjaman', 'idx_ppp_pinjaman_status');

        $this->addIndexIfMissing('pinjaman', ['anggota_id', 'status'], 'idx_pinjaman_anggota_status');
        $this->dropIndexIfExists('pinjaman', 'idx_pinjaman_anggota_status_tgl', 'idx_pinjaman_anggota_status');
        $this->dropIndexIfExists('pinjaman', 'idx_pinjaman_status_updated');
        $this->dropIndexIfExists('pinjaman', 'idx_pinjaman_tgl_id');

        $this->dropIndexIfExists('jurnal_kas', 'idx_jurnal_tanggal_saldo');
        $this->dropIndexIfExists('jurnal_kas', 'idx_jurnal_kantong_saldo');
        $this->dropIndexIfExists('jurnal_kas', 'idx_jurnal_kantong_tanggal_id');
        $this->addIndexIfMissing('jurnal_kas', 'referensi_id', 'idx_jurnal_kas_referensi_id');
        $this->dropIndexIfExists('jurnal_kas', 'idx_jurnal_kas_referensi_kategori', 'idx_jurnal_kas_referensi_id');

        $this->dropIndexIfExists('gate_sync_logs', 'idx_gate_sync_created');
        $this->dropIndexIfExists('gate_sync_logs', 'idx_gate_sync_kind_src_created');

        // Pulihkan index duplikat / redundant yang dihapus di tahap 1.
        $this->addIndexIfMissing('pengajuan_percepatan', 'status', 'idx_pengajuan_percepatan_status');
        $this->addIndexIfMissing('angsuran', ['pinjaman_id', 'status'], 'idx_angsuran_pinjaman_status');
        $this->addIndexIfMissing('users', 'no_karyawan', 'idx_users_no_karyawan');
        $this->addIndexIfMissing('anggota', 'status', 'idx_anggota_status');
        $this->addIndexIfMissing('anggota', 'no_karyawan', 'idx_anggota_no_karyawan');
        $this->addIndexIfMissing('simpanan', ['anggota_id', 'jenis'], 'idx_simpanan_anggota_jenis');
        $this->addIndexIfMissing('simpanan', ['jenis', 'tanggal_input'], 'idx_simpanan_jenis_tgl');
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        return collect(Schema::getIndexes($table))->contains('name', $indexName);
    }

    private function addIndexIfMissing(string $table, string|array $columns, string $name, bool $unique = false): void
    {
        if (! Schema::hasTable($table) || $this->hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $table) use ($columns, $name, $unique) {
            if ($unique) {
                $table->unique($columns, $name);
            } else {
                $table->index($columns, $name);
            }
        });
    }

    private function dropIndexIfExists(string $table, string $name, ?string $requiredReplacement = null): void
    {
        if (! $this->hasIndex($table, $name)) {
            return;
        }

        if ($requiredReplacement !== null && ! $this->hasIndex($table, $requiredReplacement)) {
            return;
        }

        Schema::table($table, function (Blueprint $table) use ($name) {
            $table->dropIndex($name);
        });
    }
};
