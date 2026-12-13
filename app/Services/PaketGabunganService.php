<?php

namespace App\Services;

use App\Models\ProgramPackage;

/**
 * Paket yang gabungan_kelompok-nya sama ditagih dalam satu invoice.
 * Kolom kosong = tidak digabung. Harga gabungan diisi di data paket, tidak ditebak.
 */
class PaketGabunganService
{
    /** ID paket satu kelompok (termasuk dirinya). */
    public function idSetara($packageId): array
    {
        $kelompok = ProgramPackage::find($packageId)?->gabungan_kelompok;

        return filled($kelompok)
            ? ProgramPackage::where('gabungan_kelompok', $kelompok)->pluck('id')->all()
            : [$packageId];
    }
}