<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ShuDetail;
use App\Services\Keuangan\ShuService;
use App\Services\Security\PinSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ShuController extends Controller
{
    public function __construct(private ShuService $service) {}

    public function pilih(Request $request, ShuDetail $detail): RedirectResponse
    {
        $user = auth()->user();
        $anggota = $user->anggota;

        abort_unless($anggota && (int) $detail->anggota_id === (int) $anggota->id, 403);

        $rules = [
            'pilihan' => ['required', 'in:cairkan,tabungkan'],
            'rekening_mode' => ['required_if:pilihan,cairkan', 'nullable', 'in:tersimpan,baru'],
            'rekening_id' => ['required_if:rekening_mode,tersimpan', 'nullable', 'integer'],
            'nama_bank' => ['required_if:rekening_mode,baru', 'nullable', 'string', 'max:100'],
            'no_rekening' => ['required_if:rekening_mode,baru', 'nullable', 'string', 'max:50'],
            'atas_nama' => ['required_if:rekening_mode,baru', 'nullable', 'string', 'max:100'],
            'pin' => $user->hasPin()
                ? ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/']
                : ['nullable', 'string', 'size:6', 'regex:/^[0-9]{6}$/'],
        ];

        $validated = $request->validate($rules, [
            'pilihan.required' => 'Silakan pilih cara penyaluran SHU terlebih dahulu.',
            'rekening_mode.required_if' => 'Silakan pilih rekening tersimpan atau masukkan rekening baru.',
            'rekening_id.required_if' => 'Pilih salah satu rekening bank tujuan.',
            'nama_bank.required_if' => 'Nama bank wajib diisi.',
            'no_rekening.required_if' => 'Nomor rekening wajib diisi.',
            'atas_nama.required_if' => 'Nama pemilik rekening wajib diisi.',
            'pin.required' => 'PIN keamanan wajib dimasukkan untuk mengonfirmasi pilihan SHU.',
            'pin.size' => 'PIN keamanan harus 6 digit angka.',
            'pin.regex' => 'PIN keamanan hanya boleh berisi angka.',
        ]);

        if ($user->hasPin()) {
            $pinCheck = app(PinSecurityService::class)->verify($user, (string) $request->pin, $request);
            if (! $pinCheck['valid']) {
                if ($pinCheck['locked_out']) {
                    return redirect()->route('login')->withErrors([
                        'pin' => $pinCheck['message'],
                    ]);
                }

                return back()->withErrors([
                    'pin' => $pinCheck['message'],
                ]);
            }
        }

        $rekening = null;
        if ($validated['pilihan'] === 'cairkan') {
            $rekening = [
                'mode' => $validated['rekening_mode'],
                'rekening_id' => $validated['rekening_id'] ?? null,
                'nama_bank' => $validated['nama_bank'] ?? null,
                'no_rekening' => $validated['no_rekening'] ?? null,
                'atas_nama' => $validated['atas_nama'] ?? null,
            ];
        }

        try {
            $hasil = $this->service->pilihPenyaluranAnggota(
                $detail,
                $anggota,
                $validated['pilihan'],
                $rekening,
                $user->id,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors([
                'shu' => $e->getMessage(),
            ]);
        }

        $pesan = $hasil->ditabungkan()
            ? 'SHU Anda sebesar Rp '.number_format((float) $hasil->shu_bersih, 0, ',', '.').' berhasil dimasukkan ke saldo tabungan.'
            : 'Pilihan pencairan SHU ke rekening '.$hasil->rekening_bank.' '.$hasil->rekening_nomor.' berhasil disimpan.';

        return back()->with('status', $pesan);
    }
}
