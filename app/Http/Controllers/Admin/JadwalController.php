<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CandidateStudent;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\PrivatePackage;
use App\Models\Program;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Models\TeacherLeave;
use App\Support\AdminLeaveVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class JadwalController extends Controller
{
    private const DAY_ORDER = [
        'Senin', 'Selasa', 'Rabu', 'Kamis',
        'Jumat', 'Sabtu', 'Minggu',
    ];

    private const COUNTED_ENROLLMENT_STATUSES = [
        'Active', 'Completed',
    ];

    /**
     * Ruangan bawaan (selalu tampil sebagai kolom). Ruangan lain yang diketik
     * admin di form kelas otomatis ditambah sebagai kolom baru.
     */
    private const ROOMS = [
        'Beijing', 'Basement', 'Atas', 'Kaca', 'Online',
    ];

    /** Kolom untuk pertemuan yang ruangannya kosong dan bukan Studio/Home Visit/Online. */
    private const OTHER_ROOM = 'Lainnya';

    /** Kolom khusus: pertemuan Home Visit (rumah siswa, tanpa ruangan). */
    private const HOME_VISIT_ROOM = 'Home Visit';

    /** Kolom khusus: pertemuan Studio yang ruangannya belum diisi (kelas private dari convert). */
    private const NO_ROOM = 'Belum ada ruangan';

    /** Kolom khusus, hanya tampil kalau ada isinya. */
    private const SPECIAL_COLUMNS = [self::NO_ROOM, self::OTHER_ROOM, self::HOME_VISIT_ROOM];

    private const SLOT_MINUTES = 30;

    /**
     * Warna kartu per kategori program (hue HSL). Urutan juga dipakai untuk
     * urutan legenda. "HSK Class" harus dicek sebelum "HSK Preparation" tidak
     * perlu, tetapi tiap nama harus unik agar pencocokan nama kelas aman.
     */
    public const CATEGORY_HUES = [
        'Maochong'        => 45,
        'Jianer'          => 215,
        'Hudie'           => 335,
        'Feixiang'        => 187,
        'HSK Class'       => 250,
        'HSK Preparation' => 22,
    ];

    public function index(Request $request)
    {
        $request->validate([
            'week'       => ['nullable', 'date'],
            'teacher_id' => ['nullable', 'integer'],
            'program_id' => ['nullable', 'string'],
            'room'       => ['nullable', 'string'],
            'class_id'   => ['nullable', 'integer'],
        ]);

        $filteredClass = $request->filled('class_id')
            ? ClassModel::find($request->class_id)
            : null;

        if ($request->filled('week')) {
            $anchor = Carbon::parse($request->week);
        } elseif ($filteredClass) {
            $today = Carbon::today();
            $start = Carbon::parse($filteredClass->start_date);
            $end = $filteredClass->end_date
                ? Carbon::parse($filteredClass->end_date)
                : null;

            $anchor = $today->lt($start)
                ? $start
                : ($end && $today->gt($end) ? $end : $today);
        } else {
            $anchor = Carbon::today();
        }

        $weekStart = $anchor->copy()
            ->startOfWeek(Carbon::MONDAY)
            ->startOfDay();

        $weekEnd = $weekStart->copy()
            ->addDays(6)
            ->endOfDay();

        $teacherFilter = $request->filled('teacher_id')
            ? (int) $request->teacher_id
            : null;

        $programFilter = $request->filled('program_id')
            ? $request->program_id
            : null;

        $roomFilter = $request->filled('room')
            ? trim((string) $request->room)
            : null;

        // "Kelas Kaca" dan "Kaca" dianggap ruangan yang sama saat memfilter
        $roomFilterValues = $roomFilter
            ? $this->roomVariants($roomFilter)
            : null;

        /*
        |--------------------------------------------------------------------------
        | 1. Ambil pola jadwal rutin dari class_schedules
        |--------------------------------------------------------------------------
        |
        | Ambil pola yang masa berlakunya beririsan dengan minggu yang dipilih.
        | Jangan hanya memakai activeOn($weekEnd), karena pola yang berakhir
        | di tengah minggu tetap dapat berlaku pada hari-hari sebelumnya.
        */

        $schedules = ClassSchedule::query()
            ->with([
                'class' => fn ($q) => $q
                    ->with([
                        'programPackage.program',
                        'privatePackage',
                        // Alamat Home Visit per siswa (hanya yang punya alamat) untuk detail jadwal
                        'enrollments' => fn ($e) => $e
                            ->whereNotNull('home_visit_address')
                            ->where('home_visit_address', '<>', '')
                            ->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)
                            ->with('student:id,name'),
                    ])
                    ->withCount([
                        'enrollments as students_count' => fn ($e) =>
                            $e->whereIn(
                                'status',
                                self::COUNTED_ENROLLMENT_STATUSES
                            ),
                    ]),
            ])
            ->where(function ($q) use ($weekEnd) {
                $q->whereNull('effective_from')
                    ->orWhereDate(
                        'effective_from',
                        '<=',
                        $weekEnd->toDateString()
                    );
            })
            ->where(function ($q) use ($weekStart) {
                $q->whereNull('effective_until')
                    ->orWhereDate(
                        'effective_until',
                        '>=',
                        $weekStart->toDateString()
                    );
            })
            ->when(
                $filteredClass,
                fn ($q) => $q->where(
                    'class_id',
                    $filteredClass->id
                )
            )
            ->when(
                $programFilter === 'private',
                fn ($q) => $q->whereHas(
                    'class',
                    fn ($c) => $c->whereNotNull('private_package_id')
                )
            )
            ->when(
                $programFilter && $programFilter !== 'private',
                fn ($q) => $q->whereHas(
                    'class.programPackage',
                    fn ($p) => $p->where(
                        'program_id',
                        $programFilter
                    )
                )
            )
            ->when(
                $roomFilterValues,
                fn ($q) => $q->whereIn('room', $roomFilterValues)
            )
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 2. Ambil sesi perubahan dan sesi tambahan dari class_sessions
        |--------------------------------------------------------------------------
        |
        | original_date ikut dicari supaya jadwal asal yang dipindahkan
        | ke minggu lain dapat dikenali dan tidak ditampilkan kembali.
        */

        $rows = ClassSession::query()
            ->with([
                'journal',
                'schedule',
                'enrollment.student',
                'payments',
                'teacher',
                'class' => fn ($q) => $q
                    ->with([
                        'programPackage.program',
                        'privatePackage',
                        // Alamat Home Visit per siswa (hanya yang punya alamat) untuk detail jadwal
                        'enrollments' => fn ($e) => $e
                            ->whereNotNull('home_visit_address')
                            ->where('home_visit_address', '<>', '')
                            ->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)
                            ->with('student:id,name'),
                    ])
                    ->withCount([
                        'enrollments as students_count' => fn ($e) =>
                            $e->whereIn(
                                'status',
                                self::COUNTED_ENROLLMENT_STATUSES
                            ),
                    ]),
            ])
            ->where(function ($q) use ($weekStart, $weekEnd) {
                $q->whereBetween('session_date', [
                    $weekStart->toDateString(),
                    $weekEnd->toDateString(),
                ])->orWhereBetween('original_date', [
                    $weekStart->toDateString(),
                    $weekEnd->toDateString(),
                ]);
            })
            ->when(
                $filteredClass,
                fn ($q) => $q->where(
                    'class_id',
                    $filteredClass->id
                )
            )
            ->when(
                $programFilter === 'private',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('kind', 'Replacement')
                        ->orWhereHas(
                            'class',
                            fn ($c) => $c->whereNotNull('private_package_id')
                        )
                )
            )
            ->when(
                $programFilter && $programFilter !== 'private',
                fn ($q) => $q->whereHas(
                    'class.programPackage',
                    fn ($p) => $p->where(
                        'program_id',
                        $programFilter
                    )
                )
            )
            ->when(
                $roomFilterValues,
                fn ($q) => $q->whereIn('room', $roomFilterValues)
            )
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 3. Izin guru untuk sesi yang berkaitan dengan jadwal
        |--------------------------------------------------------------------------
        */

        $scheduleIds = $schedules->pluck('id')
            ->merge($rows->pluck('class_schedule_id'))
            ->filter()
            ->unique()
            ->values();

        $leaves = TeacherLeave::query()
            ->whereIn('class_schedule_id', $scheduleIds)
            // Pengganti tampil begitu guru pengganti ACC, tanpa menunggu Kurikulum
            ->tap(fn ($q) => AdminLeaveVisibility::apply($q))
            ->whereBetween('leave_date', [
                $weekStart->copy()->subWeeks(4)->toDateString(),
                $weekEnd->copy()->addWeeks(4)->toDateString(),
            ])
            ->get([
                'id',
                'class_schedule_id',
                'leave_date',
                'replacement_teacher_id',
                'status',
            ])
            ->keyBy(
                fn ($leave) => $leave->class_schedule_id
                    . '|'
                    . Carbon::parse($leave->leave_date)->toDateString()
            );

        $teachers = Teacher::orderBy('name')
            ->get(['id', 'name', 'status']);

        $teacherNames = $teachers->pluck('name', 'id');

        $statusLabels = [
            'Conducted'   => 'Terlaksana',
            'Cancelled'   => 'Dibatalkan',
            'Rescheduled' => 'Dijadwal ulang',
        ];

        /*
        |--------------------------------------------------------------------------
        | 4. Bangkitkan jadwal rutin per tanggal
        |--------------------------------------------------------------------------
        |
        | Pola mingguan dibuat menjadi item kalender untuk setiap hari
        | yang cocok pada minggu terpilih.
        */

        $byDay = [];

        /*
         * Slot yang sudah ditempati sesi aktual (class_sessions).
         *
         * Sesi dibuat otomatis untuk setiap pertemuan, jadi pola rutin tidak
         * boleh digambar lagi di slot yang sama. Tanpa ini setiap pertemuan
         * muncul dua kali (satu dari pola, satu dari sesi) dan keduanya
         * terhitung sebagai "bentrok" karena gurunya sama.
         *
         * Pertemuan tambahan (Replacement) tidak menggantikan pola.
         */
        $occupied = [];

        foreach ($rows as $session) {
            if ($session->kind === 'Replacement') {
                continue;
            }

            $sessionDate = $session->session_date->toDateString();

            $occupied[
                'time|' . $session->class_id . '|' . $sessionDate . '|'
                . substr($session->start_time, 0, 5)
            ] = true;

            if ($session->class_schedule_id) {
                $occupied[
                    'schedule|' . $session->class_schedule_id . '|' . $sessionDate
                ] = true;

                if ($session->original_date) {
                    $occupied[
                        'schedule|' . $session->class_schedule_id . '|'
                        . $session->original_date->toDateString()
                    ] = true;
                }
            }
        }

        foreach ($schedules as $schedule) {
            $kelas = $schedule->class;

            if (! $kelas) {
                continue;
            }

            $dayIndex = array_search(
                $schedule->day,
                self::DAY_ORDER,
                true
            );

            if ($dayIndex === false) {
                continue;
            }

            $date = $weekStart->copy()
                ->addDays($dayIndex)
                ->startOfDay();

            if (
                $schedule->effective_from
                && $date->lt(
                    $schedule->effective_from->copy()->startOfDay()
                )
            ) {
                continue;
            }

            if (
                $schedule->effective_until
                && $date->gt(
                    $schedule->effective_until->copy()->startOfDay()
                )
            ) {
                continue;
            }

            /*
             * Kelas sudah berakhir: jangan gambar pola rutin setelah
             * tanggal akhir kelas.
             */
            if (
                $kelas->end_date
                && $date->gt(Carbon::parse($kelas->end_date)->startOfDay())
            ) {
                continue;
            }

            /*
             * Periksa apakah ada sesi yang menggantikan jadwal pada tanggal
             * asal ini. original_date digunakan untuk sesi yang dipindahkan.
             */
            $replacementSession = $rows->first(
                fn ($session) =>
                    (int) $session->class_schedule_id === (int) $schedule->id
                    && (
                        $session->original_date?->toDateString()=== $date->toDateString()
                        || (
                            $session->kind !== 'Replacement'
                            && $session->session_date->toDateString() === $date->toDateString()
                        )
                    )
            );

            /*
             * Jika ada sesi pengganti, jangan tampilkan jadwal rutin
             * pada slot asalnya. Sesi aktual akan diproses di bagian berikut.
             */
            if ($replacementSession) {
                continue;
            }

            /*
             * Sudah ada sesi aktual di slot ini (jadwal tidak diubah):
             * tampilkan sesinya saja, jangan gambar pola rutinnya lagi.
             */
            $dateText = $date->toDateString();

            if (
                isset($occupied['schedule|' . $schedule->id . '|' . $dateText])
                || isset($occupied[
                    'time|' . $schedule->class_id . '|' . $dateText . '|'
                    . substr($schedule->start_time, 0, 5)
                ])
            ) {
                continue;
            }

            $isPrivate = ! is_null($kelas->private_package_id);

            $programName = $kelas->programPackage
                ?->program
                ?->program_name ?? '';

            $kind = $isPrivate
                ? 'Private'
                : (
                    str_contains(strtolower($programName), 'hsk')
                        ? 'HSK'
                        : 'Daily Activity'
                );

            /*
             * ClassSchedule tidak mempunyai teacher_id pada model yang
             * diberikan. Baca teacher_id dari kelas jika kolom itu tersedia.
             */
            $teacherId = $kelas->getAttribute('teacher_id');

            if ($teacherFilter && (int) $teacherId !== $teacherFilter) {
                continue;
            }

            $startText = substr($schedule->start_time, 0, 5);
            $endText = substr($schedule->end_time, 0, 5);

            [$sh, $sm] = array_map(
                'intval',
                explode(':', $startText)
            );

            [$eh, $em] = array_map(
                'intval',
                explode(':', $endText)
            );

            $byDay[$dayIndex][] = [
                'id' => 'schedule-' . $schedule->id . '-' . $date->toDateString(),
                'session_id' => null,
                'schedule_id' => $schedule->id,
                'title' => $kelas->class_name,
                'kind' => $kind,
                'class_name' => $kelas->class_name,
                'student_name' => null,
                'teacher_id' => $teacherId,
                'teacher_name' => $teacherId
                    ? ($teacherNames[$teacherId] ?? null)
                    : null,
                'teacher_note' => null,
                'start_time' => $startText,
                'end_time' => $endText,
                'time_label' => "{$startText} – {$endText}",
                'start_min' => $sh * 60 + $sm,
                'end_min' => $eh * 60 + $em,
                'date_label' => self::DAY_ORDER[$dayIndex]
                    . ', '
                    . $date->format('d M Y'),
                'date_value' => $date->toDateString(),
                'room' => $schedule->room ?: '-',
                'room_value' => $schedule->room,
                'location_type' => null,
                'delivery_mode' => $kelas->delivery_mode,
                'home_visit_addresses' => $kelas->delivery_mode === 'Home Visit'
                    ? $this->homeVisitAddresses($kelas)
                    : [],
                'students_count' => $kelas->students_count,
                'class_id' => $kelas->id,
                'category' => $this->categoryOf($kelas->class_name, $kind),
                'session_number' => null,
                'session_total' => null,
                'meeting_label' => '-',
                'is_last_session' => false,
                'kind_note' => null,
                'fees' => [],
                'status_key' => 'Scheduled',
                'status_label' => 'Terjadwal',
                'has_conflict' => false,
                'can_complete' => false,
                'can_reschedule' => false,
                'can_reschedule_following' => false,
                'moved_from' => null,
                'change_reason' => null,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | 5. Masukkan sesi perubahan dan sesi tambahan
        |--------------------------------------------------------------------------
        */

        foreach ($rows as $s) {
            $date = $s->session_date->copy();

            /*
             * Baris dengan session_date di luar minggu hanya diambil untuk
             * mengenali jadwal asal yang dipindahkan. Jangan tampilkan
             * sesi tersebut di minggu yang salah.
             */
            if (
                $date->lt($weekStart)
                || $date->gt($weekEnd)
            ) {
                continue;
            }

            $kelas = $s->class;
            $isReplace = $s->kind === 'Replacement';

            $isPrivate = $isReplace
                || ($kelas && ! is_null($kelas->private_package_id));

            $programName = $kelas
                ?->programPackage
                ?->program
                ?->program_name ?? '';

            $kind = $isReplace
                ? 'Replacement'
                : (
                    $isPrivate
                        ? 'Private'
                        : (
                            str_contains(strtolower($programName), 'hsk')
                                ? 'HSK'
                                : 'Daily Activity'
                        )
                );

            $dayIndex = $date->dayOfWeekIso - 1;
            $journal = $s->journal;

            $leave = $leaves->get(
                $s->class_schedule_id . '|' . $date->toDateString()
            ) ?? (
                $s->original_date
                    ? $leaves->get(
                        $s->class_schedule_id
                        . '|'
                        . $s->original_date->toDateString()
                    )
                    : null
            );

            $teacherId = $s->teacher_id;
            $note = null;

            if (
                $journal
                && $journal->is_substitute
                && $journal->substitute_teacher_id
            ) {
                $teacherId = $journal->substitute_teacher_id;
                $note = 'Guru pengganti';
            } elseif ($leave && $leave->replacement_teacher_id) {
                $teacherId = $leave->replacement_teacher_id;
                $note = AdminLeaveVisibility::awaitingCurriculum($leave)
                    ? 'Guru pengganti (menunggu ACC Kurikulum)'
                    : 'Guru pengganti (izin disetujui)';
            }

            if (
                $teacherFilter
                && (int) $teacherId !== $teacherFilter
            ) {
                continue;
            }

            if ($journal) {
                $statusKey = $journal->class_status;
            } elseif ($s->status === 'Cancelled') {
                $statusKey = 'Cancelled';
            } elseif ($s->status === 'Completed') {
                $statusKey = 'Conducted';
            } else {
                $statusKey = $date->isPast() && ! $date->isToday()
                    ? 'NoJournal'
                    : 'Scheduled';
            }

            $statusLabel = match ($statusKey) {
                'NoJournal' => 'Belum ada jurnal',
                'Scheduled' => 'Terjadwal',
                default => $statusLabels[$statusKey] ?? $statusKey,
            };

            $startText = substr($s->start_time, 0, 5);
            $endText = substr($s->end_time, 0, 5);

            [$sh, $sm] = array_map(
                'intval',
                explode(':', $startText)
            );

            [$eh, $em] = array_map(
                'intval',
                explode(':', $endText)
            );

            $canReschedule = $s->canBeRescheduled();

            $studentName = $s->enrollment?->student?->name;

            $title = $kelas?->class_name
                ?? ('Pengganti' . ($studentName ? ': ' . $studentName : ''));

            $kindNote = $isReplace
                ? 'Pertemuan tambahan (di luar hitungan paket)'
                : null;

            $fees = $s->payments->map(
                fn ($payment) => [
                    'id' => $payment->id,
                    'label' => $payment->payment_type,
                    'amount' => 'Rp' . number_format(
                        (float) $payment->amount_paid,
                        0,
                        ',',
                        '.'
                    ),
                    'paid' => $payment->status === 'Paid',
                    'paid_at' => $payment->payment_date?->format('d M Y'),
                    'invoice_number' => $payment->invoice_number,
                    'invoice_url' => $payment->invoice_number
                        ? route('admin.pembayaran.invoice', $payment->id)
                        : null,
                ]
            )->values()->all();

            /*
             * Pertemuan terakhir = sesi pada/setelah tanggal akhir kelas
             * (classes.end_date). Setelah pertemuan terakhir terlaksana,
             * kartunya ikut dihapus dari jadwal.
             */
            $classEnd = $kelas?->end_date
                ? Carbon::parse($kelas->end_date)->startOfDay()
                : null;

            $isLastSession = ! $isReplace
                && $statusKey !== 'Cancelled'
                && $classEnd
                && $date->copy()->startOfDay()->gte($classEnd);

            if ($isLastSession && $statusKey === 'Conducted') {
                continue;
            }

            $sessionTotal = null;

            $meetingLabel = $isReplace
                ? 'Pertemuan tambahan'
                : (
                    $s->session_number
                        ? 'Pertemuan ke-' . $s->session_number
                            . ($isLastSession ? ' (terakhir)' : '')
                        : '-'
                );

            $byDay[$dayIndex][] = [
                'id' => 'session-' . $s->id,
                'session_id' => $s->id,
                'schedule_id' => $s->class_schedule_id,
                'title' => $title,
                'kind' => $kind,
                'class_name' => $title,
                'student_name' => $studentName,
                'teacher_id' => $teacherId,
                'teacher_name' => $teacherId
                    ? ($teacherNames[$teacherId] ?? null)
                    : null,
                'teacher_note' => $note,
                'start_time' => $startText,
                'end_time' => $endText,
                'time_label' => "{$startText} – {$endText}",
                'start_min' => $sh * 60 + $sm,
                'end_min' => $eh * 60 + $em,
                'date_label' => self::DAY_ORDER[$dayIndex]
                    . ', '
                    . $date->format('d M Y'),
                'date_value' => $date->toDateString(),
                'room' => $s->room ?: ($s->location_type ?? '-'),
                'room_value' => $s->room,
                'location_type' => $s->location_type,
                'delivery_mode' => $kelas?->delivery_mode,
                'home_visit_addresses' => $s->location_type === 'Home Visit'
                    ? $this->homeVisitAddresses($kelas, $s)
                    : [],
                'students_count' => $kelas?->students_count,
                'class_id' => $s->class_id,
                'category' => $this->categoryOf($kelas?->class_name, $kind),
                'session_number' => $s->session_number,
                'session_total' => $sessionTotal,
                'meeting_label' => $meetingLabel,
                'is_last_session' => $isLastSession,
                'kind_note' => $kindNote,
                'fees' => $fees,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'has_conflict' => false,
                'can_complete' => $s->canBeCompleted(),
                'can_reschedule' => $canReschedule,
                'can_reschedule_following' => $canReschedule
                    && $s->kind === 'Regular'
                    && (bool) $s->schedule?->isCurrent(),
                'moved_from' => $s->original_date
                    && ! $s->original_date->isSameDay($date)
                        ? $s->original_date->format('d M Y')
                        : null,
                'change_reason' => $s->change_reason,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Deteksi bentrok guru
        |--------------------------------------------------------------------------
        */

        $conflictCount = 0;

        foreach ($byDay as $dayIndex => $items) {
            $n = count($items);

            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $a = $items[$i];
                    $b = $items[$j];

                    if (
                        ! $a['teacher_id']
                        || (int) $a['teacher_id'] !== (int) $b['teacher_id']
                    ) {
                        continue;
                    }

                    if (
                        $a['status_key'] === 'Cancelled'
                        || $b['status_key'] === 'Cancelled'
                    ) {
                        continue;
                    }

                    if (
                        $a['start_min'] < $b['end_min']
                        && $b['start_min'] < $a['end_min']
                    ) {
                        $items[$i]['has_conflict'] = true;
                        $items[$j]['has_conflict'] = true;
                        $conflictCount++;
                    }
                }
            }

            $byDay[$dayIndex] = $items;
        }

        // Nama siswa per kelas untuk ditampilkan di detail sesi
        $classIds = collect($byDay)->flatten(1)->pluck('class_id')->filter()->unique();

        $studentsByClass = ClassModel::query()
            ->whereIn('id', $classIds)
            ->with([
                'enrollments' => fn ($e) => $e
                    ->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)
                    ->with('student:id,name'),
            ])
            ->get()
            ->mapWithKeys(fn ($kelas) => [
                $kelas->id => $kelas->enrollments
                    ->pluck('student.name')
                    ->filter()
                    ->sort()
                    ->values()
                    ->all(),
            ]);

        foreach ($byDay as $dayIndex => $items) {
            foreach ($items as $i => $item) {
                // Pertemuan tambahan hanya untuk satu siswa, bukan seluruh kelas
                $byDay[$dayIndex][$i]['student_names'] = $item['kind'] === 'Replacement'
                    ? array_values(array_filter([$item['student_name']]))
                    : $studentsByClass->get($item['class_id'], []);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 7. Trial calon siswa
        |--------------------------------------------------------------------------
        */

        $trialsByDay = [];

        if (! $teacherFilter && ! $filteredClass) {
            $programNames = Program::pluck('program_name', 'id');
            $privateNames = PrivatePackage::pluck('package_name', 'id');

            CandidateStudent::query()
                ->whereBetween('trial_date', [
                    $weekStart->toDateString(),
                    $weekEnd->toDateString(),
                ])
                ->when(
                    $programFilter === 'private',
                    fn ($q) => $q->whereNotNull('private_package_id')
                )
                ->when(
                    $programFilter && $programFilter !== 'private',
                    fn ($q) => $q->where(
                        'program_id',
                        $programFilter
                    )
                )
                ->orderBy('trial_date')
                ->get([
                    'id',
                    'name',
                    'program_id',
                    'private_package_id',
                    'trial_date',
                    'trial_status',
                ])
                ->each(function ($c) use (
                    &$trialsByDay,
                    $programNames,
                    $privateNames
                ) {
                    $date = Carbon::parse($c->trial_date);
                    $dayIndex = $date->dayOfWeekIso - 1;

                    $label = $c->private_package_id
                        ? ($privateNames[$c->private_package_id] ?? 'Private')
                        : ($programNames[$c->program_id] ?? '-');

                    $trialStatus = [
                        'Pending' => 'Menunggu',
                        'Completed' => 'Selesai',
                        'Cancelled' => 'Dibatalkan',
                        'Expired' => 'Hangus',
                    ];

                    // Trial hanya berlaku sekali: masih Pending tapi tanggalnya sudah lewat = hangus
                    $trialStatusKey = ($c->trial_status === 'Pending' && $date->lt(Carbon::today()))
                        ? 'Expired'
                        : $c->trial_status;

                    $trialsByDay[$dayIndex][] = [
                        'id' => 'trial-' . $c->id,
                        'title' => 'Trial - ' . $c->name,
                        'candidate_name' => $c->name,
                        'kind' => 'Trial',
                        'class_name' => 'Trial Calon Siswa (' . $label . ')',
                        'teacher_name' => null,
                        'teacher_note' => null,
                        'time_label' => 'Jam menyusul',
                        'date_label' => self::DAY_ORDER[$dayIndex]
                            . ', '
                            . $date->format('d M Y'),
                        'room' => '-',
                        'students_count' => null,
                        'status_key' => $trialStatusKey,
                        'status_label' => $trialStatus[$trialStatusKey]
                            ?? $trialStatusKey,
                        'has_conflict' => false,
                    ];
                });
        }

        /*
        |--------------------------------------------------------------------------
        | 8. Slot waktu dan konfigurasi grid
        |--------------------------------------------------------------------------
        */

        $allItems = collect($byDay)->flatten(1);

        $startHour = 9;
        $endHour = 21;

        if ($allItems->isNotEmpty()) {
            $startHour = min(
                $startHour,
                (int) floor($allItems->min('start_min') / 60)
            );

            $endHour = max(
                $endHour,
                (int) ceil($allItems->max('end_min') / 60)
            );
        }

        $slots = [];

        for (
            $m = $startHour * 60;
            $m < $endHour * 60;
            $m += self::SLOT_MINUTES
        ) {
            $slots[] = [
                'min' => $m,
                'label' => sprintf(
                    '%02d:%02d',
                    intdiv($m, 60),
                    $m % 60
                ),
                'is_hour' => $m % 60 === 0,
            ];
        }

        $dayCount = (
            isset($byDay[6])
            || isset($trialsByDay[6])
        ) ? 7 : 6;

        $days = array_slice(self::DAY_ORDER, 0, $dayCount);

        /*
         * Kolom ruangan = ruangan bawaan + ruangan yang diketik admin saat
         * membuat/mengedit kelas (class_schedules.room) + ruangan sesi minggu
         * ini. Pertemuan tanpa ruangan masuk kolom khusus: "Home Visit" untuk
         * pertemuan di rumah siswa, "Belum ada ruangan" untuk Studio yang
         * ruangannya belum diisi, dan "Lainnya" untuk sisanya.
         */
        $knownRooms = $this->knownRooms($allItems->pluck('room_value'));

        $roomIndex = [];

        foreach ($knownRooms as $knownRoom) {
            $roomIndex[$this->normalizeRoom($knownRoom)] = $knownRoom;
        }

        $roomKeyOf = function (array $item) use ($roomIndex) {
            $location = $item['location_type'] ?? null;

            // Home Visit tidak punya ruangan: kolom sendiri
            if ($location === 'Home Visit') {
                return self::HOME_VISIT_ROOM;
            }

            $known = $roomIndex[$this->normalizeRoom($item['room_value'] ?? null)] ?? null;

            if ($known) {
                return $known;
            }

            if ($location === 'Online') {
                return $roomIndex['online'] ?? 'Online';
            }

            return $location === 'Studio' ? self::NO_ROOM : self::OTHER_ROOM;
        };

        $usedRooms = $allItems->map($roomKeyOf)->unique();

        // Kolom khusus hanya muncul kalau minggu ini ada pertemuan di dalamnya
        // (kecuali Home Visit, lihat di bawah)
        $usedSpecial = array_values(array_filter(
            self::SPECIAL_COLUMNS,
            fn ($column) => $usedRooms->contains($column)
        ));

        if ($roomFilter) {
            $roomColumns = [
                $roomIndex[$this->normalizeRoom($roomFilter)] ?? $roomFilter,
            ];
        } elseif ($filteredClass && $allItems->isNotEmpty()) {
            $roomColumns = array_values(array_filter(
                $knownRooms,
                fn ($room) => $usedRooms->contains($room)
            ));

            $roomColumns = [...$roomColumns, ...$usedSpecial];
        } else {
            // Kolom Home Visit selalu tampil di tampilan umum, walau minggu ini belum ada pertemuannya
            $specialColumns = array_values(array_unique([...$usedSpecial, self::HOME_VISIT_ROOM]));

            $roomColumns = [...$knownRooms, ...$specialColumns];
        }

        $roomColumns = $this->orderRoomColumns($roomColumns ?: [self::OTHER_ROOM]);

        $dayRooms = [];

        foreach ($days as $i => $dayName) {
            if ($filteredClass && ! $roomFilter) {
                $used = collect($byDay[$i] ?? [])->map($roomKeyOf)->unique();

                $cols = $this->orderRoomColumns(array_values(array_filter(
                    [...$knownRooms, ...self::SPECIAL_COLUMNS],
                    fn ($room) => $used->contains($room)
                )));

                $dayRooms[$dayName] = $cols ?: [''];
            } else {
                $dayRooms[$dayName] = $roomColumns;
            }
        }

        $sessions = [];
        $trials = [];
        $grid = [];

        foreach ($days as $i => $dayName) {
            $trials[$dayName] = $trialsByDay[$i] ?? [];

            $perRoom = [];

            foreach ($byDay[$i] ?? [] as $item) {
                $roomKey = $roomKeyOf($item);

                if (! in_array($roomKey, $dayRooms[$dayName], true)) {
                    continue;
                }

                $perRoom[$roomKey][] = $item;
            }

            $sessions[$dayName] = [];

            foreach ($dayRooms[$dayName] as $room) {
                $laid = isset($perRoom[$room])
                    ? $this->layoutDay($perRoom[$room])
                    : [];

                $grid[$dayName][$room] = [
                    'lanes' => $laid
                        ? (int) max(array_column($laid, 'lanes'))
                        : 1,
                    'sessions' => $laid,
                ];

                array_push($sessions[$dayName], ...$laid);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 8b. Jadwal available guru (card terpisah di bawah jadwal kelas)
        |--------------------------------------------------------------------------
        |
        | Jika satu guru dipilih di filter, hanya guru itu yang ditampilkan.
        | Jika tidak, semua guru yang punya jam tersedia ditampilkan.
        | Slot yang menyambung digabung (08:00–10:00 + 10:00–12:00 menjadi
        | 08:00–12:00), sama seperti pengecekan ketersediaan di form kelas.
        */

        $selectedTeacher = $teacherFilter
            ? $teachers->firstWhere('id', $teacherFilter)
            : null;

        $availabilityByTeacher = TeacherAvailability::query()
            ->when(
                $selectedTeacher,
                fn ($q) => $q->where('teacher_id', $selectedTeacher->id)
            )
            ->orderBy('start_time')
            ->get(['teacher_id', 'day', 'start_time', 'end_time'])
            ->groupBy('teacher_id');

        $availabilityRows = [];

        foreach ($teachers as $teacher) {
            if (! $availabilityByTeacher->has($teacher->id)) {
                continue;
            }

            $perDay = $availabilityByTeacher[$teacher->id]
                ->groupBy('day')
                ->map(function ($slots) {
                    $merged = [];

                    foreach ($slots as $slot) {
                        $start = $this->toMinutes($slot->start_time);
                        $end = $this->toMinutes($slot->end_time);
                        $last = count($merged) - 1;

                        if ($last >= 0 && $start <= $merged[$last]['end_min']) {
                            $merged[$last]['end_min'] = max($merged[$last]['end_min'], $end);
                        } else {
                            $merged[] = ['start_min' => $start, 'end_min' => $end];
                        }
                    }

                    return array_map(fn ($m) => $m + [
                        'label' => sprintf(
                            '%02d:%02d – %02d:%02d',
                            intdiv($m['start_min'], 60),
                            $m['start_min'] % 60,
                            intdiv($m['end_min'], 60),
                            $m['end_min'] % 60
                        ),
                    ], $merged);
                })
                ->all();

            $availabilityRows[] = [
                'id'   => $teacher->id,
                'name' => $teacher->name,
                'days' => $perDay,
            ];
        }

        // Senin–Sabtu selalu tampil; Minggu hanya jika ada yang tersedia.
        $availDays = array_slice(self::DAY_ORDER, 0, 6);

        if (collect($availabilityRows)->contains(fn ($row) => isset($row['days']['Minggu']))) {
            $availDays[] = 'Minggu';
        }

        /*
        |--------------------------------------------------------------------------
        | 9. Data filter dan view
        |--------------------------------------------------------------------------
        */

        $programs = Program::orderBy('id')
            ->get(['id', 'program_name']);

        $roomOptions = $knownRooms;

        $classOptions = ClassModel::whereIn(
            'status',
            ['Open', 'Running']
        )
            ->orderBy('class_name')
            ->get([
                'id',
                'class_name',
                'private_package_id',
            ]);

        $prevWeek = $weekStart->copy()
            ->subWeek()
            ->toDateString();

        $nextWeek = $weekStart->copy()
            ->addWeek()
            ->toDateString();

        // Permintaan ganti kelas / cuti dari guru ke guru pengganti yang menunggu konfirmasi guru pengganti
        $replacementsWaiting = TeacherLeave::with(['teacher', 'classSchedule.class', 'replacementTeacher'])
            ->waitingReplacement()
            ->orderBy('leave_date')
            ->get();

        return view('admin.jadwal.index', compact(
            'weekStart',
            'days',
            'sessions',
            'trials',
            'slots',
            'startHour',
            'endHour',
            'grid',
            'roomColumns',
            'roomOptions',
            'conflictCount',
            'teachers',
            'programs',
            'classOptions',
            'prevWeek',
            'nextWeek',
            'filteredClass',
            'dayRooms',
            'selectedTeacher',
            'availabilityRows',
            'availDays',
            'replacementsWaiting'
        ));
    }

    /**
     * Kategori program dari nama kelas (mis. "Feixiang 1A - Kelas A" ->
     * "Feixiang"). Kelas yang namanya tidak memuat kategori dikenal masuk
     * "Lainnya". Private dan pertemuan tambahan tidak punya kategori.
     */
    private function categoryOf(?string $className, string $kind): ?string
    {
        if (! in_array($kind, ['HSK', 'Daily Activity'], true)) {
            return null;
        }

        foreach (array_keys(self::CATEGORY_HUES) as $category) {
            if (stripos((string) $className, $category) !== false) {
                return $category;
            }
        }

        return 'Lainnya';
    }

    /**
     * Kunci pembanding nama ruangan: huruf kecil, spasi dirapikan, awalan
     * "Kelas " dibuang. "Kelas Kaca", "kaca" dan "Kaca" jadi satu ruangan.
     */
    private function normalizeRoom(?string $room): string
    {
        $room = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $room)));

        return trim((string) preg_replace('/^kelas\s+/u', '', $room));
    }

    /**
     * Daftar ruangan untuk kolom jadwal dan filter: ruangan bawaan, lalu
     * ruangan lain yang diinput admin (kelas Open/Running) dan yang dipakai
     * sesi minggu ini, sesuai ejaan yang diketik admin.
     */
    private function knownRooms(iterable $weekRooms): array
    {
        $rooms = [];

        foreach (self::ROOMS as $room) {
            $rooms[$this->normalizeRoom($room)] = $room;
        }

        $entered = ClassSchedule::query()
            ->whereNotNull('room')
            ->where('room', '!=', '')
            ->whereHas('class', fn ($c) => $c->whereIn('status', ['Open', 'Running']))
            ->distinct()
            ->pluck('room');

        $extra = [];

        foreach ($entered->merge($weekRooms) as $room) {
            $room = trim((string) $room);
            $key = $this->normalizeRoom($room);

            if ($key === '' || isset($rooms[$key]) || isset($extra[$key])) {
                continue;
            }

            $extra[$key] = $room;
        }

        uasort($extra, 'strnatcasecmp');

        return $this->orderRoomColumns(array_values($rooms + $extra));
    }

    /** Alamat Home Visit per siswa untuk detail jadwal (bukan ruangan). */
    private function homeVisitAddresses(?ClassModel $kelas, ?ClassSession $session = null): array
    {
        $own = $session?->enrollment;

        if ($own && filled($own->home_visit_address)) {
            return [['student' => $own->student?->name, 'address' => trim($own->home_visit_address)]];
        }

        if (! $kelas) {
            return [];
        }

        return $kelas->enrollments
            ->filter(fn ($e) => filled($e->home_visit_address))
            ->map(fn ($e) => ['student' => $e->student?->name, 'address' => trim($e->home_visit_address)])
            ->values()
            ->all();
    }

    /**
     * Urutan kolom: ruangan biasa, "Belum ada ruangan", "Lainnya", "Online",
     * dan "Home Visit" paling kanan.
     */
    private function orderRoomColumns(array $columns): array
    {
        $isOnline = fn ($room) => $this->normalizeRoom($room) === 'online';
        $isSpecial = fn ($room) => in_array($room, self::SPECIAL_COLUMNS, true);

        return array_values([
            ...array_filter($columns, fn ($r) => ! $isOnline($r) && ! $isSpecial($r)),
            ...array_filter($columns, fn ($r) => $r === self::NO_ROOM),
            ...array_filter($columns, fn ($r) => $r === self::OTHER_ROOM),
            ...array_filter($columns, $isOnline),
            ...array_filter($columns, fn ($r) => $r === self::HOME_VISIT_ROOM),
        ]);
    }

    /** Semua ejaan ruangan di database yang sama dengan $room (untuk filter). */
    private function roomVariants(string $room): array
    {
        $key = $this->normalizeRoom($room);

        $fromDb = ClassSchedule::query()
            ->whereNotNull('room')->where('room', '!=', '')
            ->distinct()->pluck('room')
            ->merge(
                ClassSession::query()
                    ->whereNotNull('room')->where('room', '!=', '')
                    ->distinct()->pluck('room')
            );

        return $fromDb
            ->filter(fn ($r) => $this->normalizeRoom($r) === $key)
            ->push($room)
            ->unique()
            ->values()
            ->all();
    }

    /** "HH:MM[:SS]" -> menit sejak 00:00. */
    private function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }

    private function layoutDay(array $items): array
    {
        usort(
            $items,
            fn ($a, $b) => [
                $a['start_min'],
                $a['end_min'],
            ] <=> [
                $b['start_min'],
                $b['end_min'],
            ]
        );

        $result = [];
        $cluster = [];
        $laneEnds = [];
        $clusterEnd = -1;

        $flush = function () use (
            &$result,
            &$cluster,
            &$laneEnds
        ) {
            $lanes = max(1, count($laneEnds));

            foreach ($cluster as $item) {
                $item['lanes'] = $lanes;
                $result[] = $item;
            }

            $cluster = [];
            $laneEnds = [];
        };

        foreach ($items as $item) {
            if ($cluster && $item['start_min'] >= $clusterEnd) {
                $flush();
                $clusterEnd = -1;
            }

            $lane = 0;

            while (
                isset($laneEnds[$lane])
                && $laneEnds[$lane] > $item['start_min']
            ) {
                $lane++;
            }

            $laneEnds[$lane] = $item['end_min'];
            $item['lane'] = $lane;

            $cluster[] = $item;
            $clusterEnd = max($clusterEnd, $item['end_min']);
        }

        $flush();

        return $result;
    }
}