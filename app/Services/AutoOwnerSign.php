<?php

namespace App\Services;

use App\Http\Controllers\Owner\SignatureQueueController;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Menempel TTD Owner otomatis memakai tanda tangan di Profil Owner.
 * Proses tanda tangannya sama dengan tombol TTD di Antrean TTD (PDF, riwayat, notifikasi).
 * Kalau gagal atau Owner belum punya TTD, dokumen tetap menunggu di antrean.
 */
class AutoOwnerSign
{
    private const ACTIONS = [
        'report'      => 'signReport',
        'certificate' => 'signCertificate',
        'submission'  => 'signSubmission',
        'expense'     => 'signExpense',
    ];

    public static function sign(string $type, Model $document): bool
    {
        if (! config("owner_sign.{$type}")) {
            return false;
        }

        $owner = User::whereHas('level', fn ($q) => $q->where('nama_level', 'Owner'))
            ->whereNotNull('signature_path')
            ->orderBy('id')
            ->get()
            ->first(fn ($u) => Storage::disk('public')->exists($u->signature_path));

        if (! $owner) {
            return false;
        }

        $actor = Auth::user();

        try {
            // Sementara bertindak sebagai Owner (hanya selama request ini, sesi login tidak berubah)
            Auth::setUser($owner);
            app()->call(
                [app(SignatureQueueController::class), self::ACTIONS[$type]],
                [$type => $document]
            );

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        } finally {
            if ($actor) {
                Auth::setUser($actor);
            }
        }
    }
}