<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Status follow up yang bisa diatur admin (halaman Template Follow Up).
 * target: calon_siswa (riwayat di follow_ups) atau siswa (riwayat di enrollment_follow_ups).
 * Riwayat menyimpan status sebagai teks, jadi ubah nama harus ikut memperbarui riwayat (renameUsages).
 */
class FollowUpStatus extends Model
{
    /** color => [label, class badge di tabel] */
    public const COLORS = [
        'yellow' => ['Kuning', 'badge-pending'],
        'green'  => ['Hijau', 'badge-completed'],
        'red'    => ['Merah', 'badge-cancelled'],
    ];

    protected $table = 'follow_up_statuses';

    protected $fillable = ['target', 'name', 'color', 'sort_order'];

    public static function ordered(string $target)
    {
        return static::where('target', $target)->orderBy('sort_order')->orderBy('id');
    }

    /** Nama status untuk dropdown dan validasi, urut sesuai sort_order. */
    public static function names(string $target): array
    {
        return static::ordered($target)->pluck('name')->all();
    }

    /** Status awal (pertama di urutan). Fallback kalau semua status terhapus. */
    public static function defaultName(string $target): string
    {
        return static::names($target)[0] ?? ($target === 'siswa' ? 'Sudah Dihubungi' : 'Pending');
    }

    /** [nama status => class badge] untuk tabel. */
    public static function badgeMap(string $target): array
    {
        return static::ordered($target)->get()
            ->mapWithKeys(fn (self $s) => [$s->name => $s->badgeClass()])
            ->all();
    }

    public function badgeClass(): string
    {
        return self::COLORS[$this->color][1] ?? 'badge-pending';
    }

    /** Berapa kali status ini dipakai di riwayat follow up (dan di template untuk siswa). */
    public function usageCount(): int
    {
        if ($this->target === 'siswa') {
            return EnrollmentFollowUp::where('status', $this->name)->count()
                + FollowUpTemplate::where('target', 'siswa')->where('status_trigger', $this->name)->count();
        }

        return DB::table('follow_ups')
            ->where('followupable_type', CandidateStudent::class)
            ->where('status', $this->name)
            ->count();
    }

    /** Dipanggil setelah nama diubah: riwayat (dan pemicu template) yang memakai nama lama ikut diganti. */
    public function renameUsages(string $oldName): void
    {
        if ($oldName === $this->name) {
            return;
        }

        if ($this->target === 'siswa') {
            EnrollmentFollowUp::where('status', $oldName)->update(['status' => $this->name]);
            FollowUpTemplate::where('target', 'siswa')->where('status_trigger', $oldName)->update(['status_trigger' => $this->name]);

            return;
        }

        DB::table('follow_ups')
            ->where('followupable_type', CandidateStudent::class)
            ->where('status', $oldName)
            ->update(['status' => $this->name]);
    }
}