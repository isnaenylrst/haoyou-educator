<?php

namespace App\Services;

use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\TeacherAvailability;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ClassScheduleService
{
    public const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    public const ACTIVE_STATUSES = ['Open', 'Running'];

    /**
     * Ruangan mengikuti mode kelas + cek jadwal bertabrakan dalam form yang sama.
     *
     * $roomOptional = true: kelas Offline boleh tanpa ruangan (dipakai convert kelas private).
     * Ruangan dikosongkan dan baru diisi nanti lewat Ubah Jadwal.
     */
    public function normalizeSchedules(array $rows, string $mode, bool $roomOptional = false): array
    {
        $errors = [];
        $out = [];

        foreach ($rows as $i => $row) {
            $row['room'] = isset($row['room']) ? trim($row['room']) : null;

            if ($mode === 'Online') {
                $row['room'] = 'Online';
            } elseif ($mode === 'Home Visit') {
                // Home Visit: guru ke rumah siswa, tidak memakai ruangan
                $row['room'] = null;
            } elseif (empty($row['room']) || $row['room'] === 'Online') {
                if ($roomOptional) {
                    $row['room'] = null;
                } else {
                    $errors["schedules.$i.room"] = 'Pilih ruangan untuk kelas offline.';
                }
            }
            $out[] = $row;
        }

        foreach ($out as $i => $a) {
            foreach ($out as $j => $b) {
                if ($j <= $i || $a['day'] !== $b['day']) {
                    continue;
                }
                if ($a['start_time'] < $b['end_time'] && $b['start_time'] < $a['end_time']) {
                    $errors['schedules'] = "Jadwal {$a['day']} saling bertabrakan.";
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * Setiap slot mingguan harus berada di dalam jam tersedia guru (teacher_availabilities).
     * Guru yang belum punya jam tersedia sama sekali dianggap tidak bisa dijadwalkan.
     */
    public function assertTeacherAvailable(int $teacherId, array $schedules): void
    {
        $slots = TeacherAvailability::where('teacher_id', $teacherId)->get();

        if ($slots->isEmpty()) {
            throw ValidationException::withMessages([
                'teacher_id' => 'Guru ini belum mengisi jadwal tersedia, jadi belum bisa dijadwalkan.',
            ]);
        }

        foreach ($schedules as $row) {
            $covered = $slots->contains(
                fn (TeacherAvailability $a) => $a->covers($row['day'], $row['start_time'], $row['end_time'])
            );

            if (! $covered) {
                throw ValidationException::withMessages([
                    'teacher_id' => "Guru tidak tersedia pada {$row['day']} {$row['start_time']}–{$row['end_time']}. Cek jadwal tersedia guru.",
                ]);
            }
        }
    }

    /** Lempar error kalau guru sudah mengajar di jam yang sama (pola mingguan antar kelas). */
    public function assertTeacherFree(int $teacherId, array $schedules, ?int $exceptClassId = null): void
    {
        foreach ($schedules as $row) {
            // Normalisasi ke H:i:s supaya aman walau input berformat H:i maupun H:i:s.
            $start = substr($row['start_time'], 0, 5) . ':00';
            $end   = substr($row['end_time'], 0, 5) . ':00';

            $clash = ClassModel::query()
                ->where('teacher_id', $teacherId)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->when($exceptClassId, fn ($q) => $q->where('id', '!=', $exceptClassId))
                ->whereHas('schedules', fn ($q) => $q
                    ->where('day', $row['day'])
                    ->where('start_time', '<', $end)
                    ->where('end_time', '>', $start))
                ->first(['id', 'class_name']);

            if ($clash) {
                throw ValidationException::withMessages([
                    'teacher_id' => "Guru sudah mengajar di kelas \"{$clash->class_name}\" pada {$row['day']} {$row['start_time']}–{$row['end_time']}.",
                ]);
            }
        }
    }

    /**
     * Cek bentrok guru pada TANGGAL tertentu terhadap pertemuan terjadwal (class_sessions).
     * Menangkap hal yang tidak terlihat dari pola mingguan: pertemuan yang dipindah
     * dan kelas pengganti. Pertemuan batal tidak dihitung.
     */
    public function assertTeacherFreeOn(
        int $teacherId,
        Carbon|string $date,
        string $start,
        string $end,
        int|array|null $ignoreSessionId = null,
        ?int $ignoreClassId = null,
    ): void {
        $date  = Carbon::parse($date);
        $start = substr($start, 0, 5) . ':00';
        $end   = substr($end, 0, 5) . ':00';

        $clash = ClassSession::query()
            ->where('teacher_id', $teacherId)
            ->whereDate('session_date', $date)
            ->overlapping($start, $end)
            ->when($ignoreSessionId, fn ($q) => $q->whereNotIn('id', (array) $ignoreSessionId))
            ->when($ignoreClassId, fn ($q) => $q->where(
                fn ($w) => $w->whereNull('class_id')->orWhere('class_id', '!=', $ignoreClassId)
            ))
            ->with('class:id,class_name')
            ->first();

        if ($clash) {
            $label = $clash->class?->class_name ?? 'kelas pengganti';

            throw ValidationException::withMessages([
                'teacher_id' => 'Guru sudah punya pertemuan ("' . $label . '") pada '
                    . $date->copy()->locale('id')->translatedFormat('j F Y') . ' jam '
                    . substr($start, 0, 5) . '–' . substr($end, 0, 5) . '.',
            ]);
        }
    }

    /**
     * Cek bentrok RUANG pada tanggal tertentu. Online dan ruang kosong tidak dicek.
     * $ignoreSessionIds: pertemuan yang sedang dipindah (tidak dihitung sebagai bentrok).
     */
    public function assertRoomFreeOn(
        ?string $room,
        Carbon|string $date,
        string $start,
        string $end,
        int|array|null $ignoreSessionIds = null,
    ): void {
        if (! $room || $room === 'Online') {
            return;
        }

        $date  = Carbon::parse($date);
        $start = substr($start, 0, 5) . ':00';
        $end   = substr($end, 0, 5) . ':00';

        $clash = ClassSession::query()
            ->where('location_type', 'Studio')
            ->where('room', $room)
            ->whereDate('session_date', $date)
            ->overlapping($start, $end)
            ->when($ignoreSessionIds, fn ($q) => $q->whereNotIn('id', (array) $ignoreSessionIds))
            ->with('class:id,class_name')
            ->first();

        if ($clash) {
            $label = $clash->class?->class_name ?? 'kelas pengganti';

            throw ValidationException::withMessages([
                'room' => "Ruang {$room} sudah dipakai \"{$label}\" pada "
                    . $date->copy()->locale('id')->translatedFormat('j F Y') . ' jam '
                    . substr($start, 0, 5) . '–' . substr($end, 0, 5) . '.',
            ]);
        }
    }

    /** Versi boolean dari assertTeacherAvailable untuk satu slot (dipakai untuk peringatan, bukan blokir). */
    public function isTeacherAvailable(int $teacherId, string $day, string $start, string $end): bool
    {
        return TeacherAvailability::where('teacher_id', $teacherId)->get()
            ->contains(fn (TeacherAvailability $a) => $a->covers($day, substr($start, 0, 5), substr($end, 0, 5)));
    }

    /**
     * Peta jadwal guru untuk ditampilkan ke admin saat menjadwalkan kelas.
     *   availability[teacher_id][hari] = daftar jam tersedia
     *   booked[teacher_id][hari]       = jam yang sudah terpakai kelas aktif (pola mingguan yang berlaku)
     *
     * $exceptClassId: kelas yang diabaikan (mis. kelas lama siswa yang akan ditutup saat lanjut program),
     * supaya slotnya tidak tampil sebagai bentrok.
     */
    public function teacherSlotsMap(?int $exceptClassId = null): array
    {
        $availability = TeacherAvailability::orderBy('start_time')->get()
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->groupBy('day')->map(
                fn ($day) => $day->map(fn ($a) => [
                    'start' => substr($a->start_time, 0, 5),
                    'end'   => substr($a->end_time, 0, 5),
                ])->values()
            ))
            ->toArray();

        $booked = ClassSchedule::whereNull('effective_until')
            ->when($exceptClassId, fn ($q) => $q->where('class_id', '!=', $exceptClassId))
            ->whereHas('class', fn ($q) => $q->whereNotNull('teacher_id')->whereIn('status', self::ACTIVE_STATUSES))
            ->with('class:id,teacher_id,class_name')
            ->orderBy('start_time')
            ->get()
            ->groupBy(fn ($s) => $s->class->teacher_id)
            ->map(fn ($rows) => $rows->groupBy('day')->map(
                fn ($day) => $day->map(fn ($s) => [
                    'start' => substr($s->start_time, 0, 5),
                    'end'   => substr($s->end_time, 0, 5),
                    'class' => $s->class->class_name,
                ])->values()
            ))
            ->toArray();

        return ['availability' => $availability, 'booked' => $booked];
    }

    /**
     * Simpan pola mingguan kelas. $effectiveFrom = tanggal pola mulai berlaku
     * (null = sejak awal). Pola tidak pernah dihapus, hanya ditutup lewat effective_until.
     */
    public function createSchedules(ClassModel $kelas, array $rows, Carbon|string|null $effectiveFrom = null): void
    {
        $from = $effectiveFrom ? Carbon::parse($effectiveFrom)->toDateString() : null;

        foreach ($rows as $row) {
            $kelas->schedules()->forceCreate([
                'class_id'       => $kelas->id,
                'day'            => $row['day'],
                'start_time'     => $row['start_time'],
                'end_time'       => $row['end_time'],
                'room'           => $row['room'] ?? null,
                'effective_from' => $from,
            ]);
        }
    }

    /**
     * Tanggal pertemuan ke-N (N = total_meetings paket) sesuai jadwal mingguan.
     * Satu pola = satu pertemuan, jadi hari yang punya dua pola dihitung dua kali
     * (sama seperti ClassSessionService::generate).
     */
    public function resolveEndDate($package, string $startDate, array $schedules): ?string
    {
        $meetings = (int) ($package->total_meetings ?? 0);
        if ($meetings < 1 || empty($schedules)) {
            return null;
        }

        $dayMap = [
            'Senin' => Carbon::MONDAY, 'Selasa' => Carbon::TUESDAY, 'Rabu' => Carbon::WEDNESDAY,
            'Kamis' => Carbon::THURSDAY, 'Jumat' => Carbon::FRIDAY, 'Sabtu' => Carbon::SATURDAY,
            'Minggu' => Carbon::SUNDAY,
        ];

        // Jumlah pola per hari dalam seminggu (dayOfWeek Carbon: 0 = Minggu).
        $perDay = [];
        foreach ($schedules as $s) {
            $dow = $dayMap[$s['day']];
            $perDay[$dow] = ($perDay[$dow] ?? 0) + 1;
        }

        $date = Carbon::parse($startDate);
        $count = 0;
        for ($i = 0; $i < 3650; $i++) {
            $count += $perDay[$date->dayOfWeek] ?? 0;

            if ($count >= $meetings) {
                return $date->toDateString();
            }
            $date->addDay();
        }

        return null;
    }
}