<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\ScheduleJournalUnlock;
use App\Models\TeacherLeave;
use App\Models\TeachingJournal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ubah jadwal pertemuan: satu pertemuan saja, atau pertemuan ini dan seterusnya.
 * Hanya hari/jam/ruang yang berubah. Ganti guru lewat izin guru (teacher_leaves).
 */
class ClassSessionRescheduleService
{
    public function __construct(private ClassScheduleService $schedules)
    {
    }

    /* ---------------------------------------------------------- */
    /*  Satu pertemuan saja                                        */
    /* ---------------------------------------------------------- */

    public function rescheduleOne(ClassSession $session, array $data): ClassSession
    {
        $this->assertEditable($session);
        $slot = $this->slotFrom($session, $data);

        return DB::transaction(function () use ($session, $slot, $data) {
            $this->assertNotPast($slot['date']);
            $this->assertNoOpenLeave($session);
            $this->assertSlotFree($session, $slot, [$session->id]);

            // Di luar jam tersedia guru: boleh, tapi admin harus mencentang konfirmasi.
            if ($session->teacher_id
                && empty($data['confirm_outside_availability'])
                && ! $this->schedules->isTeacherAvailable(
                    (int) $session->teacher_id,
                    ClassScheduleService::DAYS[Carbon::parse($slot['date'])->dayOfWeekIso - 1],
                    $slot['start'],
                    $slot['end'],
                )) {
                throw ValidationException::withMessages([
                    'availability' => 'Jadwal baru di luar jam tersedia guru. Centang konfirmasi kalau guru sudah setuju.',
                ]);
            }

            $this->move($session, $slot, $data['reason'] ?? null);

            // Pertemuan boleh dipindah melewati pertemuan lain; nomor pertemuan menyesuaikan urutan tanggal.
            if ($session->kind === 'Regular' && $session->class_id) {
                $this->renumberAfterMove((int) $session->class_id, (int) $session->id);
            }

            $this->refreshClassEndDate($session->class_id);

            return $session->fresh();
        });
    }

    /* ---------------------------------------------------------- */
    /*  Pertemuan ini dan seterusnya                               */
    /* ---------------------------------------------------------- */

    /** @return int jumlah pertemuan yang dipindah */
    public function rescheduleFollowing(ClassSession $session, array $data): int
    {
        $this->assertEditable($session);

        $old = $session->schedule;

        if ($session->kind !== 'Regular' || ! $old) {
            throw ValidationException::withMessages([
                'scope' => 'Kelas pengganti / pertemuan manual hanya bisa diubah untuk satu pertemuan.',
            ]);
        }

        if (! $old->isCurrent()) {
            throw ValidationException::withMessages([
                'scope' => 'Pola jadwal pertemuan ini sudah ditutup, tidak bisa diubah "seterusnya".',
            ]);
        }

        $slot      = $this->slotFrom($session, $data);
        $newDay    = ClassScheduleService::DAYS[Carbon::parse($slot['date'])->dayOfWeekIso - 1];
        $targetDow = Carbon::parse($slot['date'])->dayOfWeekIso - 1; // 0 = Senin
        $teacherId = $session->teacher_id ?? $old->teacher_id ?? $session->class?->teacher_id;
        $row       = [
            'day'        => $newDay,
            'start_time' => substr($slot['start'], 0, 5),
            'end_time'   => substr($slot['end'], 0, 5),
        ];

        // Pola mingguan baru harus muat di jam tersedia guru & tidak bentrok antar kelas / antar pola
        if ($teacherId) {
            $this->schedules->assertTeacherAvailable((int) $teacherId, [$row]);
            $this->schedules->assertTeacherFree((int) $teacherId, [$row], $session->class_id);
        }

        $sameClassClash = ClassSchedule::where('class_id', $old->class_id)
            ->whereNull('effective_until')
            ->where('id', '!=', $old->id)
            ->where('day', $newDay)
            ->where('start_time', '<', $slot['end'])
            ->where('end_time', '>', $slot['start'])
            ->exists();

        if ($sameClassClash) {
            throw ValidationException::withMessages([
                'session_date' => "Bentrok dengan pola jadwal lain di kelas yang sama pada hari {$newDay}.",
            ]);
        }

        return DB::transaction(function () use ($session, $old, $slot, $newDay, $targetDow, $data) {

            // Pertemuan yang ikut berpindah: yang diklik + berikutnya (nomor lebih besar)
            // dari pola yang sama, belum terkunci, dan tidak pernah dipindah satu-satu.
            $sessions = ClassSession::with('schedule')
                ->where('class_schedule_id', $old->id)
                ->where('kind', 'Regular')
                ->where('status', 'Scheduled')
                ->where('session_number', '>=', $session->session_number)
                ->orderBy('session_number')
                ->get()
                ->filter(fn (ClassSession $s) => $s->id === $session->id
                    || (! $s->isLocked() && ! $s->deviatesFromPattern()))
                ->values();

            $ids  = $sessions->pluck('id')->all();
            $plan = [];

            $prev = ClassSession::where('class_id', $session->class_id)
                ->where('session_number', '<', $session->session_number)
                ->where('status', '!=', 'Cancelled')
                ->max('session_date');
            $prev = $prev ? Carbon::parse($prev) : null;

            // 1) Susun & validasi semua tanggal baru dulu (belum ada yang disimpan)
            foreach ($sessions as $s) {
                $newDate = $s->id === $session->id
                    ? Carbon::parse($slot['date'])
                    : $s->session_date->copy()->startOfWeek(Carbon::MONDAY)->addDays($targetDow);

                if ($prev && $newDate->lte($prev)) {
                    throw ValidationException::withMessages([
                        'session_date' => 'Urutan pertemuan jadi tidak valid: tanggal baru bertabrakan dengan pertemuan sebelum/sesudahnya.',
                    ]);
                }

                $this->assertNotPast($newDate->toDateString());
                $this->assertNoOpenLeave($s);
                $this->assertSlotFree($s, ['date' => $newDate->toDateString()] + $slot, $ids);

                $plan[] = [$s, $newDate->toDateString()];
                $prev   = $newDate;
            }

            // Cek urutan seluruh pertemuan kelas, termasuk pertemuan setelahnya yang
            // tidak ikut pindah (terkunci / pernah dipindah satu-satu).
            $moved = [];
            foreach ($plan as [$s, $date]) {
                $moved[$s->id] = ['date' => $date, 'start' => $slot['start']];
            }
            $this->assertOrderKept($session->class_id, $moved);

            // 2) Pola mingguan: ubah di tempat kalau belum punya riwayat, kalau sudah tutup & buat versi baru
            $patternDate = ($session->original_date ?? $session->session_date)->toDateString();

            $hasHistory = $old->teachingJournals()->exists()
                || $old->sessions()->whereDate('session_date', '<', $patternDate)->exists();

            $pattern = [
                'day'        => $newDay,
                'start_time' => $slot['start'],
                'end_time'   => $slot['end'],
                'room'       => $slot['room'] ?? $old->room, // Home Visit: ruang pola dipertahankan
            ];

            if ($hasHistory) {
                $old->closeOn(Carbon::parse($patternDate)->subDay()->toDateString());

                $new = ClassSchedule::create($pattern + [
                    'class_id'        => $old->class_id,
                    'teacher_id'      => $old->teacher_id,
                    'focus'           => $old->focus,
                    'effective_from'  => min($patternDate, $slot['date']),
                    'effective_until' => null,
                ]);
            } else {
                $old->update($pattern);
                $new = $old;
            }

            // 3) Pindahkan pertemuan & arahkan ke pola yang berlaku
            foreach ($plan as [$s, $date]) {
                $this->move($s, ['date' => $date] + $slot, $data['reason'] ?? null, $new->id);
            }

            if ($new->id !== $old->id) {
                ClassSession::whereIn('id', $ids)->update(['class_schedule_id' => $new->id]);
            }

            $this->refreshClassEndDate($session->class_id);

            return count($plan);
        });
    }

    /* ---------------------------------------------------------- */
    /*  Helper                                                     */
    /* ---------------------------------------------------------- */

    /**
     * Setelah satu pertemuan Regular dipindah, nomor pertemuan kelas disesuaikan supaya tetap urut
     * menurut tanggal + jam. Contoh: ke-1 Senin dan ke-2 Rabu, ke-1 dipindah ke Kamis -> Rabu jadi
     * ke-1 dan Kamis jadi ke-2. Kumpulan nomornya tidak berubah (celah nomor tetap), hanya tukar posisi.
     * Hanya pertemuan yang dipindah yang dicari posisinya; data lama yang sudah tidak urut tidak disentuh.
     * Pertemuan yang nomornya harus berubah tapi sudah punya jurnal / selesai tidak boleh dinomori ulang.
     */
    private function renumberAfterMove(int $classId, int $movedId): void
    {
        $all = ClassSession::where('class_id', $classId)
            ->where('kind', 'Regular')
            ->where('status', '!=', 'Cancelled')
            ->whereNotNull('session_number')
            ->orderBy('session_number')
            ->get();

        $moved = $all->firstWhere('id', $movedId);
        if (! $moved) {
            return;
        }

        $at = fn (ClassSession $s) => $s->session_date->toDateString() . ' ' . substr((string) $s->start_time, 0, 8);

        $others  = $all->reject(fn (ClassSession $s) => $s->id === $movedId)->values();
        $movedAt = $at($moved);
        $pos     = $others->filter(fn (ClassSession $s) => $at($s) < $movedAt)->count();

        $order = $others->slice(0, $pos)->push($moved)->concat($others->slice($pos))->values();
        $nums  = $all->pluck('session_number')->all();   // sudah menaik (orderBy session_number)

        $changes = [];   // id => nomor baru
        foreach ($order as $i => $s) {
            if ((int) $s->session_number !== (int) $nums[$i]) {
                $changes[$s->id] = (int) $nums[$i];
            }
        }

        if (! $changes) {
            return;
        }

        foreach ($order as $s) {
            if (isset($changes[$s->id]) && $s->isLocked()) {
                throw ValidationException::withMessages([
                    'session_date' => "Urutan pertemuan berubah, tetapi pertemuan ke-{$s->session_number} sudah punya jurnal / selesai "
                        . 'sehingga nomornya tidak bisa diganti. Pilih tanggal yang tidak melewati pertemuan tersebut.',
                ]);
            }
        }

        // Kosongkan dulu supaya aman bila ada unique index (class_id, session_number), lalu isi nomor baru.
        ClassSession::whereIn('id', array_keys($changes))->update(['session_number' => null]);
        foreach ($changes as $id => $number) {
            ClassSession::whereKey($id)->update(['session_number' => $number]);
        }
    }

    /**
     * Pastikan urutan pertemuan Regular satu kelas (menurut session_number) tetap
     * menaik setelah pemindahan. Hanya pasangan yang melibatkan pertemuan yang
     * dipindah yang diperiksa, jadi data lama yang sudah tidak urut tidak ikut memblokir.
     *
     * @param array<int, array{date: string, start: string}> $moved  id pertemuan => slot barunya
     */
    private function assertOrderKept(int $classId, array $moved): void
    {
        $all = ClassSession::where('class_id', $classId)
            ->where('kind', 'Regular')
            ->where('status', '!=', 'Cancelled')
            ->whereNotNull('session_number')
            ->orderBy('session_number')
            ->get();

        $prev = null;

        foreach ($all as $s) {
            $isMoved = isset($moved[$s->id]);

            $at = $isMoved
                ? Carbon::parse($moved[$s->id]['date'] . ' ' . $moved[$s->id]['start'])
                : Carbon::parse($s->session_date->toDateString() . ' ' . Carbon::parse($s->start_time)->format('H:i:s'));

            if ($prev && ($isMoved || $prev['moved']) && $at->lt($prev['at'])) {
                throw ValidationException::withMessages([
                    'session_date' => "Urutan pertemuan jadi tidak valid: pertemuan ke-{$s->session_number} "
                        . '(' . $at->format('d-m-Y H:i') . ") jatuh sebelum pertemuan ke-{$prev['no']} "
                        . '(' . $prev['at']->format('d-m-Y H:i') . ').',
                ]);
            }

            $prev = ['at' => $at, 'no' => $s->session_number, 'moved' => $isMoved];
        }
    }

    private function slotFrom(ClassSession $s, array $data): array
    {
        $minutes = abs((int) Carbon::parse($s->start_time)->diffInMinutes(Carbon::parse($s->end_time)));
        $start   = Carbon::parse($data['start_time']);

        // Jam selesai diisi admin; kalau tidak dikirim, durasi lama dipertahankan
        $end = filled($data['end_time'] ?? null)
            ? Carbon::parse($data['end_time'])
            : $start->copy()->addMinutes($minutes);

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_time' => 'Jam selesai harus setelah jam mulai.']);
        }

        // Ruangan opsional: kolom ruangan di form dikosongkan = belum diisi (null), bisa diisi nanti.
        // Bila form tidak mengirim kolom ruangan sama sekali, ruangan lama dipertahankan.
        $room = $s->location_type === 'Studio' && array_key_exists('room', $data)
            ? (trim((string) $data['room']) === '' ? null : $data['room'])
            : $s->room;

        if ($s->location_type === 'Studio' && $room === 'Online') {
            throw ValidationException::withMessages(['room' => 'Pertemuan offline tidak bisa memakai ruangan "Online". Kosongkan atau pilih ruangan studio.']);
        }

        return [
            'date'  => Carbon::parse($data['session_date'])->toDateString(),
            'start' => $start->format('H:i:s'),
            'end'   => $end->format('H:i:s'),
            'room'  => $room,
        ];
    }

    private function move(ClassSession $s, array $slot, ?string $reason, ?int $newScheduleId = null): void
    {
        $oldDate = $s->session_date ? Carbon::parse($s->session_date)->toDateString() : null;
        $targetScheduleId = $newScheduleId ?? $s->class_schedule_id;

        $s->update([
            'original_date'     => $s->original_date ?? $s->session_date,
            'session_date'      => $slot['date'],
            'start_time'        => $slot['start'],
            'end_time'          => $slot['end'],
            'room'              => $slot['room'],
            'change_reason'     => $reason,
            'class_schedule_id' => $targetScheduleId,
        ]);

        // Sinkronkan teaching_journals terkait sesi ini
        $journal = TeachingJournal::where('class_session_id', $s->id)->first();
        if (! $journal && $s->class_schedule_id && $oldDate) {
            $journal = TeachingJournal::where('class_schedule_id', $s->class_schedule_id)
                ->whereDate('session_date', $oldDate)
                ->whereNull('class_session_id')
                ->first();
        }

        if ($journal) {
            $journalUpdates = [
                'session_date'     => $slot['date'],
                'start_time'       => substr($slot['start'], 0, 5),
                'end_time'         => substr($slot['end'], 0, 5),
                'class_session_id' => $s->id,
            ];
            if ($targetScheduleId) {
                $journalUpdates['class_schedule_id'] = $targetScheduleId;
            }
            $journal->update($journalUpdates);

            // Sinkronkan attendances terkait jurnal ini
            Attendance::where('teaching_journal_id', $journal->id)->update([
                'attendance_date' => $slot['date'],
                'session_date'    => $slot['date'],
            ]);
        }

        // Sinkronkan schedule_journal_unlocks bila ada
        if ($oldDate && ($s->class_schedule_id || $targetScheduleId)) {
            $unlockQuery = ScheduleJournalUnlock::whereDate('session_date', $oldDate);
            if ($s->class_schedule_id) {
                $unlockQuery->where(function ($q) use ($s, $targetScheduleId) {
                    $q->where('class_schedule_id', $s->class_schedule_id);
                    if ($targetScheduleId) {
                        $q->orWhere('class_schedule_id', $targetScheduleId);
                    }
                });
            }
            $unlockUpdates = ['session_date' => $slot['date']];
            if ($targetScheduleId) {
                $unlockUpdates['class_schedule_id'] = $targetScheduleId;
            }
            $unlockQuery->update($unlockUpdates);
        }
    }

    private function assertEditable(ClassSession $s): void
    {
        if (! $s->canBeRescheduled()) {
            throw ValidationException::withMessages([
                'session' => 'Hanya pertemuan Scheduled yang belum lewat yang bisa diubah jadwalnya.',
            ]);
        }
    }

    private function assertNotPast(string $date): void
    {
        if (Carbon::parse($date)->lt(today())) {
            throw ValidationException::withMessages(['session_date' => "Tanggal {$date} sudah lewat."]);
        }
    }

    /** Izin guru yang masih berjalan pada pertemuan ini menahan perpindahan (leave_date merujuk tanggal lama). */
    private function assertNoOpenLeave(ClassSession $s): void
    {
        if (! $s->class_schedule_id) {
            return;
        }

        $dates = array_filter([
            $s->session_date?->toDateString(),
            $s->original_date?->toDateString(),
        ]);

        $has = TeacherLeave::where('class_schedule_id', $s->class_schedule_id)
            ->whereIn('leave_date', $dates)
            ->whereIn('status', ['Pending', 'Approved'])
            ->exists();

        if ($has) {
            throw ValidationException::withMessages([
                'session' => 'Pertemuan tanggal ' . $s->session_date->toDateString()
                    . ' punya izin guru yang masih berjalan. Selesaikan/batalkan izinnya dulu.',
            ]);
        }
    }

    /** Guru & ruang bebas pada slot baru (pertemuan yang ikut dipindah diabaikan). */
    private function assertSlotFree(ClassSession $s, array $slot, array $ignoreIds): void
    {
        if ($s->teacher_id) {
            $this->schedules->assertTeacherFreeOn(
                (int) $s->teacher_id, $slot['date'], $slot['start'], $slot['end'], $ignoreIds
            );
        }

        // Ruangan kosong (belum diisi) tidak bisa bentrok, jadi tidak dicek
        if ($s->location_type === 'Studio' && filled($slot['room'] ?? null)) {
            $this->schedules->assertRoomFreeOn(
                $slot['room'], $slot['date'], $slot['start'], $slot['end'], $ignoreIds
            );
        }
    }

    private function refreshClassEndDate(?int $classId): void
    {
        if (! $classId) {
            return;
        }

        $last = ClassSession::where('class_id', $classId)
            ->where('kind', 'Regular')
            ->where('status', '!=', 'Cancelled')
            ->max('session_date');

        if ($last) {
            ClassModel::whereKey($classId)->update(['end_date' => $last]);
        }
    }
}