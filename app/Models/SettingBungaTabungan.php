<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettingBungaTabungan extends Model
{
    use HasFactory;

    protected $table = 'setting_bunga_tabungan';

    protected $fillable = [
        'persentase',
        'berlaku_dari_tanggal',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'persentase' => 'decimal:2',
        'berlaku_dari_tanggal' => 'date',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        $clear = static function (): void {
            if (! app()->runningInConsole() && app()->bound('request')) {
                $attrs = request()->attributes;
                foreach (array_keys($attrs->all()) as $k) {
                    if (str_starts_with($k, 'memo.setting_bunga_tabungan_aktif')) {
                        $attrs->remove($k);
                    }
                }
            }
        };

        static::saved($clear);
        static::deleted($clear);
    }

    public static function tarifAktifPada(?CarbonInterface $tanggal = null): ?self
    {
        $batasBerikut = ($tanggal ?? now())->copy()->addDay()->toDateString();

        return static::where('berlaku_dari_tanggal', '<', $batasBerikut)
            ->orderByDesc('berlaku_dari_tanggal')
            ->orderByDesc('id')
            ->first();
    }

    public static function persentaseAktif(?CarbonInterface $tanggal = null): float
    {
        $req = ($tanggal === null && ! app()->runningInConsole() && app()->bound('request')) ? request() : null;
        $memoKey = 'memo.setting_bunga_tabungan_aktif.'.now()->toDateString();
        if ($req && $req->attributes->has($memoKey)) {
            return (float) $req->attributes->get($memoKey);
        }

        $tarif = static::tarifAktifPada($tanggal);

        if ($tarif) {
            $nilai = (float) $tarif->persentase;
        } else {
            $terbaru = static::orderByDesc('berlaku_dari_tanggal')->orderByDesc('id')->first();
            $nilai = $terbaru ? (float) $terbaru->persentase : 2.00;
        }

        if ($req) {
            $req->attributes->set($memoKey, $nilai);
        }

        return $nilai;
    }
}
