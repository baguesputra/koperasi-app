<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShuPencairanBatch extends Model
{
    use HasFactory;

    protected $table = 'shu_pencairan_batch';

    protected $fillable = [
        'shu_periode_id',
        'kode_batch',
        'akun',
        'tanggal_cair',
        'jumlah_anggota',
        'total_nominal',
        'bukti_path',
        'bukti_nama_asli',
        'bukti_mime',
        'catatan',
        'jurnal_id',
        'dicairkan_oleh',
    ];

    protected $casts = [
        'tanggal_cair' => 'date',
        'jumlah_anggota' => 'integer',
        'total_nominal' => 'decimal:2',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(ShuPeriode::class, 'shu_periode_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(ShuDetail::class, 'shu_pencairan_batch_id');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(JurnalKas::class, 'jurnal_id');
    }

    public function dicairkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicairkan_oleh');
    }
}
