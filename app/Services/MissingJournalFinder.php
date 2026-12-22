<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\TeacherLeave;
use App\Support\AdminLeaveVisibility;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mencari sesi mengajar yang SUDAH lewat tetapi jurnalnya belum diisi.
 *
 * Sesi "seharusnya ada" = baris class_schedules (hari + jam) pada tanggal yang
 * cocok dengan harinya, selama tanggal itu berada di antara start_date dan
 * end_date kelas. Sesi dianggap sudah diisi kalau ada teaching_journals dengan
 * (class_schedule_id, session_date) yang sama.
 */
class MissingJournalFinder
{
    public const DAYS = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    /**
     * @param bool $includeAcceptedPending  khusus Admin: cuti yang guru penggantinya SUDAH menerima ikut dianggap
     *                                      berlaku walau Kurikulum belum review (status masih Pending), supaya
     *                                      tidak terlewat bila Kurikulum lupa. Guru tetap memakai default (false).
     */
    public function find(Carbon $from, Carbon $to, ?int $teacherId = null, bool $includeAcceptedPending = false): Collection
    {
        $now = now();
        $today = $now->copy()->startOfDay();

        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        if ($to->gt($today)) {
            $to = $today->copy();
        }
        if ($from->gt($to)) {
            return collect();
        }

        $schedules = ClassSchedule::query()
            ->with([
                'class.teacher.user',
                'class.level.program',
                'class.level.category',
                'class.programPackage.program',
            ])
            ->whereHas('class', function ($q) use ($from, $to) {
                $q->whereNotNull('teacher_id')
                    ->where('status', '!=', 'Closed')
                    ->whereDate('start_date', '<=', $to->toDateString())
                    ->where(fn ($e) => $e->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $from->toDateString()));
            })
            ->get();

        if ($schedules->isEmpty()) {
            return collect();
        }

        $fromStr = $from->format('Y-m-d');
        $toStr   = $to->format('Y-m-d');

        $done = [];
        foreach (
            DB::table('teaching_journals')
                ->whereBetween('session_date', [$fromStr, $toStr])
                ->get(['class_schedule_id', 'session_date']) as $j
        ) {
            $done[$j->class_schedule_id . '|' . substr((string) $j->session_date, 0, 10)] = true;
        }

        // Cuti yang sudah disetujui: tanpa guru pengganti => sesi tidak dihitung tertunggak,
        // dengan guru pengganti => guru pengganti yang wajib mengisi jurnal.
        $leaves = TeacherLeave::query()
            ->with('replacementTeacher.user')
            ->where(function ($q) use ($includeAcceptedPending) {
                // admin: pengganti yang sudah ACC ikut berlaku walau Kurikulum belum review
                $includeAcceptedPending
                    ? AdminLeaveVisibility::apply($q)
                    : $q->where('status', 'Approved');
            })
            ->whereBetween('leave_date', [$fromStr, $toStr])
            ->get()
            ->keyBy(fn ($l) => $l->class_schedule_id . '|' . $l->leave_date->format('Y-m-d'));

        $dayNumbers = array_flip(self::DAYS);
        $fromTs     = strtotime($fromStr . ' UTC');
        $toTs       = strtotime($toStr . ' UTC');
        $todayStr   = $today->format('Y-m-d');
        $todayTs    = strtotime($todayStr . ' UTC');
        $nowTimeStr = $now->format('H:i:s');
        $items      = collect();

        // Iterasi per jadwal (loncat per 7 hari dalam rentang aktif kelas) alih-alih tiap hari × semua jadwal,
        // dan hindari alokasi objek Carbon berulang pada tanggal yang sudah terisi / di luar rentang kelas.
        foreach ($schedules as $schedule) {
            $targetDow = $dayNumbers[$schedule->day] ?? null;
            $class     = $schedule->class;
            if (! $targetDow || ! $class) {
                continue;
            }

            $cStartTs   = $class->start_date ? strtotime($class->start_date->format('Y-m-d') . ' UTC') : $fromTs;
            $cEndTs     = $class->end_date ? strtotime($class->end_date->format('Y-m-d') . ' UTC') : $toTs;
            $rangeStart = max($fromTs, $cStartTs);
            $rangeEnd   = min($toTs, $cEndTs);
            if ($rangeStart > $rangeEnd) {
                continue;
            }

            $startDow = (int) gmdate('N', $rangeStart);
            $curTs    = $rangeStart + ((($targetDow - $startDow + 7) % 7) * 86400);
            $endTime  = (string) $schedule->end_time;
            if (strlen($endTime) === 5) {
                $endTime .= ':00';
            }

            for (; $curTs <= $rangeEnd; $curTs += 604800) {
                $dateStr = gmdate('Y-m-d', $curTs);

                // Sesi hari ini baru dihitung setelah jam selesainya lewat
                if ($dateStr === $todayStr && $endTime > $nowTimeStr) {
                    continue;
                }

                $key = $schedule->id . '|' . $dateStr;
                if (isset($done[$key])) {
                    continue;
                }

                $responsible = $class->teacher;
                $leave = $leaves->get($key);

                if ($leave) {
                    if (! $leave->replacementTeacher) {
                        continue;
                    }
                    $responsible = $leave->replacementTeacher;
                }

                if (! $responsible || ($teacherId && $responsible->id !== $teacherId)) {
                    continue;
                }

                $items->push((object) [
                    'key'                 => $key,
                    'schedule'            => $schedule,
                    'class'               => $class,
                    'teacher'             => $responsible,
                    'is_substitute'       => (bool) $leave,
                    'awaiting_curriculum' => $leave && $leave->status !== 'Approved',
                    'date'                => Carbon::createFromFormat('!Y-m-d', $dateStr),
                    'days_late'           => (int) abs(($todayTs - $curTs) / 86400),
                    'reminded_at'         => null,
                ]);
            }
        }

        return $items
            ->sort(fn ($a, $b) => [$b->date->timestamp, $a->schedule->start_time]
                <=> [$a->date->timestamp, $b->schedule->start_time])
            ->values();
    }
}