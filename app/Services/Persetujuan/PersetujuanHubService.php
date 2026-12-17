<?php

namespace App\Services\Persetujuan;

use App\Helpers\TerbilangHelper;
use App\Http\Controllers\Ketua\AktivasiController as KetuaAktivasiController;
use App\Http\Controllers\Ketua\PengajuanLimitController as KetuaPengajuanLimitController;
use App\Models\Anggota;
use App\Models\KasKoperasi;
use App\Models\PengajuanAktivasi;
use App\Models\PengajuanLimit;
use App\Models\PengajuanPenghapusanPinjaman;
use App\Models\PengajuanPercepatan;
use App\Models\PengajuanTransaksiTabungan;
use App\Models\Pinjaman;
use App\Models\RekeningTabungan;
use App\Models\SettingLimitPinjaman;
use App\Models\SettingSimpanan;
use App\Models\ShuDetail;
use App\Models\ShuPeriode;
use App\Models\User;
use App\Services\Pinjaman\FormatPinjamanService;
use App\Services\Pinjaman\PenghapusanPinjamanService;
use App\Services\Pinjaman\PercepatanPinjamanService;
use App\Services\Pinjaman\RingkasanPinjamanService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PersetujuanHubService
{
    /** @var array<int, string> */
    public const ALL_PERMISSIONS = [
        'pinjaman.tinjau-admin',
        'pinjaman.tinjau-bendahara',
        'pinjaman.approve-ketua',
        'pinjaman.cairkan',
        'tabungan.tinjau-admin',
        'tabungan.kelola',
        'tabungan.tinjau-bendahara',
        'tabungan.approve-ketua',
        'limit.tinjau-bendahara',
        'limit.approve-ketua',
        'aktivasi.approve-ketua',
        'penghapusan-pinjaman.lihat',
    ];

    public function __construct(
        private FormatPinjamanService $formatPinjaman,
        private RingkasanPinjamanService $ringkasanPinjaman,
        private PercepatanPinjamanService $percepatanService,
        private PenghapusanPinjamanService $penghapusanService,
    ) {}

    /**
     * Hitung seluruh angka notifikasi persetujuan sekaligus memastikan total_persetujuan
     * non-overlapping dengan seluruh tab di Pusat Persetujuan.
     *
     * @param  Collection<int, string>  $permissions
     * @return array<string, int>
     */
    public function ringkasanNotifikasi(User $user, Collection $permissions): array
    {
        $request = app()->bound('request') ? request() : null;
        $memoKey = null;
        if ($request) {
            $memoKey = 'persetujuan_hub.notif.'.$user->id.'.'.md5($permissions->sort()->implode(','));
            if ($request->attributes->has($memoKey)) {
                return $request->attributes->get($memoKey);
            }
        }

        $notifications = [];
        $totalPersetujuan = 0;
        $user->loadMissing('anggota:id,user_id');
        $myAnggotaId = $user->anggota?->id;

        $needPinjamanAdmin = $permissions->contains('pinjaman.tinjau-admin');
        $needPinjamanBendahara = $permissions->contains('pinjaman.tinjau-bendahara');
        $needPinjamanKetua = $permissions->contains('pinjaman.approve-ketua');
        $needPinjamanCair = $permissions->contains('pinjaman.cairkan');

        if ($needPinjamanAdmin || $needPinjamanBendahara || $needPinjamanKetua || $needPinjamanCair) {
            $myAnggotaIdInt = (int) ($myAnggotaId ?? 0);
            $pinjamanAgg = Pinjaman::whereIn('status', ['diajukan', 'approved_admin', 'approved_bendahara', 'approved_ketua'])
                ->selectRaw('
                    status,
                    cair_oleh_bendahara,
                    COUNT(*) as jumlah,
                    SUM(CASE WHEN anggota_id = ? THEN 1 ELSE 0 END) as jumlah_sendiri,
                    COALESCE(SUM(COALESCE(nominal_diminta, nominal)), 0) as sum_usulan,
                    COALESCE(SUM(COALESCE(nominal_disetujui_bendahara, nominal_diminta, nominal)), 0) as sum_bendahara,
                    COALESCE(SUM(COALESCE(nominal_disetujui, nominal)), 0) as sum_ketua
                ', [$myAnggotaIdInt])
                ->groupBy('status', 'cair_oleh_bendahara')
                ->get();

            if ($request) {
                $request->attributes->set('persetujuan_hub.pinjaman_agg', $pinjamanAgg);
            }

            $hitungPinjaman = function (string $status, ?bool $cairOlehBendahara = null, bool $kecualikanSendiri = true) use ($pinjamanAgg, $myAnggotaIdInt): int {
                $rows = $pinjamanAgg
                    ->filter(fn ($row) => $row->status === $status && ($cairOlehBendahara === null || (bool) $row->cair_oleh_bendahara === $cairOlehBendahara));
                $total = (int) $rows->sum('jumlah');

                if ($kecualikanSendiri && $myAnggotaIdInt > 0) {
                    $kurang = (int) $rows->sum('jumlah_sendiri');

                    return max(0, $total - $kurang);
                }

                return $total;
            };

            if ($needPinjamanAdmin) {
                $count = $hitungPinjaman('diajukan');
                $notifications['menunggu_tinjauan_admin'] = $count;
                $totalPersetujuan += $count;
            }

            if ($needPinjamanBendahara) {
                $count = $hitungPinjaman('approved_admin');
                $notifications['menunggu_tinjauan_bendahara'] = $count;
                $totalPersetujuan += $count;
            }

            if ($needPinjamanKetua) {
                $count = $hitungPinjaman('approved_bendahara', false);
                $notifications['menunggu_approval_ketua'] = $count;
                $totalPersetujuan += $count;
            }

            if ($needPinjamanCair) {
                $count = $hitungPinjaman('approved_ketua', null, false);
                $notifications['menunggu_pencairan_pinjaman'] = $count;
                $totalPersetujuan += $count;

                $countResign = Anggota::where('status_pencairan_resign', 'menunggu')->count();
                $notifications['menunggu_pencairan_resign'] = $countResign;
                $totalPersetujuan += $countResign;
            }
        }

        if ($needPinjamanBendahara || $needPinjamanKetua) {
            $percepatanAgg = PengajuanPercepatan::whereIn('status', ['diajukan', 'approved_bendahara'])
                ->when($myAnggotaId, fn ($q) => $q->whereHas('pinjaman', fn ($pq) => $pq->where('anggota_id', '!=', $myAnggotaId)))
                ->selectRaw('status, COUNT(*) as jumlah')
                ->groupBy('status')
                ->pluck('jumlah', 'status');

            if ($needPinjamanBendahara) {
                $count = (int) ($percepatanAgg['diajukan'] ?? 0);
                $notifications['menunggu_perubahan_tenor_bendahara'] = $count;
                $totalPersetujuan += $count;
            }

            if ($needPinjamanKetua) {
                $count = (int) ($percepatanAgg['approved_bendahara'] ?? 0);
                $notifications['menunggu_perubahan_tenor_ketua'] = $count;
                $totalPersetujuan += $count;
            }
        }

        $needLimitBendahara = $permissions->contains('limit.tinjau-bendahara');
        $needLimitKetua = $permissions->contains('limit.approve-ketua');

        if ($needLimitBendahara || $needLimitKetua) {
            $limitAgg = PengajuanLimit::whereIn('status', ['diajukan', 'approved_bendahara'])
                ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
                ->selectRaw('status, COUNT(*) as jumlah')
                ->groupBy('status')
                ->pluck('jumlah', 'status');

            if ($needLimitBendahara) {
                $count = (int) ($limitAgg['diajukan'] ?? 0);
                $notifications['menunggu_pengajuan_limit_bendahara'] = $count;
                $totalPersetujuan += $count;
            }

            if ($needLimitKetua) {
                $count = (int) ($limitAgg['approved_bendahara'] ?? 0);
                $notifications['menunggu_pengajuan_limit'] = $count;
                $totalPersetujuan += $count;
            }
        }

        if ($permissions->contains('aktivasi.approve-ketua')) {
            $count = PengajuanAktivasi::where('status', 'diajukan')->count();
            $notifications['menunggu_aktivasi'] = $count;
            $totalPersetujuan += $count;
        }

        if ($permissions->contains('penghapusan-pinjaman.lihat')) {
            $count = $this->penghapusanService->hitungAntreanUntukUser($user);
            $notifications['menunggu_penghapusan_pinjaman'] = $count;
            $totalPersetujuan += $count;
        }

        $needTabunganAdmin = $permissions->contains('tabungan.tinjau-admin');
        $bisaTabunganBendahara = $permissions->contains('tabungan.kelola')
            || $permissions->contains('tabungan.tinjau-bendahara');
        $needTabunganKelola = $permissions->contains('tabungan.kelola');
        $needTabunganKetua = $permissions->contains('tabungan.approve-ketua');

        if ($needTabunganAdmin || $bisaTabunganBendahara || $needTabunganKelola || $needTabunganKetua) {
            $rekAgg = RekeningTabungan::whereIn('status', ['diajukan', 'approved_admin', 'approved_bendahara'])
                ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
                ->selectRaw('status, COUNT(*) as jumlah')
                ->groupBy('status')
                ->pluck('jumlah', 'status');

            $trxRows = DB::table('pengajuan_transaksi_tabungan')
                ->leftJoin('anggota', 'anggota.id', '=', 'pengajuan_transaksi_tabungan.anggota_id')
                ->whereIn('pengajuan_transaksi_tabungan.status', ['menunggu', 'approved_admin', 'approved_bendahara', 'approved_ketua'])
                ->select([
                    'pengajuan_transaksi_tabungan.status',
                    'pengajuan_transaksi_tabungan.jenis',
                    'pengajuan_transaksi_tabungan.anggota_id',
                    'anggota.user_id',
                ])
                ->get();

            $setorUserIds = $trxRows
                ->filter(fn ($r) => $r->status === 'menunggu' && $r->jenis === 'setor' && $r->user_id !== null)
                ->pluck('user_id')
                ->unique()
                ->values()
                ->all();

            $bendaharaUserIds = $setorUserIds !== []
                ? DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('roles.name', 'bendahara')
                    ->where('model_has_roles.model_type', User::class)
                    ->whereIn('model_has_roles.model_id', $setorUserIds)
                    ->pluck('model_has_roles.model_id')
                    ->flip()
                    ->all()
                : [];

            $hitungTrx = fn (array $jenis, string $status, ?callable $filter = null): int => $trxRows
                ->filter(function (object $row) use ($jenis, $status, $filter) {
                    if ($row->status !== $status || ! in_array($row->jenis, $jenis, true)) {
                        return false;
                    }

                    return $filter ? $filter($row) : true;
                })
                ->count();

            $bukanMilikSendiri = fn (object $r): bool => ! $myAnggotaId || (int) $r->anggota_id !== (int) $myAnggotaId;
            $setorMilikBendahara = fn (object $r): bool => $r->user_id !== null && isset($bendaharaUserIds[$r->user_id]);

            if ($needTabunganAdmin) {
                $count = (int) ($rekAgg['diajukan'] ?? 0)
                    + $hitungTrx(PengajuanTransaksiTabungan::JENIS_PENARIKAN, 'menunggu', $bukanMilikSendiri);
                $notifications['menunggu_tabungan_admin'] = $count;
                $totalPersetujuan += $count;
            }

            if ($bisaTabunganBendahara || $needTabunganKelola) {
                $tabunganBendaharaTinjau = (int) ($rekAgg['approved_admin'] ?? 0)
                    + $hitungTrx(['setor'], 'menunggu', fn ($r) => $bukanMilikSendiri($r) && ! $setorMilikBendahara($r))
                    + $hitungTrx(PengajuanTransaksiTabungan::JENIS_PENARIKAN, 'approved_admin', $bukanMilikSendiri);
                $pencairanTabungan = $hitungTrx(PengajuanTransaksiTabungan::JENIS_PENARIKAN, 'approved_ketua');

                if ($bisaTabunganBendahara) {
                    $notifications['menunggu_tabungan'] = $tabunganBendaharaTinjau + $pencairanTabungan;
                    $notifications['menunggu_tabungan_bendahara'] = $tabunganBendaharaTinjau;
                    $totalPersetujuan += $tabunganBendaharaTinjau;
                }

                if ($needTabunganKelola) {
                    $notifications['menunggu_pencairan_tabungan'] = $pencairanTabungan;
                    $totalPersetujuan += $pencairanTabungan;
                }
            }

            if ($needTabunganKetua) {
                $count = (int) ($rekAgg['approved_bendahara'] ?? 0)
                    + $hitungTrx(PengajuanTransaksiTabungan::JENIS_PENARIKAN, 'approved_bendahara', $bukanMilikSendiri)
                    + $hitungTrx(['setor'], 'menunggu', fn ($r) => $bukanMilikSendiri($r) && $setorMilikBendahara($r));
                $notifications['menunggu_tabungan_ketua'] = $count;
                $totalPersetujuan += $count;
            }
        }

        $notifications['total_persetujuan'] = $totalPersetujuan;

        if ($request && $memoKey) {
            $request->attributes->set($memoKey, $notifications);
        }

        return $notifications;
    }

    /**
     * Susun daftar tab kategori persetujuan & sub-tahap sesuai hak akses user.
     *
     * @param  Collection<int, string>  $permissions
     * @param  array<string, int>  $notif
     * @return array<int, array<string, mixed>>
     */
    public function bangunTabMenu(User $user, Collection $permissions, array $notif): array
    {
        $tabs = [];

        $pinjamanStages = [];
        if ($permissions->contains('pinjaman.tinjau-admin')) {
            $pinjamanStages[] = ['key' => 'admin', 'label' => 'Sekretaris', 'count' => (int) ($notif['menunggu_tinjauan_admin'] ?? 0)];
        }
        if ($permissions->contains('pinjaman.tinjau-bendahara')) {
            $pinjamanStages[] = ['key' => 'bendahara', 'label' => 'Bendahara', 'count' => (int) ($notif['menunggu_tinjauan_bendahara'] ?? 0)];
        }
        if ($permissions->contains('pinjaman.approve-ketua')) {
            $pinjamanStages[] = ['key' => 'ketua', 'label' => 'Ketua', 'count' => (int) ($notif['menunggu_approval_ketua'] ?? 0)];
        }
        if (! empty($pinjamanStages)) {
            $tabs[] = [
                'key' => 'pinjaman',
                'label' => 'Pinjaman',
                'count' => array_sum(array_column($pinjamanStages, 'count')),
                'stages' => $pinjamanStages,
            ];
        }

        $canCairPinjaman = $permissions->contains('pinjaman.cairkan');
        $canCairTabungan = $permissions->contains('tabungan.kelola');
        if ($canCairPinjaman || $canCairTabungan) {
            $countPencairan = ($canCairPinjaman ? (int) ($notif['menunggu_pencairan_pinjaman'] ?? 0) + (int) ($notif['menunggu_pencairan_resign'] ?? 0) : 0)
                + ($canCairTabungan ? (int) ($notif['menunggu_pencairan_tabungan'] ?? 0) : 0);

            $tabs[] = [
                'key' => 'pencairan',
                'label' => 'Pencairan Dana',
                'count' => $countPencairan,
                'stages' => [],
            ];
        }

        $tabunganStages = [];
        if ($permissions->contains('tabungan.tinjau-admin')) {
            $tabunganStages[] = ['key' => 'admin', 'label' => 'Sekretaris', 'count' => (int) ($notif['menunggu_tabungan_admin'] ?? 0)];
        }
        if ($permissions->contains('tabungan.kelola') || $permissions->contains('tabungan.tinjau-bendahara')) {
            $tabunganStages[] = ['key' => 'bendahara', 'label' => 'Bendahara', 'count' => (int) ($notif['menunggu_tabungan_bendahara'] ?? 0)];
        }
        if ($permissions->contains('tabungan.approve-ketua')) {
            $tabunganStages[] = ['key' => 'ketua', 'label' => 'Ketua', 'count' => (int) ($notif['menunggu_tabungan_ketua'] ?? 0)];
        }
        if (! empty($tabunganStages)) {
            $tabs[] = [
                'key' => 'tabungan',
                'label' => 'Tabungan',
                'count' => array_sum(array_column($tabunganStages, 'count')),
                'stages' => $tabunganStages,
            ];
        }

        $percepatanStages = [];
        if ($permissions->contains('pinjaman.tinjau-bendahara')) {
            $percepatanStages[] = ['key' => 'bendahara', 'label' => 'Bendahara', 'count' => (int) ($notif['menunggu_perubahan_tenor_bendahara'] ?? 0)];
        }
        if ($permissions->contains('pinjaman.approve-ketua')) {
            $percepatanStages[] = ['key' => 'ketua', 'label' => 'Ketua', 'count' => (int) ($notif['menunggu_perubahan_tenor_ketua'] ?? 0)];
        }
        if (! empty($percepatanStages)) {
            $tabs[] = [
                'key' => 'percepatan',
                'label' => 'Ubah Tenor',
                'count' => array_sum(array_column($percepatanStages, 'count')),
                'stages' => $percepatanStages,
            ];
        }

        $limitStages = [];
        if ($permissions->contains('limit.tinjau-bendahara')) {
            $limitStages[] = ['key' => 'bendahara', 'label' => 'Bendahara', 'count' => (int) ($notif['menunggu_pengajuan_limit_bendahara'] ?? 0)];
        }
        if ($permissions->contains('limit.approve-ketua')) {
            $limitStages[] = ['key' => 'ketua', 'label' => 'Ketua', 'count' => (int) ($notif['menunggu_pengajuan_limit'] ?? 0)];
        }
        if (! empty($limitStages)) {
            $tabs[] = [
                'key' => 'limit',
                'label' => 'Tambah Limit',
                'count' => array_sum(array_column($limitStages, 'count')),
                'stages' => $limitStages,
            ];
        }

        if ($permissions->contains('aktivasi.approve-ketua')) {
            $tabs[] = [
                'key' => 'aktivasi',
                'label' => 'Aktivasi',
                'count' => (int) ($notif['menunggu_aktivasi'] ?? 0),
                'stages' => [],
            ];
        }

        if ($permissions->contains('penghapusan-pinjaman.lihat')) {
            $tabs[] = [
                'key' => 'penghapusan',
                'label' => 'Penghapusan',
                'count' => (int) ($notif['menunggu_penghapusan_pinjaman'] ?? 0),
                'stages' => [],
            ];
        }

        return $tabs;
    }

    /**
     * Daftar pinjaman menunggak untuk drawer "Ajukan Penghapusan Pinjaman" (dimuat lazy saat drawer dibuka).
     *
     * @return array<int, array<string, mixed>>
     */
    public function daftarPinjamanMenunggak(User $user): array
    {
        return $user->can('penghapusan-pinjaman.ajukan')
            ? $this->penghapusanService->daftarPinjamanMenunggak($user)->values()->all()
            : [];
    }

    /**
     * Muat antrean terpadu (Konsep A — Unified Single-Stream Inbox) sesuai izin user.
     * View 'menunggu' (default) hanya memuat item pending + antrean penghapusan berjalan;
     * view 'riwayat' memuat riwayat keputusan hanya saat tab Riwayat dibuka.
     *
     * @param  Collection<int, string>  $permissions
     * @param  array<string, int>|null  $notif
     * @return array<string, mixed>
     */
    public function muatInboxTerpadu(User $user, Collection $permissions, string $view = 'menunggu', ?array $notif = null): array
    {
        $notif ??= $this->ringkasanNotifikasi($user, $permissions);
        $request = app()->bound('request') ? request() : null;

        $butuhKasRingkas = $permissions->contains('pinjaman.tinjau-bendahara')
            || $permissions->contains('pinjaman.approve-ketua')
            || $permissions->contains('pinjaman.cairkan')
            || $permissions->contains('tabungan.kelola');

        $kasRingkas = null;
        $saldoBank = null;
        if ($butuhKasRingkas) {
            $kas = KasKoperasi::first();
            $saldoBank = (float) ($kas?->saldo_bank ?? 0);
            $pinjamanAgg = $request?->attributes->get('persetujuan_hub.pinjaman_agg');
            $ringkasanPinjaman = $this->ringkasanPinjaman->ringkasan(
                peran: null,
                kas: $kas,
                pinjamanAgg: $pinjamanAgg,
                hitungJumlahDisetujui: false,
            );
            $kasRingkas = [
                'saldo_bank' => $saldoBank,
                'saldo_kas_kecil' => (float) ($kas?->saldo_kas_kecil ?? 0),
                'total_antrean_pinjaman' => (float) ($ringkasanPinjaman['total_antrean'] ?? 0),
                'jumlah_antrean_pinjaman' => (int) ($ringkasanPinjaman['jumlah_antrean'] ?? 0),
                'persen_terpakai' => (float) ($ringkasanPinjaman['persen_terpakai'] ?? 0),
                'sisa_proyeksi' => (float) ($ringkasanPinjaman['sisa_proyeksi'] ?? 0),
                'status_likuiditas' => (string) ($ringkasanPinjaman['status_likuiditas'] ?? 'sehat'),
            ];
        }

        $butuhKetentuanAktivasi = $permissions->contains('aktivasi.approve-ketua')
            && ($view === 'riwayat' || ($notif['menunggu_aktivasi'] ?? 0) > 0);
        $ketentuanAktivasi = null;
        if ($butuhKetentuanAktivasi) {
            $settingSimp = SettingSimpanan::whereIn('jenis', ['pokok', 'wajib', 'dana_sosial'])->pluck('nominal', 'jenis');
            $ketentuanAktivasi = [
                'simpanan_pokok' => (float) ($settingSimp['pokok'] ?? 50_000),
                'simpanan_wajib' => (float) ($settingSimp['wajib'] ?? 45_000),
                'dana_sosial' => (float) ($settingSimp['dana_sosial'] ?? 5_000),
                'limit_awal' => (float) (SettingLimitPinjaman::orderBy('min_bulan')->value('limit_maksimal') ?? 1_000_000),
            ];
        }

        $bisaAjukanPenghapusan = $user->can('penghapusan-pinjaman.ajukan');
        $peranPenghapusan = $this->labelPeranUser($user);

        $penghapusanLists = $permissions->contains('penghapusan-pinjaman.lihat')
            ? $this->kumpulkanPenghapusan($user, $peranPenghapusan, $view)
            : ['menungguSaya' => collect(), 'sedangBerjalan' => collect(), 'riwayatSelesai' => collect(), 'jumlahBerjalan' => 0];

        $user->loadMissing('anggota:id,user_id');
        $antrean = $view === 'menunggu'
            ? $this->kumpulkanAntreanMenunggu($permissions, $penghapusanLists['menungguSaya'], $notif, $saldoBank, $user->anggota?->id)
            : [];

        $riwayat = $view === 'riwayat'
            ? $this->kumpulkanRiwayat($permissions, $penghapusanLists['riwayatSelesai'], $saldoBank)
            : [];

        $shuSiapCair = null;
        if ($permissions->contains('shu.kelola') || $permissions->contains('pinjaman.cairkan')) {
            $periodeFinal = ShuPeriode::where('status', 'final')->orderByDesc('tahun_buku')->first();
            if ($periodeFinal) {
                $shuAgg = ShuDetail::where('shu_periode_id', $periodeFinal->id)
                    ->where('status_bayar', 'belum')
                    ->where('shu_bersih', '>', 0)
                    ->selectRaw("
                        SUM(CASE WHEN pilihan_anggota = 'cairkan' THEN 1 ELSE 0 END) as jumlah_siap,
                        COALESCE(SUM(CASE WHEN pilihan_anggota = 'cairkan' THEN shu_bersih ELSE 0 END), 0) as nominal_siap,
                        COUNT(*) as total_belum_cair,
                        COALESCE(SUM(shu_bersih), 0) as nominal_belum_cair
                    ")
                    ->first();
                if ((int) ($shuAgg->total_belum_cair ?? 0) > 0) {
                    $shuSiapCair = [
                        'periode_id' => $periodeFinal->id,
                        'tahun_buku' => (int) $periodeFinal->tahun_buku,
                        'jumlah_siap' => (int) ($shuAgg->jumlah_siap ?? 0),
                        'nominal_siap' => (float) ($shuAgg->nominal_siap ?? 0),
                        'total_belum_cair' => (int) ($shuAgg->total_belum_cair ?? 0),
                        'nominal_belum_cair' => (float) ($shuAgg->nominal_belum_cair ?? 0),
                    ];
                }
            }
        }

        return [
            'kasRingkas' => $kasRingkas,
            'ketentuanAktivasi' => $ketentuanAktivasi,
            'bisaAjukanPenghapusan' => $bisaAjukanPenghapusan,
            'peranPenghapusan' => $peranPenghapusan,
            'sedangBerjalanPenghapusan' => $penghapusanLists['sedangBerjalan']->values()->all(),
            'jumlahBerjalanPenghapusan' => $penghapusanLists['jumlahBerjalan'],
            'shuSiapCair' => $shuSiapCair,
            'antrean' => $antrean,
            'riwayat' => $riwayat,
        ];
    }

    /**
     * @param  Collection<int, string>  $permissions
     * @param  Collection<int, array<string, mixed>>  $penghapusanMenunggu
     * @param  array<string, int>  $notif
     * @return array<int, array<string, mixed>>
     */
    private function kumpulkanAntreanMenunggu(
        Collection $permissions,
        Collection $penghapusanMenunggu,
        array $notif,
        ?float $saldoBank = null,
        ?int $myAnggotaId = null,
    ): array {
        $items = collect();
        $request = app()->bound('request') ? request() : null;

        // 1. Pinjaman (3 jenjang) + Pencairan Pinjaman — 1 query whereIn + short-circuit via $notif
        $canPinjAdmin = $permissions->contains('pinjaman.tinjau-admin') && ($notif['menunggu_tinjauan_admin'] ?? 0) > 0;
        $canPinjBend = $permissions->contains('pinjaman.tinjau-bendahara') && ($notif['menunggu_tinjauan_bendahara'] ?? 0) > 0;
        $canPinjKetua = $permissions->contains('pinjaman.approve-ketua') && ($notif['menunggu_approval_ketua'] ?? 0) > 0;
        $canPinjCair = $permissions->contains('pinjaman.cairkan') && ($notif['menunggu_pencairan_pinjaman'] ?? 0) > 0;

        $pinjamanStatuses = [];
        if ($canPinjAdmin) {
            $pinjamanStatuses[] = 'diajukan';
        }
        if ($canPinjBend) {
            $pinjamanStatuses[] = 'approved_admin';
        }
        if ($canPinjKetua) {
            $pinjamanStatuses[] = 'approved_bendahara';
        }
        if ($canPinjCair) {
            $pinjamanStatuses[] = 'approved_ketua';
        }

        if (! empty($pinjamanStatuses)) {
            $saldoPinjaman = $saldoBank ?? (float) (KasKoperasi::query()->value('saldo_bank') ?? 0);
            Pinjaman::with('anggota')->whereIn('status', $pinjamanStatuses)->get()
                ->each(function (Pinjaman $p) use ($items, $canPinjAdmin, $canPinjBend, $canPinjKetua, $canPinjCair, $saldoPinjaman, $myAnggotaId) {
                    $milikSendiri = $myAnggotaId && (int) $p->anggota_id === (int) $myAnggotaId;
                    if ($p->status === 'diajukan' && $canPinjAdmin && ! $milikSendiri) {
                        $items->push($this->envelopePinjaman($p, 'admin', 'Sekretaris', 'Verifikasi', false, $saldoPinjaman));
                    } elseif ($p->status === 'approved_admin' && $canPinjBend && ! $milikSendiri) {
                        $items->push($this->envelopePinjaman($p, 'bendahara', 'Bendahara', 'Tinjau', false, $saldoPinjaman));
                    } elseif ($p->status === 'approved_bendahara' && $canPinjKetua && ! (bool) $p->cair_oleh_bendahara && ! $milikSendiri) {
                        $items->push($this->envelopePinjaman($p, 'ketua', 'Ketua', 'Putuskan', false, $saldoPinjaman));
                    } elseif ($p->status === 'approved_ketua' && $canPinjCair) {
                        $detail = $this->formatPinjaman->format($p, withLimit: false, saldoBank: $saldoPinjaman);
                        $detail['disetujui_ketua_pada'] = $p->disetujui_ketua_pada?->format('d M Y H:i');
                        $detail['catatan_ketua'] = $p->catatan_ketua;
                        $nominal = (float) ($detail['nominal_disetujui'] ?? $p->nominal);
                        $tenor = (int) ($detail['tenor_disetujui'] ?? $p->tenor_bulan);

                        $items->push([
                            'uid' => "pencairan-pinjaman-{$p->id}",
                            'kategori' => 'pencairan',
                            'kategori_label' => 'Pencairan Dana',
                            'jenis_kode' => 'cair_pinjaman',
                            'jenis_label' => 'Pencairan Pinjaman',
                            'warna' => 'emerald',
                            'tahap' => 'bendahara',
                            'tahap_label' => 'Bendahara',
                            'anggota' => $this->ringkasAnggota($p->anggota),
                            'ringkasan_utama' => 'Rp '.number_format($nominal, 0, ',', '.'),
                            'ringkasan_sub' => trim("{$tenor} bln".($p->snapshot_bank ? " • {$p->snapshot_bank} {$p->snapshot_no_rekening}" : '')),
                            'is_nominal' => true,
                            'nada_nominal' => 'default',
                            'tanggal' => ($p->disetujui_ketua_pada ?? $p->tanggal_pengajuan)?->format('d M Y') ?? '-',
                            'sort_ts' => ($p->disetujui_ketua_pada ?? $p->tanggal_pengajuan)?->timestamp ?? 0,
                            'status' => $p->status,
                            'aksi_label' => 'Cairkan',
                            'detail' => $detail,
                        ]);
                    }
                });
        }

        // 2. Pencairan Dana Resign
        if ($permissions->contains('pinjaman.cairkan') && ($notif['menunggu_pencairan_resign'] ?? 0) > 0) {
            Anggota::with('dicairkanResignOleh:id,name')
                ->where('status_pencairan_resign', 'menunggu')
                ->orderBy('tanggal_resign')
                ->orderBy('id')
                ->get()
                ->each(fn (Anggota $a) => $items->push($this->envelopePencairanResign($a)));
        }

        // 3. Pembukaan Rekening Tabungan — 1 query whereIn + short-circuit via $notif
        $canTabAdmin = $permissions->contains('tabungan.tinjau-admin') && ($notif['menunggu_tabungan_admin'] ?? 0) > 0;
        $canTabBend = ($permissions->contains('tabungan.kelola') || $permissions->contains('tabungan.tinjau-bendahara')) && ($notif['menunggu_tabungan_bendahara'] ?? 0) > 0;
        $canTabKetua = $permissions->contains('tabungan.approve-ketua') && ($notif['menunggu_tabungan_ketua'] ?? 0) > 0;

        $rekStatuses = [];
        if ($canTabAdmin) {
            $rekStatuses[] = 'diajukan';
        }
        if ($canTabBend) {
            $rekStatuses[] = 'approved_admin';
        }
        if ($canTabKetua) {
            $rekStatuses[] = 'approved_bendahara';
        }

        if (! empty($rekStatuses)) {
            RekeningTabungan::with([
                'anggota:id,nama,no_karyawan,cabang,foto_url,tanggal_jadi_anggota',
                'adminOleh:id,name',
                'bendaharaOleh:id,name',
            ])
                ->whereIn('status', $rekStatuses)
                ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
                ->get()
                ->each(function (RekeningTabungan $r) use ($items, $canTabAdmin, $canTabBend, $canTabKetua) {
                    if ($r->status === 'diajukan' && $canTabAdmin) {
                        $items->push($this->envelopeTabunganBuka($r, 'admin', 'Sekretaris', 'Verifikasi'));
                    } elseif ($r->status === 'approved_admin' && $canTabBend) {
                        $items->push($this->envelopeTabunganBuka($r, 'bendahara', 'Bendahara', 'Tinjau'));
                    } elseif ($r->status === 'approved_bendahara' && $canTabKetua) {
                        $items->push($this->envelopeTabunganBuka($r, 'ketua', 'Ketua', 'Putuskan'));
                    }
                });
        }

        // 4. Transaksi Tabungan (Setor, Penarikan/Tutup Rekening, Pencairan)
        $bisaTrxBend = $permissions->contains('tabungan.kelola') || $permissions->contains('tabungan.tinjau-bendahara');
        $needCairTab = $permissions->contains('tabungan.kelola') && ($notif['menunggu_pencairan_tabungan'] ?? 0) > 0;
        $needTrxAdminTarik = $permissions->contains('tabungan.tinjau-admin') && ($notif['menunggu_tabungan_admin'] ?? 0) > 0;
        $needTrxBendSetor = $bisaTrxBend && ($notif['menunggu_tabungan_bendahara'] ?? 0) > 0;
        $needTrxBendTarik = $bisaTrxBend && ($notif['menunggu_tabungan_bendahara'] ?? 0) > 0;
        $needTrxKetuaTarik = $permissions->contains('tabungan.approve-ketua') && ($notif['menunggu_tabungan_ketua'] ?? 0) > 0;
        $needTrxKetuaSetor = $needTrxKetuaTarik;

        $trxStatuses = [];
        if ($needTrxAdminTarik || $needTrxBendSetor || $needTrxKetuaSetor) {
            $trxStatuses[] = 'menunggu';
        }
        if ($needTrxBendTarik) {
            $trxStatuses[] = 'approved_admin';
        }
        if ($needTrxKetuaTarik) {
            $trxStatuses[] = 'approved_bendahara';
        }
        if ($needCairTab) {
            $trxStatuses[] = 'approved_ketua';
        }

        if (! empty($trxStatuses)) {
            PengajuanTransaksiTabungan::with([
                'anggota:id,user_id,nama,no_karyawan,cabang,foto_url',
                'anggota.user.roles',
                'rekening:id,no_rekening,saldo,tanggal_buka',
                'adminOleh:id,name',
                'bendaharaOleh:id,name',
                'ketuaOleh:id,name',
            ])
                ->whereIn('status', $trxStatuses)
                ->get()
                ->each(function (PengajuanTransaksiTabungan $p) use (
                    $items,
                    $needCairTab,
                    $needTrxAdminTarik,
                    $needTrxBendSetor,
                    $needTrxBendTarik,
                    $needTrxKetuaTarik,
                    $needTrxKetuaSetor,
                    $myAnggotaId
                ) {
                    $milikSendiri = $myAnggotaId && (int) $p->anggota_id === (int) $myAnggotaId;
                    $isPenarikan = in_array($p->jenis, PengajuanTransaksiTabungan::JENIS_PENARIKAN, true);
                    $setorMilikBendahara = $p->jenis === 'setor' && ($p->anggota?->user?->hasRole('bendahara') ?? false);

                    if ($p->status === 'approved_ketua' && $isPenarikan && $needCairTab) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'pencairan', 'Pencairan Dana', 'cair_tabungan', 'bendahara', 'Bendahara', 'Cairkan'));
                    } elseif ($p->status === 'menunggu' && $isPenarikan && $needTrxAdminTarik && ! $milikSendiri) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', 'tabungan_tarik', 'admin', 'Sekretaris', 'Verifikasi'));
                    } elseif ($p->status === 'menunggu' && $p->jenis === 'setor' && ! $setorMilikBendahara && $needTrxBendSetor && ! $milikSendiri) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', 'tabungan_setor', 'bendahara', 'Bendahara', 'Periksa Bukti'));
                    } elseif ($p->status === 'menunggu' && $p->jenis === 'setor' && $setorMilikBendahara && $needTrxKetuaSetor && ! $milikSendiri) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', 'tabungan_setor', 'ketua', 'Ketua', 'Periksa Bukti'));
                    } elseif ($p->status === 'approved_admin' && $isPenarikan && $needTrxBendTarik && ! $milikSendiri) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', 'tabungan_tarik', 'bendahara', 'Bendahara', 'Tinjau'));
                    } elseif ($p->status === 'approved_bendahara' && $isPenarikan && $needTrxKetuaTarik && ! $milikSendiri) {
                        $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', 'tabungan_tarik', 'ketua', 'Ketua', 'Putuskan'));
                    }
                });
        }

        // 5. Ubah Tenor / Percepatan — 1 query whereIn + short-circuit + eager load count/sum anti-N+1
        $canPercBend = $permissions->contains('pinjaman.tinjau-bendahara') && ($notif['menunggu_perubahan_tenor_bendahara'] ?? 0) > 0;
        $canPercKetua = $permissions->contains('pinjaman.approve-ketua') && ($notif['menunggu_perubahan_tenor_ketua'] ?? 0) > 0;
        $percStatuses = [];
        if ($canPercBend) {
            $percStatuses[] = 'diajukan';
        }
        if ($canPercKetua) {
            $percStatuses[] = 'approved_bendahara';
        }

        if (! empty($percStatuses)) {
            PengajuanPercepatan::with([
                'pinjaman' => fn ($q) => $q->with('anggota')
                    ->withCount('angsuranBelumBayar')
                    ->withSum('angsuranBelumBayar', 'nominal_pokok'),
            ])
                ->whereIn('status', $percStatuses)
                ->when($myAnggotaId, fn ($q) => $q->whereHas('pinjaman', fn ($pq) => $pq->where('anggota_id', '!=', $myAnggotaId)))
                ->get()
                ->each(function (PengajuanPercepatan $p) use ($items, $canPercBend, $canPercKetua) {
                    if ($p->status === 'diajukan' && $canPercBend) {
                        $items->push($this->envelopePercepatan($p, 'bendahara', 'Bendahara', 'Tinjau'));
                    } elseif ($p->status === 'approved_bendahara' && $canPercKetua) {
                        $items->push($this->envelopePercepatan($p, 'ketua', 'Ketua', 'Putuskan'));
                    }
                });
        }

        // 6. Tambah Limit — 1 query whereIn + 1 preloadPinjaman + short-circuit
        $canLimBend = $permissions->contains('limit.tinjau-bendahara') && ($notif['menunggu_pengajuan_limit_bendahara'] ?? 0) > 0;
        $canLimKetua = $permissions->contains('limit.approve-ketua') && ($notif['menunggu_pengajuan_limit'] ?? 0) > 0;
        $limStatuses = [];
        if ($canLimBend) {
            $limStatuses[] = 'diajukan';
        }
        if ($canLimKetua) {
            $limStatuses[] = 'approved_bendahara';
        }

        if (! empty($limStatuses)) {
            $allLimits = PengajuanLimit::with('anggota')
                ->whereIn('status', $limStatuses)
                ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
                ->get();
            $cache = KetuaPengajuanLimitController::preloadPinjaman($allLimits);
            $allLimits->each(function (PengajuanLimit $p) use ($items, $cache, $canLimBend, $canLimKetua) {
                if ($p->status === 'diajukan' && $canLimBend) {
                    $items->push($this->envelopeLimit($p, $cache, 'bendahara', 'Bendahara', 'Tinjau'));
                } elseif ($p->status === 'approved_bendahara' && $canLimKetua) {
                    $items->push($this->envelopeLimit($p, $cache, 'ketua', 'Ketua', 'Putuskan'));
                }
            });
        }

        // 7. Aktivasi Anggota
        if ($permissions->contains('aktivasi.approve-ketua') && ($notif['menunggu_aktivasi'] ?? 0) > 0) {
            PengajuanAktivasi::with(['anggota.user'])->where('status', 'diajukan')->get()
                ->each(fn (PengajuanAktivasi $p) => $items->push($this->envelopeAktivasi($p, 'Setujui')));
        }

        // 8. Penghapusan Pinjaman (khusus yang bisa diproses oleh user ini)
        $penghapusanMenunggu->each(fn ($item) => $items->push($item));

        return $items
            ->sortBy([['sort_ts', 'asc'], ['uid', 'asc']])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, string>  $permissions
     * @param  Collection<int, array<string, mixed>>  $penghapusanRiwayat
     * @return array<int, array<string, mixed>>
     */
    private function kumpulkanRiwayat(Collection $permissions, Collection $penghapusanRiwayat, ?float $saldoBank = null): array
    {
        $items = collect();

        if ($permissions->contains('pinjaman.tinjau-admin')) {
            Pinjaman::with('anggota')->whereIn('status', ['approved_admin', 'approved_bendahara', 'aktif', 'lunas', 'ditolak'])
                ->whereNotNull('catatan_admin')->latest('updated_at')->take(12)->get()
                ->each(fn (Pinjaman $p) => $items->push($this->envelopePinjaman($p, 'admin', 'Sekretaris', 'Detail', true, $saldoBank)));
        }
        if ($permissions->contains('pinjaman.tinjau-bendahara')) {
            Pinjaman::with('anggota')->whereIn('status', ['approved_bendahara', 'approved_ketua', 'aktif', 'lunas', 'ditolak', 'dihapusbukukan'])
                ->whereNotNull('catatan_bendahara')->latest('updated_at')->take(12)->get()
                ->each(fn (Pinjaman $p) => $items->push($this->envelopePinjaman($p, 'bendahara', 'Bendahara', 'Detail', true, $saldoBank)));
        }
        if ($permissions->contains('pinjaman.approve-ketua')) {
            Pinjaman::with('anggota')->whereIn('status', ['approved_ketua', 'aktif', 'lunas', 'ditolak', 'dihapusbukukan'])
                ->whereNotNull('catatan_ketua')->latest('updated_at')->take(12)->get()
                ->each(fn (Pinjaman $p) => $items->push($this->envelopePinjaman($p, 'ketua', 'Ketua', 'Detail', true, $saldoBank)));
        }

        if ($permissions->contains('pinjaman.cairkan')) {
            Pinjaman::with(['anggota', 'dicairkanOleh:id,name'])
                ->whereIn('status', ['aktif', 'lunas', 'dihapusbukukan'])
                ->whereNotNull('tanggal_pencairan')
                ->latest('tanggal_pencairan')
                ->latest('id')
                ->take(15)
                ->get()
                ->each(function (Pinjaman $p) use ($items) {
                    $detail = [
                        'id' => $p->id,
                        'nomor_dokumen' => $p->nomor_dokumen,
                        'nominal' => (float) $p->nominal,
                        'tenor_bulan' => (int) $p->tenor_bulan,
                        'status' => $p->status,
                        'tanggal_pencairan' => $p->tanggal_pencairan?->format('d M Y'),
                        'dicairkan_oleh' => $p->dicairkanOleh?->name ?? '-',
                        'catatan_pencairan' => $p->catatan_pencairan,
                        'ada_bukti_pencairan' => (bool) $p->bukti_pencairan_path,
                        'bukti_pencairan_url' => $p->bukti_pencairan_path ? route('pinjaman.bukti-pencairan', $p->id) : null,
                        'rekening' => [
                            'bank' => $p->snapshot_bank,
                            'no_rekening' => $p->snapshot_no_rekening,
                            'atas_nama' => $p->snapshot_atas_nama,
                        ],
                        'anggota' => [
                            'nama' => $p->anggota?->nama ?? '-',
                            'no_karyawan' => $p->anggota?->no_karyawan ?? '-',
                            'cabang' => $p->anggota?->cabang ?? '-',
                            'foto_url' => $p->anggota?->foto_url,
                        ],
                    ];

                    $items->push([
                        'uid' => "riwayat-pencairan-pinjaman-{$p->id}",
                        'kategori' => 'pencairan',
                        'kategori_label' => 'Pencairan Dana',
                        'jenis_kode' => 'cair_pinjaman',
                        'jenis_label' => 'Pencairan Pinjaman',
                        'warna' => 'emerald',
                        'tahap' => 'bendahara',
                        'tahap_label' => 'Bendahara',
                        'anggota' => $this->ringkasAnggota($p->anggota),
                        'ringkasan_utama' => 'Rp '.number_format((float) $p->nominal, 0, ',', '.'),
                        'ringkasan_sub' => "Cair {$detail['tanggal_pencairan']} • {$p->snapshot_bank}",
                        'is_nominal' => true,
                        'nada_nominal' => 'default',
                        'tanggal' => $detail['tanggal_pencairan'] ?? '-',
                        'sort_ts' => ($p->tanggal_pencairan ?? $p->updated_at)?->timestamp ?? 0,
                        'status' => $p->status,
                        'aksi_label' => 'Detail',
                        'detail' => $detail,
                    ]);
                });

            Anggota::with('dicairkanResignOleh:id,name')
                ->where('status_pencairan_resign', 'dicairkan')
                ->latest('tanggal_pencairan_resign')
                ->latest('id')
                ->take(15)
                ->get()
                ->each(fn (Anggota $a) => $items->push($this->envelopePencairanResign($a, true)));
        }

        if ($permissions->contains('tabungan.kelola') || $permissions->contains('tabungan.approve-ketua') || $permissions->contains('tabungan.tinjau-admin')) {
            RekeningTabungan::with(['anggota:id,nama,no_karyawan,cabang,foto_url,tanggal_jadi_anggota', 'adminOleh:id,name', 'bendaharaOleh:id,name'])
                ->whereIn('status', ['aktif', 'ditolak'])->latest('updated_at')->take(10)->get()
                ->each(fn (RekeningTabungan $r) => $items->push($this->envelopeTabunganBuka($r, 'ketua', 'Tabungan', 'Detail', true)));

            PengajuanTransaksiTabungan::with([
                'anggota:id,nama,no_karyawan,cabang,foto_url',
                'rekening:id,no_rekening,saldo,tanggal_buka',
                'adminOleh:id,name',
                'bendaharaOleh:id,name',
                'ketuaOleh:id,name',
            ])
                ->whereIn('status', ['disetujui', 'ditolak'])
                ->latest('updated_at')
                ->take(12)
                ->get()
                ->each(function (PengajuanTransaksiTabungan $p) use ($items) {
                    $jenisKode = $p->jenis === 'setor' ? 'tabungan_setor' : 'tabungan_tarik';
                    $items->push($this->envelopeTabunganTransaksi($p, 'tabungan', 'Tabungan', $jenisKode, 'bendahara', 'Tabungan', 'Detail', true));
                });
        }

        if ($permissions->contains('pinjaman.tinjau-bendahara')) {
            PengajuanPercepatan::with([
                'pinjaman' => fn ($q) => $q->with('anggota')->withCount('angsuranBelumBayar'),
                'angsuranBaru' => fn ($q) => $q->orderBy('cicilan_ke'),
            ])->whereIn('status', ['approved_bendahara', 'aktif', 'ditolak'])
                ->whereNotNull('catatan_bendahara')->latest('updated_at')->take(10)->get()
                ->each(fn (PengajuanPercepatan $p) => $items->push($this->envelopePercepatan($p, 'bendahara', 'Bendahara', 'Detail', true)));
        }
        if ($permissions->contains('pinjaman.approve-ketua')) {
            PengajuanPercepatan::with([
                'pinjaman' => fn ($q) => $q->with('anggota')->withCount('angsuranBelumBayar'),
                'angsuranBaru' => fn ($q) => $q->orderBy('cicilan_ke'),
            ])->whereIn('status', ['aktif', 'ditolak'])
                ->whereNotNull('catatan_ketua')->latest('updated_at')->take(10)->get()
                ->each(fn (PengajuanPercepatan $p) => $items->push($this->envelopePercepatan($p, 'ketua', 'Ketua', 'Detail', true)));
        }

        if ($permissions->contains('limit.tinjau-bendahara')) {
            $raw = PengajuanLimit::with('anggota')->whereIn('status', ['approved_bendahara', 'disetujui', 'ditolak'])
                ->whereNotNull('catatan_bendahara')->latest('updated_at')->take(10)->get();
            $cache = KetuaPengajuanLimitController::preloadPinjaman($raw);
            $raw->each(fn (PengajuanLimit $p) => $items->push($this->envelopeLimit($p, $cache, 'bendahara', 'Bendahara', 'Detail', true)));
        }
        if ($permissions->contains('limit.approve-ketua')) {
            $raw = PengajuanLimit::with('anggota')->whereIn('status', ['disetujui', 'ditolak'])
                ->latest('updated_at')->take(10)->get();
            $cache = KetuaPengajuanLimitController::preloadPinjaman($raw);
            $raw->each(fn (PengajuanLimit $p) => $items->push($this->envelopeLimit($p, $cache, 'ketua', 'Ketua', 'Detail', true)));
        }

        if ($permissions->contains('aktivasi.approve-ketua')) {
            PengajuanAktivasi::with(['anggota.user'])->whereIn('status', ['disetujui', 'ditolak'])
                ->latest('updated_at')->take(10)->get()
                ->each(fn (PengajuanAktivasi $p) => $items->push($this->envelopeAktivasi($p, 'Detail', true)));
        }

        $penghapusanRiwayat->take(15)->each(fn ($item) => $items->push($item));

        return $items
            ->sortByDesc('sort_ts')
            ->take(50)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopePinjaman(
        Pinjaman $p,
        string $tahap,
        string $tahapLabel,
        string $aksiLabel,
        bool $isRiwayat = false,
        ?float $saldoBank = null,
    ): array {
        $detail = $this->formatPinjaman->format($p, withLimit: $tahap === 'bendahara' && ! $isRiwayat, saldoBank: $saldoBank);
        $nominal = (float) ($detail['nominal_disetujui_bendahara'] ?? $detail['nominal_diminta'] ?? $p->nominal);
        $tenor = (int) ($detail['tenor_disetujui_bendahara'] ?? $detail['tenor_diminta'] ?? $p->tenor_bulan);

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."pinjaman-{$tahap}-{$p->id}",
            'kategori' => 'pinjaman',
            'kategori_label' => 'Pinjaman',
            'jenis_kode' => 'pinjaman_baru',
            'jenis_label' => 'Pengajuan Pinjaman',
            'warna' => 'navy',
            'tahap' => $tahap,
            'tahap_label' => $tahapLabel,
            'anggota' => $this->ringkasAnggota($p->anggota),
            'ringkasan_utama' => 'Rp '.number_format($nominal, 0, ',', '.'),
            'ringkasan_sub' => trim("Tenor {$tenor} bln".($p->keperluan ? " • {$p->keperluan}" : '')),
            'is_nominal' => true,
            'nada_nominal' => 'default',
            'tanggal' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
            'sort_ts' => ($isRiwayat ? $p->updated_at : $p->tanggal_pengajuan)?->timestamp ?? 0,
            'status' => $isRiwayat ? $p->status : ($tahap === 'admin' ? 'pending' : $p->status),
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopeTabunganBuka(RekeningTabungan $r, string $tahap, string $tahapLabel, string $aksiLabel, bool $isRiwayat = false): array
    {
        $detail = [
            'id' => $r->id,
            'no_rekening' => $r->no_rekening,
            'status' => $r->status,
            'suku_bunga_saat_buka' => (float) $r->suku_bunga_saat_buka,
            'versi_syarat' => $r->versi_syarat,
            'tanggal_pengajuan' => $r->tanggal_pengajuan?->format('d M Y'),
            'admin_oleh' => $r->adminOleh?->name,
            'catatan_admin' => $r->catatan_admin,
            'disetujui_admin_pada' => $r->disetujui_admin_pada?->format('d M Y H:i'),
            'bendahara_oleh' => $r->bendaharaOleh?->name,
            'catatan_bendahara' => $r->catatan_bendahara,
            'disetujui_bendahara_pada' => $r->disetujui_bendahara_pada?->format('d M Y H:i'),
            'anggota' => $r->anggota ? [
                'id' => $r->anggota->id,
                'nama' => $r->anggota->nama,
                'no_karyawan' => $r->anggota->no_karyawan,
                'cabang' => $r->anggota->cabang,
                'foto_url' => $r->anggota->foto_url,
                'tanggal_jadi_anggota' => $r->anggota->tanggal_jadi_anggota?->format('d M Y'),
            ] : null,
        ];

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."tabungan-buka-{$tahap}-{$r->id}",
            'kategori' => 'tabungan',
            'kategori_label' => 'Tabungan',
            'jenis_kode' => 'tabungan_buka',
            'jenis_label' => 'Buka Rekening',
            'warna' => 'sky',
            'tahap' => $tahap,
            'tahap_label' => $tahapLabel,
            'anggota' => $this->ringkasAnggota($r->anggota),
            'ringkasan_utama' => 'Pembukaan Rekening',
            'ringkasan_sub' => "Tarif {$detail['suku_bunga_saat_buka']}%/thn • S&K {$r->versi_syarat}",
            'is_nominal' => false,
            'nada_nominal' => 'default',
            'tanggal' => $detail['tanggal_pengajuan'] ?? '-',
            'sort_ts' => ($isRiwayat ? $r->updated_at : ($r->tanggal_pengajuan ?? $r->created_at))?->timestamp ?? 0,
            'status' => $r->status,
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopeTabunganTransaksi(
        PengajuanTransaksiTabungan $p,
        string $kategori,
        string $kategoriLabel,
        string $jenisKode,
        string $tahap,
        string $tahapLabel,
        string $aksiLabel,
        bool $isRiwayat = false
    ): array {
        $detail = $this->mapPengajuanTabunganBendahara()($p);
        $isSetor = $p->jenis === 'setor';
        $prefixNominal = $isSetor ? '+' : '';
        $jenisLabel = match ($jenisKode) {
            'cair_tabungan' => $p->jenis === 'tutup_rekening' ? 'Cair Tutup Rekening' : 'Pencairan Tabungan',
            'tabungan_setor' => 'Setoran Tabungan',
            default => $p->jenis === 'tutup_rekening' ? 'Tutup Rekening' : 'Penarikan Tabungan',
        };

        $tujuan = $p->rekening_tujuan_snapshot
            ? "{$p->rekening_tujuan_snapshot['nama_bank']} {$p->rekening_tujuan_snapshot['no_rekening']}"
            : "Via {$p->kanal}";

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."{$kategori}-trx-{$tahap}-{$p->id}",
            'kategori' => $kategori,
            'kategori_label' => $kategoriLabel,
            'jenis_kode' => $jenisKode,
            'jenis_label' => $jenisLabel,
            'warna' => $kategori === 'pencairan' ? 'emerald' : 'sky',
            'tahap' => $tahap,
            'tahap_label' => $tahapLabel,
            'anggota' => $this->ringkasAnggota($p->anggota),
            'ringkasan_utama' => $prefixNominal.'Rp '.number_format((float) $p->nominal, 0, ',', '.'),
            'ringkasan_sub' => trim(($p->rekening?->no_rekening ?? '-').' • '.($isSetor ? "Via {$p->kanal}" : $tujuan)),
            'is_nominal' => true,
            'nada_nominal' => $isSetor ? 'emerald' : 'rose',
            'tanggal' => ($p->tanggal_transaksi ?? $p->created_at)?->format('d M Y') ?? '-',
            'sort_ts' => ($isRiwayat ? $p->updated_at : ($p->disetujui_ketua_pada ?? $p->created_at))?->timestamp ?? 0,
            'status' => $p->status,
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopePercepatan(PengajuanPercepatan $p, string $tahap, string $tahapLabel, string $aksiLabel, bool $isRiwayat = false): array
    {
        $detail = $this->formatPercepatan($p, $tahap === 'bendahara' ? 'diajukan' : 'approved_bendahara', ! $isRiwayat);

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."percepatan-{$tahap}-{$p->id}",
            'kategori' => 'percepatan',
            'kategori_label' => 'Ubah Tenor',
            'jenis_kode' => 'percepatan',
            'jenis_label' => $detail['tipe_label'],
            'warna' => 'violet',
            'tahap' => $tahap,
            'tahap_label' => $tahapLabel,
            'anggota' => $this->ringkasAnggota($p->pinjaman?->anggota),
            'ringkasan_utama' => "{$p->tenor_lama} → {$p->tenor_baru} bln",
            'ringkasan_sub' => "Pinjaman #{$p->pinjaman_id} • Sisa {$detail['pinjaman']['sisa_angsuran']}x cicilan",
            'is_nominal' => false,
            'nada_nominal' => 'default',
            'tanggal' => $detail['tanggal_pengajuan'],
            'sort_ts' => ($isRiwayat ? $p->updated_at : $p->tanggal_pengajuan)?->timestamp ?? 0,
            'status' => $isRiwayat ? ($p->status === 'ditolak' ? 'ditolak' : 'lunas') : 'pending',
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @param  array<string, mixed>  $cache
     * @return array<string, mixed>
     */
    private function envelopeLimit(PengajuanLimit $p, array $cache, string $tahap, string $tahapLabel, string $aksiLabel, bool $isRiwayat = false): array
    {
        $detail = KetuaPengajuanLimitController::formatItem($cache)($p);
        $targetLimit = $tahap === 'ketua' && $p->limit_disetujui_bendahara !== null
            ? (float) $p->limit_disetujui_bendahara
            : (float) $p->limit_diminta;

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."limit-{$tahap}-{$p->id}",
            'kategori' => 'limit',
            'kategori_label' => 'Tambah Limit',
            'jenis_kode' => 'limit',
            'jenis_label' => 'Kenaikan Limit',
            'warna' => 'amber',
            'tahap' => $tahap,
            'tahap_label' => $tahapLabel,
            'anggota' => $this->ringkasAnggota($p->anggota),
            'ringkasan_utama' => 'Rp '.number_format($targetLimit, 0, ',', '.'),
            'ringkasan_sub' => 'Dari Rp '.number_format((float) $p->limit_saat_ini, 0, ',', '.'),
            'is_nominal' => true,
            'nada_nominal' => 'default',
            'tanggal' => $detail['tanggal_pengajuan'],
            'sort_ts' => ($isRiwayat ? $p->updated_at : $p->tanggal_pengajuan)?->timestamp ?? 0,
            'status' => $isRiwayat ? ($p->status === 'ditolak' ? 'ditolak' : ($p->status === 'approved_bendahara' ? 'approved_bendahara' : 'disetujui')) : ($tahap === 'bendahara' ? 'pending' : $p->status),
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopeAktivasi(PengajuanAktivasi $p, string $aksiLabel, bool $isRiwayat = false): array
    {
        $detail = KetuaAktivasiController::formatItem()($p);
        $reaktivasi = $detail['anggota']['is_reaktivasi'] ?? false;

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."aktivasi-{$p->id}",
            'kategori' => 'aktivasi',
            'kategori_label' => 'Aktivasi',
            'jenis_kode' => 'aktivasi',
            'jenis_label' => $reaktivasi ? 'Re-Aktivasi Anggota' : 'Aktivasi Anggota Baru',
            'warna' => 'teal',
            'tahap' => 'ketua',
            'tahap_label' => 'Ketua',
            'anggota' => $this->ringkasAnggota($p->anggota),
            'ringkasan_utama' => $reaktivasi ? 'Re-Aktivasi' : 'Anggota Baru',
            'ringkasan_sub' => $detail['anggota']['cabang'] ?? '-',
            'is_nominal' => false,
            'nada_nominal' => 'default',
            'tanggal' => $detail['tanggal_pengajuan'],
            'sort_ts' => ($isRiwayat ? $p->updated_at : $p->tanggal_pengajuan)?->timestamp ?? 0,
            'status' => $p->status === 'diajukan' ? 'pending' : $p->status,
            'aksi_label' => $aksiLabel,
            'detail' => $detail,
        ];
    }

    /**
     * @return array{menungguSaya: Collection, sedangBerjalan: Collection, riwayatSelesai: Collection, jumlahBerjalan: int}
     */
    private function kumpulkanPenghapusan(User $user, string $peranLabel, string $view = 'menunggu'): array
    {
        $berjalanStatus = PengajuanPenghapusanPinjaman::STATUS_BERJALAN;

        $relations = [
            'pinjaman',
            'anggota',
            'pengaju:id,name,no_karyawan',
            'approverPengawas3:id,name,no_karyawan',
            'approverPengawas2:id,name,no_karyawan',
            'approverPengawas1:id,name,no_karyawan',
            'penolak:id,name,no_karyawan',
        ];

        $formatItem = function (PengajuanPenghapusanPinjaman $p) use ($user, $peranLabel) {
            $detail = [
                'id' => $p->id,
                'nomor_dokumen' => $p->nomor_dokumen,
                'pinjaman_id' => $p->pinjaman_id,
                'pinjaman_nomor_dokumen' => $p->pinjaman?->nomor_dokumen ?? ('#'.$p->pinjaman_id),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'disetujui_pada' => $p->disetujui_pada?->format('d M Y, H:i'),
                'alasan' => $p->alasan,
                'status' => $p->status,
                'status_label' => $p->statusLabelDinamis(),
                'jumlah_pengawas_setuju' => $p->jumlahPengawasSetuju(),
                'nominal_pinjaman' => (float) $p->nominal_pinjaman,
                'total_pokok_terbayar' => (float) $p->total_pokok_terbayar,
                'total_bunga_terbayar' => (float) $p->total_bunga_terbayar,
                'sisa_cicilan' => (int) $p->sisa_cicilan,
                'sisa_pokok' => (float) $p->sisa_pokok,
                'sisa_bunga' => (float) $p->sisa_bunga,
                'sisa_total_tagihan' => (float) $p->sisa_total_tagihan,
                'anggota' => [
                    'id' => $p->anggota?->id,
                    'nama' => $p->anggota?->nama ?? '-',
                    'no_karyawan' => $p->anggota?->no_karyawan ?? '-',
                    'no_anggota' => $p->anggota?->no_anggota ?? '-',
                    'cabang' => $p->anggota?->cabang ?? '-',
                    'foto_url' => $p->anggota?->foto_url,
                    'status' => $p->anggota?->status ?? '-',
                ],
                'pengaju_nama' => $p->pengaju?->name ?? '-',
                'tahap_ditolak' => $p->tahap_ditolak,
                'tahap_ditolak_label' => $p->tahap_ditolak ? (PengajuanPenghapusanPinjaman::TAHAP_DITOLAK_LABEL[$p->tahap_ditolak] ?? $p->tahap_ditolak) : null,
                'catatan_tolak' => $p->catatan_tolak,
                'ditolak_pada' => $p->ditolak_pada?->format('d M Y, H:i'),
                'penolak_nama' => $p->penolak?->name,
                'bisa_diproses' => $this->penghapusanService->bisaDiprosesOleh($p, $user),
                'timeline' => $p->getTimelineApproval(),
            ];

            $bisaDiproses = $detail['bisa_diproses'];
            $ringkasanSub = $p->status === 'ditolak'
                ? ('Ditolak '.($detail['tahap_ditolak_label'] ?? 'Pengawas').($p->catatan_tolak ? " • {$p->catatan_tolak}" : ''))
                : "{$detail['sisa_cicilan']}x sisa cicilan • {$detail['status_label']}";

            return [
                'raw_status' => $p->status,
                'bisa_diproses' => $bisaDiproses,
                'envelope' => [
                    'uid' => "penghapusan-{$p->id}",
                    'kategori' => 'penghapusan',
                    'kategori_label' => 'Penghapusan',
                    'jenis_kode' => 'penghapusan',
                    'jenis_label' => 'Penghapusan Pinjaman',
                    'warna' => 'rose',
                    'tahap' => null,
                    'tahap_label' => $bisaDiproses ? $peranLabel : $detail['status_label'],
                    'anggota' => $this->ringkasAnggota($p->anggota),
                    'ringkasan_utama' => 'Rp '.number_format((float) $p->sisa_pokok, 0, ',', '.'),
                    'ringkasan_sub' => $ringkasanSub,
                    'is_nominal' => true,
                    'nada_nominal' => 'rose',
                    'tanggal' => $detail['tanggal_pengajuan'],
                    'sort_ts' => ($p->disetujui_pada ?? $p->tanggal_pengajuan ?? $p->created_at)?->timestamp ?? 0,
                    'status' => $p->status,
                    'aksi_label' => $bisaDiproses ? 'Putuskan' : 'Detail',
                    'detail' => $detail,
                ],
            ];
        };

        if ($view === 'riwayat') {
            $riwayatSelesai = PengajuanPenghapusanPinjaman::with($relations)
                ->whereIn('status', ['disetujui', 'ditolak'])
                ->latest('created_at')
                ->latest('id')
                ->take(15)
                ->get()
                ->map($formatItem)
                ->pluck('envelope')
                ->values();

            $jumlahBerjalan = PengajuanPenghapusanPinjaman::whereIn('status', $berjalanStatus)->count();

            return [
                'menungguSaya' => collect(),
                'sedangBerjalan' => collect(),
                'riwayatSelesai' => $riwayatSelesai,
                'jumlahBerjalan' => $jumlahBerjalan,
            ];
        }

        $berjalan = PengajuanPenghapusanPinjaman::with($relations)
            ->whereIn('status', $berjalanStatus)
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map($formatItem);

        return [
            'menungguSaya' => $berjalan->where('bisa_diproses', true)->pluck('envelope')->values(),
            'sedangBerjalan' => $berjalan->pluck('envelope')->values(),
            'riwayatSelesai' => collect(),
            'jumlahBerjalan' => $berjalan->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasAnggota($anggota): array
    {
        return [
            'nama' => $anggota?->nama ?? '-',
            'no_karyawan' => $anggota?->no_karyawan ?? '-',
            'cabang' => $anggota?->cabang ?? '-',
            'foto_url' => $anggota?->foto_url,
        ];
    }

    private function mapPengajuanTabunganBendahara(): \Closure
    {
        return fn (PengajuanTransaksiTabungan $p) => [
            'id' => $p->id,
            'rekening_id' => $p->rekening_tabungan_id,
            'no_rekening' => $p->rekening?->no_rekening,
            'saldo_rekening' => (float) ($p->rekening?->saldo ?? 0),
            'tanggal_buka' => $p->rekening?->tanggal_buka?->format('d M Y'),
            'jenis' => $p->jenis,
            'kanal' => $p->kanal,
            'nominal' => (float) $p->nominal,
            'tanggal_transaksi' => $p->tanggal_transaksi?->format('d M Y'),
            'catatan_anggota' => $p->catatan_anggota,
            'rekening_tujuan' => $p->rekening_tujuan_snapshot,
            'status' => $p->status,
            'ada_bukti' => (bool) $p->bukti_path,
            'bukti_mime' => $p->bukti_mime,
            'bukti_nama_asli' => $p->bukti_nama_asli,
            'bukti_url' => $p->bukti_path ? route('tabungan.bukti.pengajuan', ['pengajuan' => $p->id, 'tipe' => 'setor']) : null,
            'admin_oleh' => $p->adminOleh?->name,
            'catatan_admin' => $p->catatan_admin,
            'disetujui_admin_pada' => $p->disetujui_admin_pada?->format('d M Y H:i'),
            'bendahara_oleh' => $p->bendaharaOleh?->name,
            'catatan_bendahara' => $p->catatan_bendahara,
            'disetujui_bendahara_pada' => $p->disetujui_bendahara_pada?->format('d M Y H:i'),
            'ketua_oleh' => $p->ketuaOleh?->name,
            'catatan_ketua' => $p->catatan_ketua,
            'disetujui_ketua_pada' => $p->disetujui_ketua_pada?->format('d M Y H:i'),
            'created_at' => $p->created_at?->format('d M Y H:i'),
            'anggota' => $p->anggota ? [
                'id' => $p->anggota->id,
                'nama' => $p->anggota->nama,
                'no_karyawan' => $p->anggota->no_karyawan,
                'cabang' => $p->anggota->cabang,
                'foto_url' => $p->anggota->foto_url,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPercepatan(PengajuanPercepatan $p, string $statusPreview, bool $denganPreview = true): array
    {
        $tipeLabel = [
            'percepat' => 'Percepat Pelunasan',
            'perpanjang' => 'Perpanjang Tenor',
            'lunas_total' => 'Lunas Sekarang',
        ][$p->tipe] ?? $p->tipe;

        $data = [
            'id' => $p->id,
            'tipe' => $p->tipe,
            'tipe_label' => $tipeLabel,
            'tenor_lama' => $p->tenor_lama,
            'tenor_baru' => $p->tenor_baru,
            'keterangan' => $p->keterangan,
            'status' => $p->status,
            'catatan_bendahara' => $p->catatan_bendahara,
            'catatan_ketua' => $p->catatan_ketua,
            'bulan_berlaku' => $p->bulan_berlaku,
            'nominal_final' => $p->nominal_final !== null ? (float) $p->nominal_final : null,
            'tanggal_pengajuan' => $p->tanggal_pengajuan->format('d M Y'),
            'pinjaman' => [
                'id' => $p->pinjaman->id,
                'nominal' => (float) $p->pinjaman->nominal,
                'persentase_bunga' => (float) $p->pinjaman->persentase_bunga,
                'tenor_bulan' => $p->pinjaman->tenor_bulan,
                'sisa_angsuran' => $p->pinjaman->sisaAngsuran(),
            ],
            'anggota' => [
                'nama' => $p->pinjaman->anggota->nama,
                'no_anggota' => $p->pinjaman->anggota->no_anggota,
                'no_karyawan' => $p->pinjaman->anggota->no_karyawan,
                'cabang' => $p->pinjaman->anggota->cabang,
                'foto_url' => $p->pinjaman->anggota->foto_url,
                'jabatan' => $p->pinjaman->anggota->jabatan,
                'lama_keanggotaan_tahun' => round($p->pinjaman->anggota->lama_keanggotaan_tahun, 1),
            ],
        ];

        if ($denganPreview && $p->status === $statusPreview) {
            $data['preview'] = $this->percepatanService->preview($p->pinjaman, $p->tipe, $p->tenor_baru);
        }

        if ($p->status === 'aktif') {
            $angsuranBaru = $p->relationLoaded('angsuranBaru')
                ? $p->angsuranBaru->sortBy('cicilan_ke')->values()
                : $p->angsuranBaru()->orderBy('cicilan_ke')->get();

            $data['angsuran_baru'] = $angsuranBaru->map(fn ($a) => [
                'id' => $a->id,
                'cicilan_ke' => $a->cicilan_ke,
                'nominal_pokok' => (float) $a->nominal_pokok,
                'nominal_bunga' => (float) $a->nominal_bunga,
                'total_bayar' => (float) $a->total_bayar,
                'status' => $a->status,
                'tanggal_jatuh_tempo' => $a->tanggal_jatuh_tempo->format('Y-m-d'),
            ])->all();
        }

        return $data;
    }

    private function labelPeranUser(User $user): string
    {
        if ($user->hasRole('super_admin')) {
            return 'Super Admin';
        }
        if ($user->hasRole('pengawas')) {
            return $user->labelJabatanPengawas() ?? 'Pengawas';
        }
        if ($user->hasRole('ketua_koperasi')) {
            return 'Ketua Koperasi';
        }
        if ($user->hasRole('bendahara')) {
            return 'Bendahara';
        }
        if ($user->hasRole('sekretaris')) {
            return 'Sekretaris';
        }

        return 'Pengurus';
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopePencairanResign(Anggota $a, bool $isRiwayat = false): array
    {
        $settlement = $a->resigned_settlement_json ?? [];
        $totalDikembalikan = round((float) ($settlement['total_dikembalikan'] ?? 0), 2);
        $docNo = $settlement['doc_no'] ?? '-';
        $bank = $a->resign_snapshot_bank ?? ($settlement['rekening_tujuan']['nama_bank'] ?? null);
        $noRek = $a->resign_snapshot_no_rekening ?? ($settlement['rekening_tujuan']['no_rekening'] ?? null);
        $atasNama = $a->resign_snapshot_atas_nama ?? ($settlement['rekening_tujuan']['atas_nama'] ?? null);

        $komponen = [];
        if (($settlement['kembali_pokok'] ?? 0) > 0 || ($settlement['kembali_wajib'] ?? 0) > 0) {
            $komponen[] = 'Simpanan';
        }
        if (($settlement['kembali_tabungan'] ?? 0) > 0) {
            $komponen[] = 'Tabungan';
        }
        $komponenLabel = ! empty($komponen) ? implode(' + ', $komponen) : 'Pengembalian';
        $rekRingkas = ($bank || $noRek) ? trim(($bank ?? '').' '.($noRek ?? '')) : null;

        $subBagian = $isRiwayat
            ? array_filter([
                $a->tanggal_pencairan_resign ? 'Cair '.$a->tanggal_pencairan_resign->format('d M Y') : null,
                $a->resign_akun_kas_pencairan === 'kas_kecil' ? 'Kas Kecil' : ($bank ?? 'Bank'),
                $docNo !== '-' ? $docNo : null,
            ])
            : array_filter([
                $komponenLabel,
                $rekRingkas,
                $docNo !== '-' ? $docNo : null,
            ]);

        return [
            'uid' => ($isRiwayat ? 'riwayat-' : '')."pencairan-resign-{$a->id}",
            'kategori' => 'pencairan',
            'kategori_label' => 'Pencairan Dana',
            'jenis_kode' => 'cair_resign',
            'jenis_label' => 'Pencairan Resign',
            'warna' => 'emerald',
            'tahap' => 'bendahara',
            'tahap_label' => 'Bendahara',
            'anggota' => $this->ringkasAnggota($a),
            'ringkasan_utama' => 'Rp '.number_format($totalDikembalikan, 0, ',', '.'),
            'ringkasan_sub' => implode(' • ', $subBagian),
            'is_nominal' => true,
            'nada_nominal' => 'default',
            'tanggal' => ($isRiwayat ? $a->tanggal_pencairan_resign : $a->tanggal_resign)?->format('d M Y') ?? '-',
            'sort_ts' => ($isRiwayat ? ($a->tanggal_pencairan_resign ?? $a->updated_at) : ($a->tanggal_resign ?? $a->updated_at))?->timestamp ?? 0,
            'status' => $isRiwayat ? 'dicairkan' : 'menunggu_pencairan',
            'aksi_label' => $isRiwayat ? 'Detail' : 'Cairkan',
            'detail' => [
                'id' => $a->id,
                'status' => $isRiwayat ? 'dicairkan' : 'menunggu_pencairan',
                'status_anggota' => $a->status,
                'nomor_dokumen' => $docNo,
                'tanggal_resign' => $a->tanggal_resign?->format('d M Y') ?? '-',
                'alasan_resign' => $a->alasan_resign ?? '-',
                'nominal' => $totalDikembalikan,
                'terbilang' => TerbilangHelper::angkaKeTerbilang($totalDikembalikan).' rupiah',
                'kembali_pokok' => (float) ($settlement['kembali_pokok'] ?? 0),
                'kembali_wajib' => (float) ($settlement['kembali_wajib'] ?? 0),
                'kembali_tabungan' => (float) ($settlement['kembali_tabungan'] ?? 0),
                'tabungan_no_rekening' => $settlement['tabungan_no_rekening'] ?? null,
                'tagihan_pelunasan' => (float) ($settlement['tagihan_pelunasan'] ?? 0),
                'dana_sosial_hangus' => (float) ($settlement['dana_sosial_hangus'] ?? 0),
                'akun_kas' => $a->resign_akun_kas_pencairan,
                'tanggal_pencairan' => $a->tanggal_pencairan_resign?->format('d M Y'),
                'dicairkan_oleh' => $a->dicairkanResignOleh?->name ?? ($settlement['dicairkan_oleh'] ?? '-'),
                'catatan_pencairan' => $a->catatan_pencairan_resign,
                'ada_bukti_pencairan' => (bool) $a->bukti_pencairan_resign_path,
                'bukti_pencairan_url' => $a->bukti_pencairan_resign_path ? route('anggota.bukti-pencairan-resign', $a->id) : null,
                'slip_resign_url' => route('anggota.slip-resign', $a->id),
                'rekening' => ($bank || $noRek) ? [
                    'bank' => $bank ?? '-',
                    'no_rekening' => $noRek ?? '-',
                    'atas_nama' => $atasNama ?? $a->nama,
                ] : null,
                'anggota' => [
                    'id' => $a->id,
                    'nama' => $a->nama,
                    'no_karyawan' => $a->no_karyawan ?? '-',
                    'cabang' => $a->cabang ?? '-',
                    'foto_url' => $a->foto_url,
                ],
            ],
        ];
    }
}
