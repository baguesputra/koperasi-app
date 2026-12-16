<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SettingSimpanan extends Model
{
    use HasFactory;

    protected $table = 'setting_simpanan';

    protected $fillable = ['jenis', 'label', 'nominal'];

    protected $casts = ['nominal' => 'decimal:2'];

    protected static function booted(): void
    {
        $clear = static function (): void {
            if (! app()->runningInConsole() && app()->bound('request')) {
                request()->attributes->remove('memo.setting_simpanan');
            }
        };

        static::saved($clear);
        static::deleted($clear);
    }

    /**
     * @return array<string, float>
     */
    public static function semuaTarif(): array
    {
        $req = (! app()->runningInConsole() && app()->bound('request')) ? request() : null;
        if ($req && $req->attributes->has('memo.setting_simpanan')) {
            return $req->attributes->get('memo.setting_simpanan');
        }

        $map = static::pluck('nominal', 'jenis')->map(fn ($v) => (float) $v)->all();

        if ($req) {
            $req->attributes->set('memo.setting_simpanan', $map);
        }

        return $map;
    }

    public static function nominal(string $jenis, float $default = 0.0): float
    {
        return (float) (static::semuaTarif()[$jenis] ?? $default);
    }
}
