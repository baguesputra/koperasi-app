<?php

namespace App\Http\Controllers;

use App\Exports\AuditLogExport;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\GateSyncLog;
use App\Models\GateSyncSetting;
use App\Models\Jabatan;
use App\Models\Perusahaan;
use App\Models\SettingBunga;
use App\Models\SettingBungaTabungan;
use App\Models\SettingChipNominal;
use App\Models\SettingLimitPinjaman;
use App\Models\SettingSimpanan;
use App\Models\SettingTabungan;
use App\Models\TabelTenor;
use App\Models\User;
use App\Models\WaLog;
use App\Services\Gate\GateClient;
use App\Services\Gate\SinkronisasiAnggotaService;
use App\Services\Gate\SinkronisasiMasterService;
use App\Services\Wa\Gateway\WaGateway;
use App\Support\AuditCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PengaturanController extends Controller
{
    private const TAB_DIPERBOLEHKAN = ['aturan-pinjaman', 'dana-operasional', 'aturan-tabungan', 'wa', 'akses', 'organisasi', 'audit'];

    private const TAB_PERMISSIONS = [
        'aturan-pinjaman' => ['pengaturan.kebijakan.lihat', 'pengaturan.kebijakan.kelola', 'pengaturan.kelola'],
        'dana-operasional' => ['pengaturan.kebijakan.lihat', 'pengaturan.kebijakan.kelola', 'pengaturan.kelola'],
        'aturan-tabungan' => ['pengaturan.kebijakan.lihat', 'pengaturan.kebijakan.kelola', 'pengaturan.kelola'],
        'wa' => ['pengaturan.wa', 'pengaturan.kelola'],
        'akses' => ['user.kelola', 'pengaturan.kelola'],
        'organisasi' => ['pengaturan.organisasi', 'pengaturan.kelola'],
        'audit' => ['pengaturan.audit.lihat', 'pengaturan.kelola'],
    ];

    private const TAB_LEGASI = [
        'bunga' => 'aturan-pinjaman',
        'limit' => 'aturan-pinjaman',
        'tenor' => 'aturan-pinjaman',
        'simpanan' => 'dana-operasional',
        'kas' => 'dana-operasional',
        'chip' => 'dana-operasional',
    ];

    private const PANEL_DIPERBOLEHKAN = ['kelola-pengguna', 'kelola-role'];

    private const MAX_AUDIT_EXPORT_ROWS = 25000;

    public function __construct(private WaGateway $wa) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $allowedTabs = array_values(array_filter(self::TAB_DIPERBOLEHKAN, function ($tab) use ($user) {
            $perms = self::TAB_PERMISSIONS[$tab] ?? ['pengaturan.kelola'];

            return $user->hasAnyPermission($perms);
        }));

        if (empty($allowedTabs)) {
            abort(403, 'Anda tidak memiliki hak akses ke Pengaturan.');
        }

        $tabDiminta = $request->input('tab');
        if ($tabDiminta && isset(self::TAB_LEGASI[$tabDiminta])) {
            return redirect()->route('pengaturan.index', array_merge(
                $request->except(['tab', 'section']),
                ['tab' => self::TAB_LEGASI[$tabDiminta], 'section' => $tabDiminta]
            ));
        }

        $tabAktif = $tabDiminta;
        if (! $tabAktif || ! in_array($tabAktif, $allowedTabs, true)) {
            $tabAktif = $allowedTabs[0];
        }

        $bisaKelolaKebijakan = $user->hasAnyPermission(['pengaturan.kebijakan.kelola', 'pengaturan.kelola']);

        $panelAktif = $request->input('panel');
        if (! in_array($panelAktif, self::PANEL_DIPERBOLEHKAN, true)) {
            $panelAktif = null;
        }

        $roleList = [];
        $daftarRole = [];
        $semuaPermission = [];
        $pengguna = null;

        if ($tabAktif === 'akses') {
            $canKelolaRole = $user->hasPermissionTo('pengaturan.kelola');

            if ($canKelolaRole) {
                $roleList = Role::withCount('users')->with('permissions')->orderBy('name')->get()
                    ->map(fn ($role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'jumlah_user' => $role->users_count,
                        'dilindungi' => in_array($role->name, ['super_admin', 'sekretaris', 'bendahara', 'ketua_koperasi', 'pengawas', 'anggota']),
                        'permissions' => $role->permissions->pluck('name')->values(),
                    ]);

                $daftarRole = $roleList->pluck('name');

                $semuaPermission = Permission::orderBy('name')->get()
                    ->groupBy(fn ($p) => explode('.', $p->name)[0]);
            } else {
                $daftarRole = Role::orderBy('name')->pluck('name');
            }

            $queryPengguna = User::query()->with(['anggota', 'roles']);

            if ($request->filled('cari')) {
                $cari = $request->string('cari');
                $queryPengguna->where(function ($q) use ($cari) {
                    $q->where('name', 'like', "%{$cari}%")
                        ->orWhere('no_karyawan', 'like', "%{$cari}%")
                        ->orWhere('email', 'like', "%{$cari}%");
                });
            }

            if ($request->filled('role')) {
                $queryPengguna->whereHas('roles', fn ($q) => $q->where('name', $request->string('role')));
            }

            if ($request->filled('status')) {
                $queryPengguna->where('status', $request->string('status'));
            }

            $pengguna = $queryPengguna->orderBy('name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'no_karyawan' => $user->no_karyawan,
                    'email' => $user->email,
                    'status' => $user->status,
                    'roles' => $user->getRoleNames()->values(),
                    'harus_ganti_password' => (bool) $user->harus_ganti_password,
                    'has_pin' => (bool) $user->pin,
                    'anggota' => $user->anggota ? [
                        'no_anggota' => $user->anggota->no_anggota,
                        'no_karyawan' => $user->anggota->no_karyawan,
                        'nama' => $user->anggota->nama,
                    ] : null,
                    'dilindungi' => in_array($user->no_karyawan, ['SPADM-000001', 'ADM-000001']),
                ]);
        }

        // Audit log (hanya diambil saat tab audit aktif)
        $auditLogs = null;
        $statAudit = null;
        $filterAudit = [];

        if ($tabAktif === 'audit') {
            $filters = $this->normalisasiFilterAudit($request);
            $filterAudit = $filters;
            $filtersTanpaTingkat = array_merge($filters, ['tingkat' => '']);

            $aksiKritis = AuditCatalog::aksiByTingkat('kritis');
            $aksiPeringatan = AuditCatalog::aksiByTingkat('peringatan');
            $kritisPlaceholders = ! empty($aksiKritis) ? implode(',', array_fill(0, count($aksiKritis), '?')) : 'NULL';
            $peringatanPlaceholders = ! empty($aksiPeringatan) ? implode(',', array_fill(0, count($aksiPeringatan), '?')) : 'NULL';

            // 1 query agregat tunggal untuk statistik sesuai basis filter (tanpa menduplikasi COUNT/DISTINCT)
            $agregat = AuditLog::query()
                ->filter($filtersTanpaTingkat)
                ->selectRaw(
                    "COUNT(*) as total_basis,
                     COALESCE(SUM(CASE WHEN aksi IN ({$kritisPlaceholders}) THEN 1 ELSE 0 END), 0) as aksi_kritis,
                     COALESCE(SUM(CASE WHEN aksi IN ({$peringatanPlaceholders}) THEN 1 ELSE 0 END), 0) as aksi_peringatan,
                     COUNT(DISTINCT user_id) as total_aktor",
                    array_merge($aksiKritis, $aksiPeringatan)
                )
                ->first();

            $aksiMigrasi = AuditCatalog::aksiMigrasi();
            $totalMigrasi = ! empty($aksiMigrasi) ? AuditLog::whereIn('aksi', $aksiMigrasi)->count() : 0;

            $auditLogs = AuditLog::with('user:id,name,no_karyawan')
                ->filter($filters)
                ->latest('created_at')
                ->latest('id')
                ->paginate($filters['per_page'])
                ->withQueryString()
                ->through(function (AuditLog $log) {
                    $meta = AuditCatalog::info($log->aksi);

                    return [
                        'id' => $log->id,
                        'aksi' => $log->aksi,
                        'aksi_label' => $meta['label'],
                        'kategori' => $meta['kategori'],
                        'kategori_label' => $meta['kategori_label'],
                        'tingkat' => $meta['tingkat'],
                        'tingkat_label' => $meta['tingkat_label'],
                        'keterangan' => $log->keterangan,
                        'data_lama' => $log->data_lama,
                        'data_baru' => $log->data_baru,
                        'has_diff' => ! empty($log->data_lama) || ! empty($log->data_baru),
                        'ip_address' => $log->ip_address,
                        'user_agent' => $log->user_agent,
                        'user' => $log->user ? [
                            'id' => $log->user->id,
                            'name' => $log->user->name,
                            'no_karyawan' => $log->user->no_karyawan,
                        ] : null,
                        'created_at' => $log->created_at?->copy()->locale('id')->translatedFormat('d M Y H:i:s'),
                        'created_at_iso' => $log->created_at?->toIso8601String(),
                        'created_at_tanggal' => $log->created_at?->copy()->locale('id')->translatedFormat('d M Y'),
                        'created_at_jam' => $log->created_at?->format('H:i:s'),
                    ];
                });

            $statAudit = [
                'total_semua' => (int) ($agregat->total_basis ?? 0),
                'total_filtered' => $auditLogs->total(),
                'total_aktor' => (int) ($agregat->total_aktor ?? 0),
                'aksi_kritis' => (int) ($agregat->aksi_kritis ?? 0),
                'aksi_peringatan' => (int) ($agregat->aksi_peringatan ?? 0),
                'total_migrasi' => $totalMigrasi,
            ];
        }

        return Inertia::render('Pengaturan/Index', [
            'tabAktif' => $tabAktif,
            'allowedTabs' => $allowedTabs,
            'bisaKelolaKebijakan' => $bisaKelolaKebijakan,
            'panelAktif' => $panelAktif,
            'sectionAktif' => $request->input('section'),
            'pengguna' => $pengguna,
            'filterPengguna' => $request->only(['cari', 'role', 'status']),
            'daftarRole' => $daftarRole,
            'roleList' => $roleList,
            'semuaPermission' => $semuaPermission,
            'limitPinjaman' => $tabAktif === 'aturan-pinjaman' ? SettingLimitPinjaman::orderBy('min_bulan')->get() : [],
            'tabelTenor' => $tabAktif === 'aturan-pinjaman' ? TabelTenor::orderBy('nominal_min')->get() : [],
            'bungaSaatIni' => $tabAktif === 'aturan-pinjaman' ? SettingBunga::orderByDesc('berlaku_dari_tanggal')->first() : null,
            'settingSimpanan' => $tabAktif === 'dana-operasional' ? SettingSimpanan::orderBy('id')->get() : [],
            'chipNominal' => $tabAktif === 'dana-operasional' ? SettingChipNominal::dikelompokkan() : [],
            'bungaTabunganSaatIni' => $tabAktif === 'aturan-tabungan' ? SettingBungaTabungan::tarifAktifPada() : null,
            'riwayatBungaTabungan' => $tabAktif === 'aturan-tabungan'
                ? SettingBungaTabungan::with('createdBy:id,name')
                    ->orderByDesc('berlaku_dari_tanggal')
                    ->orderByDesc('id')
                    ->limit(20)
                    ->get()
                    ->map(fn ($b) => [
                        'id' => $b->id,
                        'persentase' => (float) $b->persentase,
                        'berlaku_dari_tanggal' => $b->berlaku_dari_tanggal?->format('Y-m-d'),
                        'berlaku_dari_label' => $b->berlaku_dari_tanggal?->format('d M Y'),
                        'keterangan' => $b->keterangan,
                        'created_by_name' => $b->createdBy?->name ?? 'Sistem',
                    ])
                : [],
            'settingTabungan' => $tabAktif === 'aturan-tabungan' ? SettingTabungan::current() : null,
            'metodeBungaOptions' => $tabAktif === 'aturan-tabungan' ? SettingTabungan::METODE_BUNGA : [],
            'ringkasanMaster' => $tabAktif === 'organisasi' ? [
                'perusahaan' => Perusahaan::count(),
                'departemen' => Departemen::count(),
                'divisi' => Divisi::count(),
                'jabatan' => Jabatan::count(),
                'tanpaPerusahaan' => Anggota::whereNull('perusahaan_id')->count(),
                'tanpaDivisi' => Anggota::whereNull('divisi_id')->count(),
            ] : null,
            'gateStatus' => $tabAktif === 'organisasi' ? $this->statusGate() : null,
            'gateSetting' => $tabAktif === 'organisasi' ? GateSyncSetting::current() : null,
            'gateHistory' => $tabAktif === 'organisasi'
                ? GateSyncLog::with('user:id,name')->latest()->take(10)->get([
                    'id', 'kind', 'source', 'is_dry_run', 'count_baru', 'count_diperbarui', 'count_gagal',
                    'count_dilewati', 'count_nonaktif', 'count_perusahaan', 'count_departemen',
                    'count_divisi', 'count_jabatan', 'user_id', 'created_at',
                ])
                : [],
            'auditLogs' => $auditLogs,
            'statAudit' => $statAudit,
            // Evaluasi lazy via Closure agar partial reload (only: auditLogs/statAudit/filterAudit) tidak query ulang daftar user & katalog
            'daftarUserAudit' => $tabAktif === 'audit' ? fn () => User::whereIn(
                'id',
                AuditLog::whereNotNull('user_id')->distinct()->select('user_id')
            )
                ->orderBy('name')
                ->get(['id', 'name', 'no_karyawan'])
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'no_karyawan' => $u->no_karyawan,
                ])
                ->values() : [],
            'daftarKategoriAudit' => $tabAktif === 'audit' ? fn () => AuditCatalog::daftarKategori(true) : [],
            'daftarAksiAudit' => $tabAktif === 'audit' ? fn () => array_keys(AuditCatalog::semuaAksi()) : [],
            'filterAudit' => $filterAudit,
        ]);
    }

    public function updateLimit(Request $request, SettingLimitPinjaman $limit)
    {
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:100'],
            'min_bulan' => ['sometimes', 'required', 'integer', 'min:0', 'max:1200'],
            'maks_bulan' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1200'],
            'limit_maksimal' => ['sometimes', 'required', 'numeric', 'min:0'],
        ]);

        $minBaru = $data['min_bulan'] ?? $limit->min_bulan ?? 0;
        $maksBaru = array_key_exists('maks_bulan', $data) ? $data['maks_bulan'] : $limit->maks_bulan;

        if ($maksBaru !== null && $maksBaru < $minBaru) {
            return back()->withErrors(['maks_bulan' => 'Batas atas harus >= batas bawah atau dikosongkan (tanpa batas).']);
        }

        if ($this->rentangLimitBertabrakan($minBaru, $maksBaru, $limit->id)) {
            return back()->withErrors(['min_bulan' => 'Rentang masa bertabrakan dengan baris lain.']);
        }

        $nilaiLama = $limit->limit_maksimal;
        $limit->update($data);

        AuditLog::catat(
            'update_limit_pinjaman',
            "Limit '{$limit->label}' diubah dari Rp ".number_format($nilaiLama, 0, ',', '.').' menjadi Rp '.number_format($limit->limit_maksimal, 0, ',', '.'),
            ['limit_maksimal' => $nilaiLama],
            $limit->fresh()->toArray()
        );

        return back()->with('status', 'Limit pinjaman berhasil diperbarui.');
    }

    public function storeLimit(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'min_bulan' => ['required', 'integer', 'min:0', 'max:1200'],
            'maks_bulan' => ['nullable', 'integer', 'min:0', 'max:1200'],
            'limit_maksimal' => ['required', 'numeric', 'min:0'],
        ]);

        if ($data['maks_bulan'] !== null && $data['maks_bulan'] < $data['min_bulan']) {
            return back()->withErrors(['maks_bulan' => 'Batas atas harus >= batas bawah atau dikosongkan (tanpa batas).']);
        }

        if ($this->rentangLimitBertabrakan($data['min_bulan'], $data['maks_bulan'])) {
            return back()->withErrors(['min_bulan' => 'Rentang masa bertabrakan dengan baris lain.']);
        }

        $data['kategori'] = 'kustom_'.now()->format('YmdHis');
        $limit = SettingLimitPinjaman::create($data);

        AuditLog::catat('tambah_limit_pinjaman', "Rentang limit baru ditambahkan: '{$limit->label}'.", null, $limit->toArray());

        return back()->with('status', 'Rentang limit berhasil ditambahkan.');
    }

    public function destroyLimit(SettingLimitPinjaman $limit)
    {
        AuditLog::catat('hapus_limit_pinjaman', "Rentang limit dihapus: '{$limit->label}'.", $limit->toArray(), null);

        $limit->delete();

        return back()->with('status', 'Rentang limit berhasil dihapus.');
    }

    private function rentangLimitBertabrakan(int $min, ?int $maks, ?int $kecualiId = null): bool
    {
        return SettingLimitPinjaman::where('id', '!=', $kecualiId)
            ->where(function ($q) use ($min, $maks) {
                $q->where(function ($r) use ($min) {
                    $r->where('min_bulan', '<=', $min)
                        ->where(fn ($s) => $s->whereNull('maks_bulan')->orWhere('maks_bulan', '>=', $min));
                })->orWhere(function ($r) use ($min, $maks) {
                    // Awal baris lain masuk ke dalam [min, maks]
                    $r->where('min_bulan', '>=', $min);
                    if ($maks !== null) {
                        $r->where('min_bulan', '<=', $maks);
                    }
                });
            })
            ->exists();
    }

    public function storeTenor(Request $request)
    {
        $request->validate([
            'nominal_min' => ['required', 'numeric', 'min:0'],
            'nominal_max' => ['required', 'numeric', 'gt:nominal_min'],
            'tenor_maksimal_bulan' => ['required', 'integer', 'min:1'],
        ]);

        $tenor = TabelTenor::create($request->only('nominal_min', 'nominal_max', 'tenor_maksimal_bulan'));

        AuditLog::catat(
            'tambah_tenor',
            'Rentang tenor baru ditambahkan: Rp '.number_format($tenor->nominal_min, 0, ',', '.').' - Rp '.number_format($tenor->nominal_max, 0, ',', '.')." ({$tenor->tenor_maksimal_bulan} bulan)",
            null,
            $tenor->toArray()
        );

        return back()->with('status', 'Rentang tenor berhasil ditambahkan.');
    }

    public function updateTenor(Request $request, TabelTenor $tenor)
    {
        $request->validate([
            'nominal_min' => ['required', 'numeric', 'min:0'],
            'nominal_max' => ['required', 'numeric', 'gt:nominal_min'],
            'tenor_maksimal_bulan' => ['required', 'integer', 'min:1'],
        ]);

        $dataLama = $tenor->toArray();
        $tenor->update($request->only('nominal_min', 'nominal_max', 'tenor_maksimal_bulan'));

        AuditLog::catat('update_tenor', 'Rentang tenor diperbarui.', $dataLama, $tenor->fresh()->toArray());

        return back()->with('status', 'Rentang tenor berhasil diperbarui.');
    }

    public function destroyTenor(TabelTenor $tenor)
    {
        AuditLog::catat('hapus_tenor', 'Rentang tenor dihapus: Rp '.number_format($tenor->nominal_min, 0, ',', '.').' - Rp '.number_format($tenor->nominal_max, 0, ',', '.'), $tenor->toArray(), null);

        $tenor->delete();

        return back()->with('status', 'Rentang tenor berhasil dihapus.');
    }

    public function updateBunga(Request $request)
    {
        $request->validate(['persentase' => ['required', 'numeric', 'min:0', 'max:100']]);

        $bungaLama = SettingBunga::orderByDesc('berlaku_dari_tanggal')->first();

        SettingBunga::create([
            'persentase' => $request->persentase,
            'berlaku_dari_tanggal' => now(),
        ]);

        AuditLog::catat(
            'update_bunga',
            "Persentase bunga diubah dari {$bungaLama?->persentase}% menjadi {$request->persentase}%",
            ['persentase' => $bungaLama?->persentase],
            ['persentase' => $request->persentase]
        );

        return back()->with('status', 'Persentase bunga berhasil diperbarui. Berlaku untuk pengajuan baru mulai sekarang.');
    }

    public function updateSimpanan(Request $request, SettingSimpanan $setting)
    {
        $request->validate(['nominal' => ['required', 'numeric', 'min:0']]);

        $nilaiLama = $setting->nominal;
        $setting->update(['nominal' => $request->nominal]);

        AuditLog::catat(
            'update_setting_simpanan',
            "Nominal '{$setting->label}' diubah dari Rp ".number_format($nilaiLama, 0, ',', '.').' menjadi Rp '.number_format($request->nominal, 0, ',', '.'),
            ['nominal' => $nilaiLama],
            ['nominal' => $request->nominal]
        );

        return back()->with('status', 'Nominal simpanan berhasil diperbarui.');
    }

    public function updateChip(Request $request)
    {
        $grupDipakai = array_keys(SettingChipNominal::GRUP_LABEL);

        $request->validate([
            'grup' => ['required', 'string', 'in:'.implode(',', $grupDipakai)],
            'daftar' => ['required', 'array', 'min:1', 'max:'.SettingChipNominal::MAKS_PER_GRUP],
            'daftar.*' => ['required', 'numeric', 'min:1', 'max:999999999999'],
        ]);

        $grup = $request->string('grup')->toString();
        $daftar = collect($request->input('daftar'))
            ->map(fn ($n) => (float) $n)
            ->unique()
            ->values();

        SettingChipNominal::where('grup', $grup)->delete();
        foreach ($daftar as $i => $nominal) {
            SettingChipNominal::create(['grup' => $grup, 'nominal' => $nominal, 'urutan' => $i]);
        }

        Cache::forget('chip_nominal_semua');
        Cache::forget('setting_chip_nominal_grouped');

        AuditLog::catat(
            'update_chip_nominal',
            "Chip nominal '{$grup}' diubah menjadi: ".implode(', ', $daftar->map(fn ($n) => 'Rp '.number_format($n, 0, ',', '.'))->all()),
            null,
            ['grup' => $grup, 'daftar' => $daftar->all()]
        );

        return back()->with('status', 'Chip nominal berhasil diperbarui.');
    }

    public function updateBungaTabungan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'persentase' => ['required', 'numeric', 'min:0', 'max:50'],
            'berlaku_dari_tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $tarifLama = SettingBungaTabungan::tarifAktifPada();

        $baru = SettingBungaTabungan::create([
            'persentase' => $data['persentase'],
            'berlaku_dari_tanggal' => $data['berlaku_dari_tanggal'],
            'keterangan' => $data['keterangan'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        AuditLog::catat(
            'update_bunga_tabungan',
            "Suku bunga tabungan diubah dari {$tarifLama?->persentase}% menjadi {$data['persentase']}% per tahun (berlaku mulai {$data['berlaku_dari_tanggal']})",
            ['persentase' => $tarifLama?->persentase, 'berlaku_dari_tanggal' => $tarifLama?->berlaku_dari_tanggal?->format('Y-m-d')],
            ['id' => $baru->id, 'persentase' => $baru->persentase, 'berlaku_dari_tanggal' => $data['berlaku_dari_tanggal'], 'keterangan' => $data['keterangan'] ?? null]
        );

        return back()->with('status', 'Suku bunga tabungan berhasil diperbarui. Periode yang sudah dibukukan tetap memakai snapshot tarif sebelumnya.');
    }

    public function updateKetentuanTabungan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'metode_bunga' => ['required', 'in:'.implode(',', array_keys(SettingTabungan::METODE_BUNGA))],
            'min_setor' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'saldo_minimal' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'min_tarik' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'masa_tunggu_tarik_bulan' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'bank_tujuan_nama' => ['required', 'string', 'max:100'],
            'bank_tujuan_rekening' => ['required', 'string', 'max:100'],
            'bank_tujuan_atas_nama' => ['required', 'string', 'max:150'],
            'buka_rekening_aktif' => ['required', 'boolean'],
        ]);

        $setting = SettingTabungan::current();
        $dataLama = $setting->only([
            'metode_bunga', 'min_setor', 'saldo_minimal', 'min_tarik', 'masa_tunggu_tarik_bulan',
            'bank_tujuan_nama', 'bank_tujuan_rekening', 'bank_tujuan_atas_nama', 'buka_rekening_aktif',
        ]);

        $setting->update([...$data, 'updated_by' => $request->user()?->id]);

        AuditLog::catat(
            'update_setting_tabungan',
            'Ketentuan operasional Tabungan Anggota diperbarui.',
            $dataLama,
            $data
        );

        return back()->with('status', 'Ketentuan Tabungan Anggota berhasil diperbarui.');
    }

    private function statusGate(): array
    {
        $adaToken = (bool) config('services.gate.token');
        $terhubung = false;

        if ($adaToken) {
            try {
                app(GateClient::class)->ambilPerusahaan();
                $terhubung = true;
            } catch (\Throwable) {
                $terhubung = false;
            }
        }

        $syncTerakhir = static fn (string $aksi) => AuditLog::where('aksi', $aksi)->latest()->first()?->created_at?->format('d M Y H:i');

        return [
            'adaToken' => $adaToken,
            'terhubung' => $terhubung,
            'masterTerakhir' => $syncTerakhir('sinkron_master'),
            'karyawanTerakhir' => $syncTerakhir('sinkron_gate'),
        ];
    }

    public function sinkronMasterGate(Request $request, SinkronisasiMasterService $sinkron)
    {
        $request->validate([
            'company_id' => ['nullable', 'string', 'max:50'],
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $kering = (bool) $request->input('dry_run', false);

        try {
            $hasil = $sinkron->sinkron($request->input('company_id'), $kering, $request->user()->id);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('status', 'Sinkron master GATE gagal: '.$e->getMessage());
        }

        if (! $kering) {
            GateSyncLog::create([
                'kind' => 'master', 'source' => 'manual', 'is_dry_run' => false, 'user_id' => $request->user()?->id,
                'count_perusahaan' => $hasil['perusahaan'], 'count_departemen' => $hasil['departemen'],
                'count_divisi' => $hasil['divisi'], 'count_jabatan' => $hasil['jabatan'],
                'count_gagal' => count($hasil['gagal']),
            ]);
        }

        $prefix = $kering ? 'Pratinjau: ' : '';

        return back()->with(
            'status',
            $prefix.'Sinkron master GATE selesai: '.$hasil['perusahaan'].' perusahaan, '.$hasil['departemen'].' departemen, '.$hasil['divisi'].' divisi, '.$hasil['jabatan'].' jabatan.'
                .($hasil['gagal'] ? ' Gagal: '.implode(' ', array_slice($hasil['gagal'], 0, 3)) : '')
        );
    }

    public function sinkronGate(Request $request, SinkronisasiAnggotaService $sinkron)
    {
        $validated = $request->validate([
            'company_id' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'string', 'max:50'],
            'level' => ['nullable', 'string', 'max:50'],
            'dry_run' => ['nullable', 'boolean'],
            'batas' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $kering = (bool) ($validated['dry_run'] ?? false);

        $hasil = $sinkron->sinkron(
            [
                'company_id' => $validated['company_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'level' => $validated['level'] ?? null,
            ],
            $kering,
            $request->user()->id,
            $validated['batas'] ?? null,
            GateSyncSetting::current()->grace_miss_count ?? 2
        );

        if (! $kering) {
            GateSyncLog::create([
                'kind' => 'karyawan', 'source' => 'manual', 'is_dry_run' => false, 'user_id' => $request->user()?->id,
                'count_baru' => count($hasil['baru']), 'count_diperbarui' => count($hasil['diperbarui']),
                'count_gagal' => count($hasil['gagal']), 'count_dilewati' => $hasil['dilewati'],
                'count_nonaktif' => $hasil['nonaktif'] ?? 0,
            ]);
        }

        $prefix = $kering ? 'Pratinjau: ' : '';

        return back()->with(
            'status',
            $prefix.'Sinkron GATE selesai: '.count($hasil['baru']).' baru, '.count($hasil['diperbarui']).' diperbarui, '.count($hasil['gagal']).' gagal.'
                .($hasil['gagal'] ? ' '.implode(' ', array_slice($hasil['gagal'], 0, 3)) : '')
        );
    }

    public function simpanJadwalGate(Request $request)
    {
        $validated = $request->validate([
            'schedule_enabled' => 'nullable|boolean',
            'karyawan_interval_minutes' => 'required|integer|min:5|max:1440',
            'master_daily_at' => 'required|date_format:H:i',
            'jit_enabled' => 'nullable|boolean',
            'grace_miss_count' => 'required|integer|min:1|max:10',
        ]);
        $validated['schedule_enabled'] = (bool) ($validated['schedule_enabled'] ?? false);
        $validated['jit_enabled'] = (bool) ($validated['jit_enabled'] ?? false);

        GateSyncSetting::simpan($validated);

        return back()->with('status', 'Jadwal sinkron otomatis disimpan.');
    }

    public function sinkronSemuaGate(Request $request, SinkronisasiMasterService $master, SinkronisasiAnggotaService $anggota)
    {
        $validated = $request->validate([
            'company_id' => ['nullable', 'string', 'max:50'],
            'batas' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $kering = (bool) ($validated['dry_run'] ?? false);

        try {
            $m = $master->sinkron($validated['company_id'] ?? null, $kering, $request->user()->id);
            $k = $anggota->sinkron(
                ['company_id' => $validated['company_id'] ?? null],
                $kering,
                $request->user()->id,
                $validated['batas'] ?? null,
                GateSyncSetting::current()->grace_miss_count ?? 2
            );
        } catch (\Throwable $e) {
            report($e);

            return back()->with('status', 'Sinkron GATE gagal: '.$e->getMessage());
        }

        if (! $kering) {
            GateSyncLog::create([
                'kind' => 'semua', 'source' => 'manual', 'is_dry_run' => false, 'user_id' => $request->user()?->id,
                'count_baru' => count($k['baru']), 'count_diperbarui' => count($k['diperbarui']),
                'count_gagal' => count($k['gagal']), 'count_dilewati' => $k['dilewati'],
                'count_nonaktif' => $k['nonaktif'] ?? 0,
                'count_perusahaan' => $m['perusahaan'], 'count_departemen' => $m['departemen'],
                'count_divisi' => $m['divisi'], 'count_jabatan' => $m['jabatan'],
            ]);
        }

        $prefix = $kering ? 'Pratinjau: ' : '';

        return back()->with(
            'status',
            $prefix.'Selesai: '.$m['perusahaan'].' perusahaan, '.$m['departemen'].' dept, '.$m['divisi'].' divisi, '.$m['jabatan'].' jabatan; '
                .count($k['baru']).' anggota baru, '.count($k['diperbarui']).' diperbarui, '.($k['nonaktif'] ?? 0).' nonaktif, '.count($k['gagal']).' gagal.'
        );
    }

    public function waData(): JsonResponse
    {
        $status = $this->wa->status();
        $bisaKelola = $this->wa->canManageSession();

        $qr = null;
        if ($bisaKelola && $status && ! $status['connected'] && $status['has_qr']) {
            $qr = $this->wa->qr();
        }

        return response()->json([
            'terhubung' => (bool) ($status['connected'] ?? false),
            'layanan' => $status !== null,
            'bisa_kelola' => $bisaKelola,
            'gateway' => config('services.wa.gateway', 'baileys'),
            'qr' => $qr,
            'logs' => WaLog::query()
                ->latest('id')
                ->limit(50)
                ->get()
                ->map(fn ($log) => [
                    'id' => $log->id,
                    'waktu' => $log->created_at?->format('d M Y H:i'),
                    'penerima' => $log->penerima,
                    'event' => $log->event,
                    'pesan' => $log->pesan,
                    'status' => $log->status,
                    'error' => $log->error,
                ]),
        ]);
    }

    public function waLogout(): JsonResponse
    {
        if (! $this->wa->canManageSession()) {
            return response()->json(['message' => 'Sesi WhatsApp dikelola oleh penyedia layanan.'], 403);
        }

        try {
            $this->wa->logout();
        } catch (ConnectionException|RequestException) {
            return response()->json(['message' => 'Layanan WhatsApp tidak dapat dihubungi.'], 502);
        }

        return response()->json(['message' => 'Perangkat WhatsApp berhasil dikeluarkan.']);
    }

    /**
     * Export log audit ke Excel multi-sheet.
     */
    public function exportAudit(Request $request)
    {
        $filters = $this->normalisasiFilterAudit($request);
        $query = AuditLog::with('user:id,name,no_karyawan')
            ->filter($filters)
            ->latest('created_at')
            ->latest('id');

        if ((clone $query)->count() > self::MAX_AUDIT_EXPORT_ROWS) {
            return response()->json([
                'message' => 'Jumlah data melebihi batas ekspor ('.number_format(self::MAX_AUDIT_EXPORT_ROWS, 0, ',', '.').' baris). Silakan persempit rentang tanggal atau filter modul.',
            ], 422);
        }

        $namaFile = 'Audit_Log_Koperasi_'.now()->format('Ymd_His').'.xlsx';

        return (new AuditLogExport($query))->download($namaFile);
    }

    private function normalisasiFilterAudit(Request $request): array
    {
        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [20, 50, 100], true)) {
            $perPage = 20;
        }

        $tingkat = (string) $request->input('tingkat', '');
        if (! in_array($tingkat, ['kritis', 'peringatan', 'normal'], true)) {
            $tingkat = '';
        }

        $dateFrom = (string) $request->input('date_from', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateFrom = '';
        }

        $dateTo = (string) $request->input('date_to', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateTo = '';
        }

        return [
            'search' => trim((string) $request->input('search', '')),
            'user_id' => (string) $request->input('user_id', ''),
            'kategori' => (string) $request->input('kategori', ''),
            'tingkat' => $tingkat,
            'aksi' => (string) $request->input('aksi', ''),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'sertakan_migrasi' => filter_var($request->input('sertakan_migrasi', false), FILTER_VALIDATE_BOOLEAN),
            'per_page' => $perPage,
        ];
    }
}
