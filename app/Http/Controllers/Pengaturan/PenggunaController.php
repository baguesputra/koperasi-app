<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Pinjaman;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class PenggunaController extends Controller
{
    private const ROLE_ASSIGNABLE = ['sekretaris', 'bendahara', 'ketua_koperasi', 'pengawas', 'anggota'];

    private const NO_KARYAWAN_ROOT = ['SPADM-000001', 'ADM-000001'];

    private function peranBolehDitetapkan(string $role): bool
    {
        return in_array($role, self::ROLE_ASSIGNABLE, true)
            || (auth()->user()?->hasRole('super_admin') && $role === 'super_admin');
    }

    public function index(Request $request): Response
    {
        $query = User::query()->with(['anggota', 'roles']);

        if ($request->filled('cari')) {
            $cari = $request->string('cari');
            $query->where(function ($q) use ($cari) {
                $q->where('name', 'like', "%{$cari}%")
                    ->orWhere('no_karyawan', 'like', "%{$cari}%")
                    ->orWhere('email', 'like', "%{$cari}%");
            });
        }

        if ($request->filled('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $request->string('role')));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $pengguna = $query->orderBy('name')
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
                'jabatan_pengawas' => $user->levelPengawas(),
                'label_jabatan_pengawas' => $user->labelJabatanPengawas(),
                'anggota' => $user->anggota ? [
                    'no_anggota' => $user->anggota->no_anggota,
                    'no_karyawan' => $user->anggota->no_karyawan,
                    'nama' => $user->anggota->nama,
                ] : null,
                'dilindungi' => $this->akunDilindungi($user),
            ]);

        return Inertia::render('Pengaturan/Pengguna/Index', [
            'pengguna' => $pengguna,
            // ponytail: super_admin hilang dari pilihan kecuali operator super_admin. Backend tetap gate.
            'daftarRole' => Role::orderBy('name')->pluck('name')
                ->reject(fn ($r) => $r === 'super_admin' && ! $request->user()->hasRole('super_admin'))
                ->values(),
            'filters' => $request->only(['cari', 'role', 'status']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'no_karyawan' => ['required', 'string', 'max:50', 'regex:/^(TOP-\d{6}|\d{6,16}|[A-Z]+-\d+)$/', 'unique:users,no_karyawan'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            // ponytail: super_admin hanya via gate super_admin (peranBolehDitetapkan); tanpa UI khusus.
            'role' => ['required', 'string', 'max:50', function ($attr, $value, $fail) {
                if (! $this->peranBolehDitetapkan((string) $value)) {
                    $fail('Role tidak boleh ditetapkan oleh akun Anda.');
                }
            }],
            'jabatan_pengawas' => ['nullable', 'integer', 'in:1,2,3'],
            // Login lokal dihapus (SSO-only): akun baru tanpa password lokal yang bisa ditebak.
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'no_karyawan' => $validated['no_karyawan'],
            'email' => $validated['email'] ?? null,
            // ponytail: random 32 char, tak pernah ditampilkan; login via SSO. Hapus kolom bila SSO penuh.
            'password' => Hash::make(Str::random(32)),
            'harus_ganti_password' => false,
            'status' => 'aktif',
            'jabatan_pengawas' => $validated['role'] === 'pengawas' ? ($validated['jabatan_pengawas'] ?? null) : null,
        ]);
        $user->syncRoles([$validated['role']]);

        if ($validated['status'] === 'nonaktif') {
            $user->tokens()->delete();
        }

        AuditLog::catat(
            'tambah_pengguna',
            "Akun baru dibuat untuk {$user->name} ({$user->no_karyawan}) dengan role '{$validated['role']}'.",
            null,
            ['name' => $user->name, 'no_karyawan' => $user->no_karyawan, 'role' => $validated['role']]
        );

        return back()->with('status', 'Akun pengguna berhasil dibuat.');
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'no_karyawan' => ['required', 'string', 'max:50', 'regex:/^(TOP-\d{6}|\d{6,16}|[A-Z]+-\d+)$/', 'unique:users,no_karyawan,'.$user->id],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'role' => ['required', 'string', 'max:50', function ($attr, $value, $fail) {
                if (! $this->peranBolehDitetapkan((string) $value)) {
                    $fail('Role tidak boleh ditetapkan oleh akun Anda.');
                }
            }],
            'jabatan_pengawas' => ['nullable', 'integer', 'in:1,2,3'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        if ($user->id === auth()->id() && $validated['role'] !== $user->getRoleNames()->first()) {
            return back()->withErrors(['pengguna' => 'Tidak dapat mengubah role akun sendiri.']);
        }

        if ($this->akunDilindungi($user)) {
            return back()->withErrors(['pengguna' => 'Akun utama sistem tidak dapat diubah oleh pengguna lain.']);
        }

        $dataLama = [
            'name' => $user->name,
            'no_karyawan' => $user->no_karyawan,
            'email' => $user->email,
            'role' => $user->getRoleNames()->first(),
            'status' => $user->status,
            'jabatan_pengawas' => $user->jabatan_pengawas,
        ];

        $user->update([
            'name' => $validated['name'],
            'no_karyawan' => $validated['no_karyawan'],
            'email' => $validated['email'] ?? null,
            'status' => $validated['status'],
            'jabatan_pengawas' => $validated['role'] === 'pengawas' ? ($validated['jabatan_pengawas'] ?? $user->jabatan_pengawas) : null,
        ]);
        $user->syncRoles([$validated['role']]);

        if ($validated['status'] === 'nonaktif') {
            $user->tokens()->delete();
        }

        AuditLog::catat(
            'update_pengguna',
            "Akun {$user->name} diperbarui.",
            $dataLama,
            [
                'name' => $validated['name'],
                'no_karyawan' => $validated['no_karyawan'],
                'email' => $validated['email'] ?? null,
                'role' => $validated['role'],
                'status' => $validated['status'],
            ]
        );

        return back()->with('status', 'Akun pengguna berhasil diperbarui.');
    }

    public function resetPassword(Request $request, User $user)
    {
        if ($this->akunDilindungi($user)) {
            return back()->withErrors(['pengguna' => 'Akun utama sistem tidak dapat di-reset password-nya.']);
        }

        $request->validate(['password' => ['required', 'string', 'min:8']]);

        $user->update([
            'password' => Hash::make($request->password),
            'harus_ganti_password' => false,
        ]);
        // ponytail: cabut token API agar sesi lama tak selamat dari reset. Logout semua perangkat bila perlu.
        $user->tokens()->delete();

        AuditLog::catat('reset_password_pengguna', "Kata sandi akun {$user->name} ({$user->no_karyawan}) di-reset oleh pengurus.", null, ['user_id' => $user->id]);

        return back()->with('status', 'Kata sandi berhasil di-reset.');
    }

    public function resetPin(Request $request, User $user)
    {
        if ($this->akunDilindungi($user)) {
            return back()->withErrors(['pengguna' => 'Akun utama sistem tidak dapat di-reset PIN-nya.']);
        }

        $user->update([
            'pin' => null,
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);
        $user->tokens()->delete();

        AuditLog::catat(
            'reset_pin_pengguna',
            "PIN akun {$user->name} ({$user->no_karyawan}) di-reset oleh pengurus (".auth()->user()->name.').',
            null,
            ['user_id' => $user->id]
        );

        return back()->with('status', "PIN akun {$user->name} berhasil di-reset. Pengguna akan diminta membuat PIN baru saat login.");
    }

    public function toggleStatus(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['pengguna' => 'Tidak dapat menonaktifkan akun yang sedang Anda gunakan.']);
        }

        if ($this->akunDilindungi($user)) {
            return back()->withErrors(['pengguna' => 'Akun utama sistem tidak dapat diubah statusnya oleh pengguna lain.']);
        }

        if ($user->status === 'nonaktif') {
            $user->update(['status' => 'aktif']);
            $status = 'diaktifkan';
        } else {
            $user->update(['status' => 'nonaktif']);
            // ponytail: nonaktif = tendang semua perangkat.
            $user->tokens()->delete();
            $status = 'dinonaktifkan';
        }

        AuditLog::catat('ubah_status_pengguna', "Akun {$user->name} ({$user->no_karyawan}) di{$status}.", null, ['status' => $user->fresh()->status]);

        return back()->with('status', "Akun {$user->name} berhasil di{$status}.");
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['pengguna' => 'Tidak dapat menghapus akun yang sedang Anda gunakan.']);
        }

        if ($this->akunDilindungi($user)) {
            return back()->withErrors(['pengguna' => 'Akun utama sistem tidak dapat dihapus.']);
        }

        $punyaRelasi = $user->anggota()->exists()
            || Pinjaman::where('pengaju_user_id', $user->id)->exists()
            || AuditLog::where('user_id', $user->id)->exists();

        if ($punyaRelasi) {
            return back()->withErrors(['pengguna' => 'Akun memiliki riwayat data terkait. Nonaktifkan saja, jangan dihapus.']);
        }

        AuditLog::catat('hapus_pengguna', "Akun {$user->name} ({$user->no_karyawan}) dihapus.", ['name' => $user->name, 'no_karyawan' => $user->no_karyawan], null);

        $user->delete();

        return back()->with('status', 'Akun pengguna berhasil dihapus.');
    }

    private function akunDilindungi(User $user): bool
    {
        if (in_array($user->no_karyawan, self::NO_KARYAWAN_ROOT, true)) {
            return true;
        }

        return $user->hasRole('super_admin') && ! auth()->user()?->hasRole('super_admin');
    }
}
