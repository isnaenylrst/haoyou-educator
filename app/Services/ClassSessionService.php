<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassSessionService
{
    public function __construct(
        private ClassScheduleService $schedules,
        private ExtraFeeService $fees,
    ) {
    }

    /**
     * Generate pertemuan untuk kelas baru.
     */
    public function generateForNewClass(
        ClassModel $class,
        int $totalMeetings,
        bool $homeVisit = false
    ): Collection {
        // Home Visit dipilih di awal (convert): semua pertemuan langsung berlokasi di rumah siswa.
        $sessions = $this->generate(
            $class,
            $class->start_date,
            $totalMeetings,
            null,
            $homeVisit ? 'Home Visit' : null
        );

        if ($sessions->isNotEmpty() && ! $class->end_date) {
            $class->update([
                'end_date' => $sessions->last()->session_date->toDateString(),
            ]);
        }

        return $sessions;
    }

    /**
     * Generate pertemuan untuk kelas lama yang belum memiliki sesi.
     */
    public function generateForExistingClass(ClassModel $class): Collection
    {
        if (
            ! $class->start_date
            || ClassSession::where('class_id', $class->id)->exists()
        ) {
            return collect();
        }

        $total = (int) (
            $class->programPackage?->total_meetings
            ?? $class->privatePackage?->total_meetings
            ?? 0
        );

        return $total > 0
            ? $this->generateForNewClass($class, $total)
            : collect();
    }

    /**
     * Generate sejumlah pertemuan berdasarkan pola jadwal mingguan.
     */
    public function generate(
        ClassModel $class,
        Carbon|string $from,
        int $count,
        ?int $startNumber = null,
        ?string $location = null
    ): Collection {
        return DB::transaction(
            fn () => $this->doGenerate(
                $class,
                $from,
                $count,
                $startNumber,
                $location
            )
        );
    }

    private function doGenerate(
        ClassModel $class,
        Carbon|string $from,
        int $count,
        ?int $startNumber,
        ?string $forcedLocation = null
    ): Collection {
        $created = collect();

        if ($count < 1) {
            return $created;
        }

        $patterns = $class->allSchedules()
            ->orderBy('start_time')
            ->get();

        if ($patterns->isEmpty()) {
            return $created;
        }

        $number = $startNumber
            ?? (
                (int) ClassSession::where('class_id', $class->id)
                    ->max('session_number') + 1
            );

        $date = Carbon::parse($from)->startOfDay();
        $limit = $date->copy()->addYears(2);

        // Jadwal rutin tidak otomatis menjadi Home Visit.
        $location = $forcedLocation
            ?? ($class->delivery_mode === 'Online' ? 'Online' : 'Studio');

        while ($created->count() < $count && $date->lte($limit)) {
            $dayName = ClassScheduleService::DAYS[
                $date->dayOfWeekIso - 1
            ];

            $todays = $patterns->filter(
                fn (ClassSchedule $pattern) =>
                    $pattern->day === $dayName
                    && $this->isActiveOn($pattern, $date)
            );

            foreach ($todays as $pattern) {
                if ($created->count() >= $count) {
                    break;
                }

                // Guru per hari; kalau kosong, pakai guru kelas
                $teacherId = $pattern->teacher_id ?? $class->teacher_id;

                if ($teacherId) {
                    $this->schedules->assertTeacherFreeOn(
                        (int) $teacherId,
                        $date,
                        $pattern->start_time,
                        $pattern->end_time,
                        null,
                        $class->id,
                    );
                }

                $this->schedules->assertRoomFreeOn(
                    $location === 'Studio' ? $pattern->room : null,
                    $date,
                    $pattern->start_time,
                    $pattern->end_time,
                );

                $session = ClassSession::create([
                    'class_id' => $class->id,
                    'class_schedule_id' => $pattern->id,
                    'kind' => 'Regular',
                    'session_number' => $number++,
                    'session_date' => $date->toDateString(),
                    'start_time' => $pattern->start_time,
                    'end_time' => $pattern->end_time,
                    // Home Visit tidak memakai ruangan
                    'room' => $location === 'Home Visit' ? null : $pattern->room,
                    'teacher_id' => $teacherId,
                    'location_type' => $location,
                    'status' => 'Scheduled',
                ]);

                // Tidak membuat pembayaran otomatis saat generate jadwal.
                $created->push($session);
            }

            $date->addDay();
        }

        return $created;
    }

    /**
     * Membuat sesi pengganti untuk satu enrollment.
     *
     * Jika lokasi Home Visit, buat dua pembayaran:
     * 1. Replacement.
     * 2. Home Visit.
     *
     * teacher_id opsional: kosong = pertemuan menunggu guru (lihat ClassSessionOfferService).
     *
     * Data pembayaran yang diterima:
     * payment_date, payment_method, payment_proof_path, amount (opsional,
     * hanya untuk biaya kelas pengganti; Home Visit selalu memakai tarif default).
     */
    public function createReplacement(array $data): ClassSession
    {
        $date = Carbon::parse($data['session_date'])->startOfDay();
        $start = Carbon::parse($data['start_time'])->format('H:i:s');
        $end = Carbon::parse($data['end_time'])->format('H:i:s');
        $type = $data['location_type'];

        if ($date->lt(today())) {
            throw ValidationException::withMessages([
                'session_date' => 'Tanggal tidak boleh di masa lalu.',
            ]);
        }

        if ($end <= $start) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai harus setelah jam mulai.',
            ]);
        }

        if (! in_array($type, ['Studio', 'Online', 'Home Visit'], true)) {
            throw ValidationException::withMessages([
                'location_type' => 'Tipe lokasi pertemuan tidak valid.',
            ]);
        }

        $room = match ($type) {
            'Studio' => $data['room'] ?? null,
            'Online' => 'Online',
            default => null,
        };

        // Ruangan tidak wajib: boleh dikosongkan dan diisi nanti. "Online" bukan ruangan studio.
        if ($room === 'Online' || ($room !== null && trim($room) === '')) {
            $room = null;
        }

        $pay = [
            'payment_date' => $data['payment_date'] ?? null,
            'payment_method' => $data['payment_method'] ?? null,
            'payment_proof_path' => $data['payment_proof_path'] ?? null,
        ];

        if (array_key_exists('amount', $data)) {
            $pay['amount'] = $data['amount'];
        }

        // Nomor invoice tagihan yang sudah terbit sebelum bayar: kelas pengganti dan Home Visit
        // memakai nomor yang sama (satu invoice). Kosong = nomor dibuat otomatis seperti biasa.
        if (! empty($data['invoice_number'])) {
            $pay['invoice_number'] = $data['invoice_number'];
        }

        return DB::transaction(function () use (
            $data,
            $date,
            $start,
            $end,
            $type,
            $room,
            $pay
        ) {
            $enrollment = ClassEnrollment::query()
                ->whereKey($data['class_enrollment_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($enrollment->status !== 'Active') {
                throw ValidationException::withMessages([
                    'class_enrollment_id' =>
                        'Sesi pengganti hanya dapat dibuat untuk enrollment berstatus Active.',
                ]);
            }

            // Admin tidak menentukan guru: pertemuan dibuat tanpa guru lalu diajukan lewat
            // ClassSessionOfferService. Pengecekan guru hanya jalan kalau teacher_id diberikan,
            // dan pengecekan bentrok dilakukan lagi saat guru menerima.
            if (! empty($data['teacher_id'])) {
                $this->schedules->assertTeacherAvailable(
                    (int) $data['teacher_id'],
                    [[
                        'day' => ClassScheduleService::DAYS[
                            $date->dayOfWeekIso - 1
                        ],
                        'start_time' => substr($start, 0, 5),
                        'end_time' => substr($end, 0, 5),
                    ]]
                );

                $this->schedules->assertTeacherFreeOn(
                    (int) $data['teacher_id'],
                    $date,
                    $start,
                    $end
                );
            }

            // Bentrok ruangan hanya dicek kalau ruangan diisi
            if ($type === 'Studio' && $room) {
                $this->schedules->assertRoomFreeOn(
                    $room,
                    $date,
                    $start,
                    $end
                );
            }

            $session = ClassSession::create([
                'class_id' => null,
                'class_enrollment_id' => $enrollment->id,
                'class_schedule_id' => null,
                'kind' => 'Replacement',
                'session_number' => null,
                'session_date' => $date->toDateString(),
                'start_time' => $start,
                'end_time' => $end,
                'room' => $room,
                'teacher_id' => $data['teacher_id'] ?? null,
                'location_type' => $type,
                'status' => 'Scheduled',
            ]);

            // Link kelas online (kolom class_sessions.meeting_link, lihat migrasi)
            if ($type === 'Online' && filled($data['meeting_link'] ?? null)) {
                $session->forceFill(['meeting_link' => trim($data['meeting_link'])])->save();
            }

            // Biaya kelas pengganti selalu dicatat.
            $this->fees->record(
                $enrollment,
                Payment::TYPE_REPLACEMENT,
                $session,
                $pay
            );

            // Home Visit menambahkan pembayaran kedua.
            if ($type === 'Home Visit') {
                $this->fees->record(
                    $enrollment,
                    Payment::TYPE_HOME_VISIT,
                    $session,
                    Arr::except($pay, 'amount')
                );
            }

            return $session->fresh();
        });
    }

    /**
     * Mengubah sesi menjadi Home Visit sekaligus mencatat pembayarannya.
     */
    public function makeHomeVisit(
        ClassSession $session,
        ClassEnrollment $payer,
        array $pay
    ): ClassSession {
        return DB::transaction(function () use ($session, $payer, $pay) {
            $lockedSession = ClassSession::query()
                ->whereKey($session->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedSession->canBecomeHomeVisit()) {
                throw ValidationException::withMessages([
                    'session' =>
                        'Sesi ini tidak dapat diubah menjadi Home Visit.',
                ]);
            }

            // Sesi pengganti harus terhubung ke enrollment pembayar.
            if ($lockedSession->class_enrollment_id !== null) {
                if (
                    (int) $lockedSession->class_enrollment_id
                    !== (int) $payer->id
                ) {
                    throw ValidationException::withMessages([
                        'session' =>
                            'Sesi pengganti ini bukan milik enrollment yang dipilih.',
                    ]);
                }
            } else {
                // Sesi reguler harus berasal dari kelas enrollment pembayar.
                if (
                    $lockedSession->class_id === null
                    || $payer->class_id === null
                    || (int) $lockedSession->class_id
                    !== (int) $payer->class_id
                ) {
                    throw ValidationException::withMessages([
                        'session' =>
                            'Sesi reguler ini tidak sesuai dengan kelas enrollment yang dipilih.',
                    ]);
                }
            }

            $lockedSession->update([
                'location_type' => 'Home Visit',
                'room' => null,
            ]);

            // Jika pencatatan pembayaran gagal, perubahan lokasi ikut dibatalkan.
            $this->fees->record(
                $payer,
                Payment::TYPE_HOME_VISIT,
                $lockedSession,
                $pay
            );

            return $lockedSession->fresh();
        });
    }

    /**
     * Mengubah beberapa sesi menjadi Home Visit dalam satu transaksi.
     *
     * @param array<int> $sessionIds
     */
    public function makeHomeVisitMany(
        array $sessionIds,
        ClassEnrollment $payer,
        array $pay
    ): Collection {
        if (empty($sessionIds)) {
            throw ValidationException::withMessages([
                'session_ids' => 'Pilih minimal satu pertemuan.',
            ]);
        }

        return DB::transaction(function () use ($sessionIds, $payer, $pay) {
            $updated = collect();

            foreach (array_unique($sessionIds) as $sessionId) {
                $session = ClassSession::query()
                    ->whereKey($sessionId)
                    ->firstOrFail();

                $updated->push(
                    $this->makeHomeVisit($session, $payer, $pay)
                );
            }

            return $updated;
        });
    }

    /**
     * Mencatat biaya Home Visit untuk pertemuan yang SUDAH berlokasi Home Visit
     * (kelas private dibuat dengan home visit sejak awal). Satu pembayaran dan satu invoice per pertemuan.
     *
     * @param iterable<ClassSession> $sessions
     */
    public function chargeHomeVisit(
        iterable $sessions,
        ClassEnrollment $payer,
        array $pay
    ): Collection {
        return DB::transaction(function () use ($sessions, $payer, $pay) {
            $payments = collect();

            foreach ($sessions as $session) {
                $payments->push(
                    $this->fees->record($payer, Payment::TYPE_HOME_VISIT, $session, $pay)
                );
            }

            return $payments;
        });
    }

    /**
     * Mengubah lokasi pertemuan private yang SUDAH dibayar Home Visit
     * (Home Visit, Studio/kantor, atau Online). Tidak ada pembayaran baru dan
     * tidak ada pengembalian: biaya home visit pertemuan itu tetap lunas.
     * Pindah balik ke Home Visit juga tanpa biaya baru.
     */
    public function changeLocation(
        ClassSession $session,
        string $type,
        ?string $room = null
    ): ClassSession {
        if (! in_array($type, ['Studio', 'Online', 'Home Visit'], true)) {
            throw ValidationException::withMessages([
                'location_type' => 'Tipe lokasi pertemuan tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($session, $type, $room) {
            $locked = ClassSession::query()
                ->whereKey($session->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $class = $locked->class_id ? ClassModel::find($locked->class_id) : null;

            if (! $class || ! $class->private_package_id) {
                throw ValidationException::withMessages([
                    'location_type' => 'Lokasi pertemuan hanya bisa diubah untuk kelas private.',
                ]);
            }

            if (! $locked->canBeRescheduled() || $locked->isLocked()) {
                throw ValidationException::withMessages([
                    'location_type' => 'Lokasi pertemuan ini tidak bisa diubah (sudah berlangsung atau selesai).',
                ]);
            }

            if ($type === $locked->location_type) {
                return $locked;
            }

            $hvPaid = Payment::query()
                ->where('class_session_id', $locked->id)
                ->where('payment_type', Payment::TYPE_HOME_VISIT)
                ->exists()
                // Home Visit yang dibayar lewat tagihan paket (status dihitung dari uang yang masuk)
                || app(PaymentInstallmentService::class)->sessionHomeVisitCovered($locked);

            if (! $hvPaid) {
                throw ValidationException::withMessages([
                    'location_type' => 'Lokasi hanya bisa diubah untuk pertemuan yang sudah dibayar Home Visit. Untuk menjadikannya Home Visit, pilih opsi Home Visit (berbayar).',
                ]);
            }

            if ($type === 'Studio') {
                // Ruangan opsional: kosong berarti belum diisi dan bisa diisi nanti.
                // Bentrok ruangan hanya dicek kalau ruangan diisi (assertRoomFreeOn).
                if ($room === 'Online') {
                    $room = null;
                }

                $this->schedules->assertRoomFreeOn(
                    $room,
                    Carbon::parse($locked->session_date)->startOfDay(),
                    $locked->start_time,
                    $locked->end_time
                );
            }

            $locked->update([
                'location_type' => $type,
                'room' => match ($type) {
                    'Studio' => $room,
                    'Online' => 'Online',
                    default => null,
                },
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Menandai sesi selesai.
     */
    public function complete(ClassSession $session): ClassSession
    {
        if (! $session->canBeCompleted()) {
            throw ValidationException::withMessages([
                'session' =>
                    'Hanya pertemuan Scheduled yang tanggalnya sudah tiba dan belum punya jurnal yang bisa ditandai selesai.',
            ]);
        }

        $session->update([
            'status' => 'Completed',
        ]);

        return $session;
    }

    private function isActiveOn(
        ClassSchedule $pattern,
        Carbon $date
    ): bool {
        $startsOk = ! $pattern->effective_from
            || $pattern->effective_from->lte($date);

        $endsOk = ! $pattern->effective_until
            || $pattern->effective_until->gte($date);

        return $startsOk && $endsOk;
    }
}