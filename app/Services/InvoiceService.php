<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\Payment;
use App\Models\PrintTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class InvoiceService
{
    public const TEMPLATE_KEY = 'invoice';

    public const TEMPLATE_KEY_EXTRA = 'invoice_extra';

    /**
     * Placeholder untuk invoice paket.
     */
    public const PLACEHOLDERS = [
        'Invoice' => [
            'logo'          => 'Logo Haoyou',
            'watermark'     => 'Watermark logo di latar invoice (public/assets/img/invoice-watermark.png)',
            'nomor_invoice' => 'Nomor invoice',
            'tanggal_bayar'   => 'Tanggal bayar (format lama)',
            'tanggal_tagihan' => 'Tanggal tagihan / jatuh tempo pembayaran yang harus dibayar sekarang',
            'tahap'           => 'Tahap yang harus dibayar sekarang (mis. Biaya Aktivitas & Termin 1)',
            'status'          => 'Status (Lunas / Belum Lunas)',
            'rincian_tagihan' => 'Baris rincian bayar (otomatis: Rincian | Jatuh Tempo | Nominal | Keterangan), baris yang harus dibayar berwarna merah',
        ],

        'Siswa' => [
            'nama_siswa' => 'Nama siswa',
            'level'      => 'Level',
            'kelas'      => 'Nama kelas',
            'jadwal'     => 'Jadwal kelas',
            'lokasi'     => 'Lokasi',
            'daftar_pertemuan' => 'Tanggal pertemuan per bulan',
        ],

        'Paket & biaya' => [
            'paket'            => 'Nama paket',
            'jumlah_pertemuan' => 'Jumlah pertemuan',
            'jumlah_bulan'     => 'Lama kelas (bulan)',
            'harga_per_bulan'  => 'Rata-rata harga per bulan',
            'harga_paket'      => 'Total biaya les',
            'total_tagihan'    => 'Total tagihan enrollment',
            'alamat_home_visit' => 'Alamat Home Visit (baris tampil hanya kalau kelas private Home Visit)',
        ],

        'Pembayaran ini' => [
            'sudah_dibayar'    => 'Sudah dibayar sebelumnya',
            'rincian_dibayar'  => 'Komponen yang dibayar (mis. Biaya Aktivitas & Termin 1)',
            'jumlah_dibayar'   => 'Dibayar pada invoice ini',
            'sisa_setelah_ini' => 'Sisa tagihan setelah pembayaran ini',
        ],

        'Pembayaran berikutnya' => [
            'jatuh_tempo_berikutnya' => 'Jatuh tempo berikutnya',
            'contoh_keterangan'      => 'Contoh keterangan transfer',
        ],

        'Lainnya' => [
            'catatan' => 'Catatan enrollment',
        ],
    ];

    /**
     * Placeholder untuk invoice biaya tambahan.
     */
    public const PLACEHOLDERS_EXTRA = [
        'Invoice' => [
            'logo'          => 'Logo Haoyou',
            'nomor_invoice' => 'Nomor invoice',
            'tanggal_bayar' => 'Tanggal pembayaran (format lama)',
            'tanggal_tagihan' => 'Tanggal tagihan / jatuh tempo',
            'status'          => 'Status (Lunas / Belum Lunas)',
            'jenis_biaya'   => 'Jenis biaya tambahan (gabungan kalau Home Visit + Pengganti)',
            'rincian_biaya' => 'Baris rincian biaya format lama, satu baris per jenis (otomatis)',
            'rincian_tagihan' => 'Baris rincian bayar (otomatis: Rincian | Jatuh Tempo | Nominal | Keterangan | Tanggal Lunas)',
            'total_tagihan'   => 'Total tagihan',
        ],

        'Siswa' => [
            'nama_siswa' => 'Nama siswa',
            'kelas'      => 'Nama kelas',
        ],

        'Pertemuan' => [
            'tanggal_pertemuan' => 'Tanggal pertemuan',
            'jam_pertemuan'     => 'Jam pertemuan',
            'guru'              => 'Nama guru',
            'lokasi'            => 'Lokasi pertemuan',
        ],

        'Pembayaran' => [
            'jumlah_dibayar' => 'Jumlah yang dibayarkan',
            'metode_bayar'   => 'Metode pembayaran',
        ],
    ];

    public function __construct(
        private PaymentInstallmentService $installments
    ) {
    }

    /**
     * Membuat PDF invoice berdasarkan jenis pembayaran.
     */
    public function generate(Payment $payment): string
    {
        if ($payment->isExtra()) {
            // Home Visit yang dibayar saat konversi satu nomor dengan invoice paket: tampilkan invoice paketnya
            $package = Payment::query()
                ->where('enrollment_id', $payment->enrollment_id)
                ->where('invoice_number', $payment->invoice_number)
                ->where('payment_type', Payment::TYPE_PACKAGE)
                ->orderBy('id')
                ->first();

            return $package ? $this->generate($package) : $this->generateExtra($payment);
        }

        $payment->loadMissing([
            'enrollment.student.currentLevel.category',
            'enrollment.class.schedules',
            'enrollment.programPackage.program',
            'enrollment.programPackage.level',
            'enrollment.privatePackage',
        ]);

        abort_if(
            ! $payment->enrollment,
            404,
            'Pembayaran ini tidak memiliki enrollment.'
        );

        $template = PrintTemplate::where(
            'key',
            self::TEMPLATE_KEY
        )->firstOrFail();

        // Pendaftaran dengan paket yang sama digabung dalam satu invoice
        [$values, $hasInstallment, $unpaid] =
            $this->combinedValuesFor($payment);

        unset($values['_plan'], $values['_current'], $values['_discount'], $values['_discount_info']);

        $content = $this->render(
            $template->content,
            $values,
            $hasInstallment,
            $unpaid
        );

        return $this->toPdf($content, true); // invoice paket: A4 landscape (sesuai template Word)
    }

    /**
     * Membuat PDF invoice biaya tambahan.
     */
    public function generateExtra(Payment $payment): string
    {
        abort_if(
            ! $payment->isExtra(),
            404,
            'Pembayaran bukan merupakan biaya tambahan.'
        );

        $payment->loadMissing([
            'session.teacher',
            'session.class',
            'enrollment.student',
            'enrollment.class',
        ]);

        abort_if(
            ! $payment->session || ! $payment->enrollment,
            404,
            'Data pertemuan atau enrollment tidak ditemukan.'
        );

        $template = PrintTemplate::where(
            'key',
            self::TEMPLATE_KEY_EXTRA
        )->firstOrFail();

        // Home Visit + Pertemuan Pengganti berbagi satu nomor invoice: tampil sebagai satu invoice
        $group = Payment::query()
            ->where('enrollment_id', $payment->enrollment_id)
            ->where('invoice_number', $payment->invoice_number)
            ->whereIn('payment_type', Payment::EXTRA_TYPES)
            ->orderBy('id')
            ->get();

        if ($group->isEmpty()) {
            $group = collect([$payment]);
        }

        $values = $this->extraValuesFor($payment, $group);

        // Invoice biaya tambahan tidak memakai blok cicilan paket.
        $content = $this->render(
            $template->content,
            $values,
            false,
            false
        );

        return $this->toPdf($content, true);
    }

    /**
     * Invoice tagihan sebelum ada pembayaran: calon siswa belum menjadi siswa dan belum punya enrollment,
     * jadi isinya dihitung dari draf konversi (pilihan program, skema bayar, diskon, jatuh tempo).
     */
    public function generateForDraft(\App\Models\ConvertDraft $draft, \App\Models\CandidateStudent $candidate, ?int $studentId = null): string
    {
        abort_if(empty($draft->selection), 404, 'Program belum dipilih.');

        $template = PrintTemplate::where('key', self::TEMPLATE_KEY)->firstOrFail();

        $values = $this->valuesForDraft($draft, $candidate);

        // Calon siswa mendaftar 2 program sekaligus: satu invoice dengan rincian per termin dijumlahkan.
        // Pembagian diskon sama dengan saat disimpan (ConvertController::storeBundle): program kedua dulu.
        if (! empty($draft->selection['program_package_id_2'])) {
            $second  = \App\Models\ProgramPackage::findOrFail($draft->selection['program_package_id_2']);
            $termin  = $draft->payment_scheme === 'Termin' && $second->supportsInstallment();
            $les2    = $termin ? (float) $second->totalFor('Termin') : (float) $this->installments->packageTotalFor($second, false);
            $d2      = min((float) $draft->discount, $les2);

            $firstDraft           = $draft->replicate();
            $firstDraft->discount = round((float) $draft->discount - $d2, 2);

            $selection = $draft->selection;
            $selection['program_package_id'] = $selection['program_package_id_2'];
            $selection['class_id']           = $selection['class_id_2'] ?? null;
            $selection['registration_fee']   = 0;
            $selection['activity_fee']       = 0;
            unset($selection['level_id']);

            $secondDraft            = $draft->replicate();
            $secondDraft->selection = $selection;
            $secondDraft->discount  = $d2;

            $one = $this->valuesForDraft($firstDraft, $candidate);
            $two = $this->valuesForDraft($secondDraft, $candidate);

            [$values] = $this->mergeParts([[$one, true, true], [$two, true, true]]);

            // Gabungkan baris sama (Termin 1, 2, 3, dst.) dari kedua program menjadi satu baris
            $plan = $one['_plan'];

            foreach ($two['_plan'] as $row) {
                $found = false;

                foreach ($plan as $k => $existing) {
                    if ($existing['label'] === $row['label']) {
                        $plan[$k]['amount'] = (float) $existing['amount'] + (float) $row['amount'];
                        $found = true;
                        break;
                    }
                }

                if (! $found) {
                    $plan[] = $row;
                }
            }

            $current = $this->currentDueIndexes($plan);

            $values['rincian_tagihan'] = $this->billingRows($plan, $current, (float) $draft->discount, true);
            $values['tahap']           = $this->stageDisplay($current !== []
                ? implode(' & ', array_map(fn (int $i) => $plan[$i]['label'], $current))
                : 'DP');
        }


        // Tambah Program: gabungkan dengan program berjalan yang paketnya sama
        if ($studentId) {
            $column = ($draft->selection['package_type'] ?? 'program') === 'private'
                ? 'private_package_id'
                : 'program_package_id';

            $parts = $this->partsFor($studentId, $column, $draft->selection[$column] ?? null);

            if ($parts !== []) {
                $parts[] = [$values, true, true];
                [$values] = $this->mergeParts($parts);
            }
        }

        unset($values['_plan'], $values['_current'], $values['_discount'], $values['_discount_info']);

        $content = $this->render($template->content, $values, true, true);

        return $this->toPdf($content, true);
    }

    /**
     * Invoice tagihan enrollment yang belum punya pembayaran (mis. siswa dari impor Excel).
     * Isinya sama dengan invoice tagihan sebelum bayar: rincian pendaftaran, aktivitas, dan Lunas / Termin
     * dengan jatuh tempo dari class_enrollments.form_manual. Dua program gabungan (satu kelompok, siswa dan
     * tanggal daftar sama, sama-sama belum ada pembayaran) tampil dalam satu invoice.
     */
    public function generateForEnrollment(\App\Models\ClassEnrollment $enrollment): string
    {
        abort_if(
            ! $enrollment->program_package_id && ! $enrollment->private_package_id,
            404,
            'Enrollment ini tidak punya paket, tidak ada yang bisa ditagih.'
        );

        $template = PrintTemplate::where('key', self::TEMPLATE_KEY)->firstOrFail();

        $values = $this->valuesForEnrollmentBill($enrollment);
        $mate   = app(RegistrationFormService::class)->bundleMate($enrollment);

        if ($mate && $mate->packagePayments()->doesntExist()) {
            [$first, $second] = $enrollment->id < $mate->id ? [$enrollment, $mate] : [$mate, $enrollment];

            $one = $first->id === $enrollment->id ? $values : $this->valuesForEnrollmentBill($first);
            $two = $second->id === $enrollment->id ? $values : $this->valuesForEnrollmentBill($second);

            [$values] = $this->mergeParts([[$one, true, true], [$two, true, true]]);

            $plan    = $this->mergePlans([$one['_plan'], $two['_plan']]);
            $current = $this->currentDueIndexes($plan);

            $values['tahap'] = $this->stageDisplay($current !== []
                ? implode(' & ', array_map(fn (int $i) => $plan[$i]['label'], $current))
                : 'DP');
        }

        unset($values['_plan'], $values['_current'], $values['_discount'], $values['_discount_info']);

        return $this->toPdf($this->render($template->content, $values, true, true), true);
    }

    private function valuesForEnrollmentBill(\App\Models\ClassEnrollment $enrollment): array
    {
        $enrollment->loadMissing([
            'student.currentLevel.category',
            'class.schedules',
            'programPackage.program',
            'programPackage.level',
            'privatePackage',
        ]);

        $student  = $enrollment->student;
        $package  = $enrollment->private_package_id ? $enrollment->privatePackage : $enrollment->programPackage;
        $kelas    = $enrollment->class;
        $discount = (float) $enrollment->discount;

        // Belum ada pembayaran: rencana tagihan dihitung dari biaya dan jatuh tempo (form_manual) enrollment
        $plan    = $this->billingPlan($enrollment, collect());
        $current = $this->currentDueIndexes($plan);

        $tahap = $this->stageDisplay($current !== []
            ? implode(' & ', array_map(fn (int $i) => $plan[$i]['label'], $current))
            : 'DP');

        $billDate = $current !== [] ? $plan[$current[0]]['due'] : null;

        $months    = $this->installments->monthsFor($enrollment);
        $lesTotal  = (float) ($this->installments->packageTotal($enrollment) ?? 0);
        $totalBill = (float) ($this->installments->totalBillFor($enrollment) ?? 0);
        $levelName = $this->installments->levelNameFor($enrollment);
        $nextStage = $this->installments->nextPayment($enrollment)['stage'] ?? 'DP';

        return [
            'logo'          => $this->logoTag(),
            'watermark'     => $this->watermarkTag(),
            'nomor_invoice' => e($this->installments->billingInvoiceNumber($enrollment)),

            'tanggal_bayar'   => '',
            'tanggal_tagihan' => e($this->dateId($billDate)),
            'tahap'           => e($tahap),
            'status'          => 'Belum Lunas',
            'rincian_tagihan' => $this->billingRows($plan, $current, $discount, true),
            '_discount'       => $discount,
            '_discount_info'  => true,
            // Dipakai untuk menggabungkan rincian dua program, dibuang sebelum dirender
            '_plan'    => $plan,
            '_current' => $current,
            'alamat_home_visit' => filled($enrollment->home_visit_address)
                ? nl2br(e(trim($enrollment->home_visit_address)))
                : '',

            'nama_siswa'       => e($student?->name),
            'level'            => e($levelName),
            'kelas'            => e($kelas?->class_name ?: 'Belum masuk kelas'),
            'daftar_pertemuan' => $this->sessionDatesByMonth($enrollment) ?: '-',
            'jadwal'           => implode('<br>', array_map('e', $this->scheduleLines($enrollment))) ?: '-',
            'lokasi'           => 'Haoyou Educator',

            'paket'            => e($package?->package_name),
            'jumlah_pertemuan' => e($package?->total_meetings),
            'jumlah_bulan'     => (string) $months,
            'harga_per_bulan'  => $this->rupiah($months > 0 ? round($lesTotal / $months) : $lesTotal),
            'harga_paket'      => $this->rupiah($lesTotal),
            'total_tagihan'    => $this->rupiah($totalBill),

            'catatan' => filled($enrollment->notes) ? nl2br(e(trim($enrollment->notes))) : '',

            'sudah_dibayar'          => $this->rupiah(0),
            'rincian_dibayar'        => '',
            'jumlah_dibayar'         => $this->rupiah(0),
            'sisa_setelah_ini'       => $this->rupiah($totalBill),
            'jatuh_tempo_berikutnya' => '',

            // Contoh keterangan transfer untuk pembayaran berikutnya (DP, atau Termin 1 untuk siswa lama tanpa DP)
            'contoh_keterangan' => e(implode('.', array_filter([
                Str::lower(Str::slug((string) $student?->name, '')),
                str_replace(' ', '', (string) $levelName),
                $nextStage,
            ], fn ($part) => $part !== ''))),
        ];
    }

    private function valuesForDraft(\App\Models\ConvertDraft $draft, \App\Models\CandidateStudent $candidate): array
    {
        $selection = $draft->selection ?? [];
        $isPrivate = ($selection['package_type'] ?? 'program') === 'private';

        $package = $isPrivate
            ? \App\Models\PrivatePackage::findOrFail($selection['private_package_id'])
            : \App\Models\ProgramPackage::with(['program', 'level'])->findOrFail($selection['program_package_id']);

        // Aturan skema sama dengan ConvertController::resolvePlan
        $scheme = ($draft->payment_scheme === 'Termin' && ! $isPrivate && $package->supportsInstallment())
            ? 'Termin'
            : 'Lunas';

        $terminCount = $scheme === 'Termin'
            ? min(
                max((int) ($package->installmentTermCount() ?? 3), PaymentInstallmentService::TERMIN_MIN),
                PaymentInstallmentService::TERMIN_MAX
            )
            : 3;

        $classId = $selection['join_class_id'] ?? $selection['class_id'] ?? null;
        $kelas   = $classId ? \App\Models\ClassModel::with('schedules')->find($classId) : null;

        // Home Visit: kelas private baru dengan semua pertemuan Home Visit, Rp50.000 per pertemuan
        $draftHomeVisit = $isPrivate && ! empty($selection['home_visit']) && empty($selection['join_class_id']);

        // Enrollment sementara (tidak disimpan) supaya angka tagihan dihitung PaymentInstallmentService
        // dengan rumus yang sama persis dengan invoice setelah DP (termasuk Home Visit lewat home_visit_address).
        $enrollment = new \App\Models\ClassEnrollment([
            'class_id'         => $kelas?->id,
            'private_package_id' => $isPrivate ? $package->id : null,
            'home_visit_address' => $draftHomeVisit ? (trim((string) ($selection['home_visit_address'] ?? '')) ?: null) : null,
            // Siswa lama (Lanjut/Tambah Program) mengirim biaya sendiri lewat selection; calon siswa tidak,
            // jadi tetap memakai Pengaturan.
            'registration_fee' => (float) ($selection['registration_fee'] ?? \App\Models\Setting::get('registration_fee', 0)),
            'activity_fee'     => (float) ($selection['activity_fee'] ?? \App\Models\Setting::get('activity_fee', 0)),
            'discount'         => (float) $draft->discount,
            'payment_scheme'   => $scheme,
            'termin_count'     => $terminCount,
            'form_manual'      => $draft->form_manual,
        ]);

        $enrollment->setRelation('programPackage', $isPrivate ? null : $package);
        $enrollment->setRelation('privatePackage', $isPrivate ? $package : null);
        $enrollment->setRelation('class', $kelas);
        $enrollment->setRelation('student', null);

        // Home Visit: kelas private baru dengan semua pertemuan Home Visit, Rp50.000 per pertemuan
        $hvSessions = ($isPrivate && ! empty($selection['home_visit']) && empty($selection['join_class_id']))
            ? (int) ($package->total_meetings ?? 0)
            : 0;

        $plan = $this->billingPlan($enrollment, collect());
        $current = $this->currentDueIndexes($plan);

        $tahap = $current !== []
            ? implode(' & ', array_map(fn (int $i) => $plan[$i]['label'], $current))
            : 'DP';

        $tahap = $this->stageDisplay($tahap);

        $billDate = $current !== [] ? $plan[$current[0]]['due'] : null;

        $months    = $this->installments->monthsFor($enrollment);
        $lesTotal  = (float) ($this->installments->packageTotal($enrollment) ?? 0);
        $totalBill = (float) ($this->installments->totalBillFor($enrollment) ?? 0);

        $levelName = $isPrivate
            ? null
            : ($package->level?->level_name
                ?? (! empty($selection['level_id']) ? \App\Models\ProgramLevel::find($selection['level_id'])?->level_name : null));

        return [
            'logo'          => $this->logoTag(),
            'watermark'     => $this->watermarkTag(),
            'nomor_invoice' => e($draft->invoice_number ?: '-'),

            'tanggal_bayar'   => '',
            'tanggal_tagihan' => e($this->dateId($billDate)),
            'tahap'           => e($tahap),
            'status'          => 'Belum Lunas',
            'rincian_tagihan' => $this->billingRows($plan, $current, (float) $draft->discount, true),
            '_discount'      => (float) $draft->discount,
            '_discount_info' => true,
            // Dipakai untuk menggabungkan rincian dua program, dibuang sebelum dirender
            '_plan'    => $plan,
            '_current' => $current,
            'alamat_home_visit' => ($hvSessions > 0 && filled($selection['home_visit_address'] ?? null))
                ? nl2br(e(trim($selection['home_visit_address'])))
                : '',

            'nama_siswa'       => e($candidate->name),
            'level'            => e($levelName),
            'kelas'            => e($kelas?->class_name ?: 'Belum masuk kelas'),
            'daftar_pertemuan' => $this->sessionDatesByMonth($enrollment) ?: '-',
            'jadwal'           => implode('<br>', array_map('e', $this->scheduleLines($enrollment))) ?: '-',
            'lokasi'           => 'Haoyou Educator',

            'paket'            => e($package->package_name),
            'jumlah_pertemuan' => e($package->total_meetings),
            'jumlah_bulan'     => (string) $months,
            'harga_per_bulan'  => $this->rupiah($months > 0 ? round($lesTotal / $months) : $lesTotal),
            'harga_paket'      => $this->rupiah($lesTotal),
            'total_tagihan'    => $this->rupiah($totalBill),

            'catatan' => filled($draft->notes) ? nl2br(e(trim($draft->notes))) : '',

            'sudah_dibayar'          => $this->rupiah(0),
            'rincian_dibayar'        => '',
            'jumlah_dibayar'         => $this->rupiah(0),
            'sisa_setelah_ini'       => $this->rupiah($totalBill),
            'jatuh_tempo_berikutnya' => '',

            // Contoh keterangan transfer untuk pembayaran pertama (DP)
            'contoh_keterangan' => e(implode('.', array_filter([
                Str::lower(Str::slug((string) $candidate->name, '')),
                str_replace(' ', '', (string) $levelName),
                'DP',
            ], fn ($part) => $part !== ''))),
        ];
    }

    /**
     * Invoice tagihan kelas pengganti sebelum dibayar. Sesi dan pembayarannya belum ada,
     * jadi isinya dibaca dari tagihan (tabel replacement_bills).
     */
    public function generateForReplacementBill(\App\Models\ReplacementBill $bill): string
    {
        $bill->loadMissing('enrollment.student', 'enrollment.class');

        abort_if(! $bill->enrollment, 404, 'Pendaftaran tidak ditemukan.');

        $template = PrintTemplate::where('key', self::TEMPLATE_KEY_EXTRA)->firstOrFail();

        return $this->toPdf(
            $this->render($template->content, $this->valuesForReplacementBill($bill), false, false),
            true
        );
    }

    private function valuesForReplacementBill(\App\Models\ReplacementBill $bill): array
    {
        $session    = $bill->session ?? [];
        $enrollment = $bill->enrollment;
        $due        = $bill->due_date;

        // Belum dibayar: semua baris jatuh tempo di tanggal yang sama, jadi semuanya merah
        $lines = [[
            'label'     => 'Kelas Pengganti',
            'due'       => $due,
            'amount'    => (float) $bill->replacement_amount,
            'paid'      => false,
            'paid_date' => null,
        ]];

        if ($bill->home_visit_amount > 0) {
            $lines[] = [
                'label'     => 'Home Visit (guru ke rumah)',
                'due'       => $due,
                'amount'    => (float) $bill->home_visit_amount,
                'paid'      => false,
                'paid_date' => null,
            ];
        }

        $total = (float) array_sum(array_column($lines, 'amount'));

        $time = substr((string) ($session['start_time'] ?? ''), 0, 5);

        if (! empty($session['end_time'])) {
            $time .= ($time !== '' ? ' - ' : '') . substr((string) $session['end_time'], 0, 5);
        }

        $location = collect([
            $session['location_type'] ?? null,
            $session['room'] ?? null,
            ($session['location_type'] ?? null) === 'Online' ? ($session['meeting_link'] ?? null) : null,
        ])->filter()->unique()->implode(' - ');

        return [
            'logo'          => $this->logoTag(),
            'nomor_invoice' => e($bill->invoice_number),

            'tanggal_bayar'   => '',
            'tanggal_tagihan' => e($this->dateId($due)),
            'status'          => '<span style="color:#EE0000;font-weight:bold;">Belum Lunas</span>',
            'rincian_tagihan' => $this->billingRows($lines, array_keys($lines), 0.0),
            'total_tagihan'   => $this->rupiah($total),

            'jenis_biaya'   => implode('<br>', array_map(fn ($l) => e($l['label']), $lines)),
            'rincian_biaya' => '',

            'nama_siswa' => e($enrollment->student?->name),
            'kelas'      => e($enrollment->class?->class_name ?? ''),

            'tanggal_pertemuan' => e(
                ! empty($session['session_date']) ? $this->dateId($session['session_date']) : ''
            ),
            'jam_pertemuan' => e($time),
            'guru'          => 'Menunggu guru',
            'lokasi'        => e($location !== '' ? $location : 'Haoyou Educator'),

            'jumlah_dibayar' => '',
            'metode_bayar'   => '',
        ];
    }

    /**
     * Pratinjau template dengan data contoh.
     */
    public function preview(
        string $content,
        string $key = self::TEMPLATE_KEY
    ): string {
        $placeholders = match ($key) {
            self::TEMPLATE_KEY_EXTRA => self::PLACEHOLDERS_EXTRA,
            default => self::PLACEHOLDERS,
        };

        $values = [];

        foreach ($placeholders as $group) {
            foreach ($group as $placeholder => $label) {
                $values[$placeholder] = '[' . e($label) . ']';
            }
        }

        $values['logo'] = $this->logoTag();
        $values['watermark'] = $this->watermarkTag();

        $sampleDate = Carbon::create(2026, 11, 26);

        if ($key === self::TEMPLATE_KEY_EXTRA) {
            $values['rincian_biaya'] = $this->extraRow('[Jenis biaya tambahan]', '[Jumlah]');

            // {rincian_tagihan} berada langsung di dalam <table>, jadi harus berisi baris <tr>.
            // Teks placeholder biasa membuat dompdf error "Parent table not found for table cell".
            $values['rincian_tagihan'] = $this->billingRows([
                ['label' => 'Kelas Pengganti', 'due' => $sampleDate, 'amount' => 175000.0, 'paid' => false, 'paid_date' => null],
                ['label' => 'Home Visit', 'due' => $sampleDate, 'amount' => 50000.0, 'paid' => false, 'paid_date' => null],
            ], [0, 1], 0.0);
            $values['total_tagihan'] = $this->rupiah(225000);

            return $this->toPdf(
                $this->render($content, $values, false, false)
            );
        }

        $values['rincian_tambahan'] = '';
        $values['rincian_awal']     = '';
        $values['rincian_diskon']   = '';

        $samplePlan = [
            ['label' => 'Biaya Pendaftaran', 'due' => $sampleDate, 'amount' => 300000.0, 'paid' => true, 'paid_date' => $sampleDate],
            ['label' => 'Biaya Aktivitas', 'due' => Carbon::create(2026, 12, 5), 'amount' => 300000.0, 'paid' => false, 'paid_date' => null],
            ['label' => 'Termin 1', 'due' => Carbon::create(2026, 12, 5), 'amount' => 1800000.0, 'paid' => false, 'paid_date' => null],
            ['label' => 'Termin 2', 'due' => Carbon::create(2027, 2, 5), 'amount' => 1800000.0, 'paid' => false, 'paid_date' => null],
        ];

        $values['rincian_tagihan'] = $this->billingRows($samplePlan, [1, 2], 0.0);

        $rendered = $this->render($content, $values, false, true);
        $rendered = preg_replace('/<!--\/?JIKA_[A-Z0-9_]+-->/', '', $rendered);

        return $this->toPdf(
            $rendered,
            true
        );
    }

    /* ==========================================================
     * INVOICE PAKET
     * ========================================================== */

    /**
     * Gabungan invoice siswa untuk pendaftaran aktif dengan paket yang sama (reguler / private dibedakan).
     * Hanya tampilan: data pembayaran tiap pendaftaran tetap terpisah.
     */
    private function combinedValuesFor(Payment $payment): array
    {
        $own    = $payment->enrollment;
        $column = $own->private_package_id ? 'private_package_id' : 'program_package_id';

        $parts = in_array($own->status, ['Active', 'Waiting Class'], true)
            ? $this->partsFor($own->student_id, $column, $own->{$column}, $payment)
            : [];

        return count($parts) < 2 ? $this->valuesFor($payment) : $this->mergeParts($parts);
    }

    /** Isi invoice tiap pendaftaran aktif siswa dengan paket yang sama (yang sudah ada pembayarannya). */
    private function partsFor(int $studentId, string $column, $packageId, ?Payment $current = null): array
    {
        if (! $packageId) {
            return [];
        }

        $group = \App\Models\ClassEnrollment::query()
            ->where('student_id', $studentId)
            ->whereIn($column, $column === 'program_package_id'
                ? app(PaketGabunganService::class)->idSetara($packageId)
                : [$packageId])
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->orderBy('id')
            ->get();

        $parts = [];

        foreach ($group as $enrollment) {
            $last = $current && $enrollment->id === $current->enrollment_id
                ? $current
                : $enrollment->packagePayments()->latest('id')->first();

            if (! $last) {
                continue;
            }

            $last->loadMissing([
                'enrollment.student.currentLevel.category',
                'enrollment.class.schedules',
                'enrollment.programPackage.program',
                'enrollment.programPackage.level',
                'enrollment.privatePackage',
            ]);

            $parts[] = $this->valuesFor($last);
        }

        return $parts;
    }

    /** Satukan beberapa isi invoice: angka dijumlah, rincian dikelompokkan per kelas. */
    /** Gabungkan rencana tagihan beberapa program: baris berlabel sama dijumlah. */
    private function mergePlans(array $plans): array
    {
        $merged = array_shift($plans);

        foreach ($plans as $plan) {
            foreach ($plan as $row) {
                $hit = null;

                foreach ($merged as $k => $m) {
                    if ($m['label'] === $row['label']) {
                        $hit = $k;
                        break;
                    }
                }

                if ($hit === null) {
                    $merged[] = $row;
                    continue;
                }

                $m = $merged[$hit];
                $paidAmount = (float) ($m['paid_amount'] ?? ($m['paid'] ? $m['amount'] : 0))
                    + (float) ($row['paid_amount'] ?? ($row['paid'] ? $row['amount'] : 0));
                $amount = (float) $m['amount'] + (float) $row['amount'];

                $merged[$hit]['amount']      = $amount;
                $merged[$hit]['paid_amount'] = $paidAmount;
                $merged[$hit]['none']        = ! empty($m['none']) && ! empty($row['none']);
                $merged[$hit]['paid']        = $paidAmount + 0.005 >= $amount;
                $merged[$hit]['paid_date']   = ($m['paid_date'] ?? null) && ($row['paid_date'] ?? null)
                    ? max($m['paid_date'], $row['paid_date'])
                    : ($m['paid_date'] ?? $row['paid_date'] ?? null);
            }
        }

        return array_values($merged);
    }

    private function mergeParts(array $parts): array
    {
        $all    = collect($parts)->map(fn ($p) => $p[0]);
        $values = $all->first(); // nomor invoice mengikuti pendaftaran paling awal

        // Info "yang harus dibayar" diambil dari pendaftaran pertama yang belum lunas
        if ($due = collect($parts)->first(fn ($p) => $p[2])) {
            foreach (['tanggal_tagihan', 'tahap', 'status', 'jatuh_tempo_berikutnya', 'contoh_keterangan'] as $key) {
                $values[$key] = $due[0][$key];
            }
        }

        foreach (['total_tagihan', 'sudah_dibayar', 'jumlah_dibayar', 'sisa_setelah_ini', 'harga_paket', 'harga_per_bulan'] as $key) {
            $values[$key] = $this->rupiah($all->sum(fn ($v) => (float) preg_replace('/\D/', '', $v[$key])));
        }

        $values['jumlah_pertemuan'] = (string) $all->sum(fn ($v) => (int) $v['jumlah_pertemuan']);

        foreach (['paket', 'kelas', 'jadwal', 'daftar_pertemuan', 'catatan', 'rincian_dibayar'] as $key) {
            $values[$key] = $all->pluck($key)->filter()->unique()->implode('<br>');
        }

        foreach (['rincian_awal', 'rincian_diskon', 'rincian_tambahan'] as $key) {
            $values[$key] = $all->pluck($key)->implode('');
        }

        // Rincian bayar: baris yang sama (Termin 1, Termin 2, ...) dari kedua program dijadikan satu baris
        if ($all->every(fn ($v) => isset($v['_plan']))) {
            $plan = $this->mergePlans($all->pluck('_plan')->all());
            $current = $this->currentDueIndexes($plan);

            $values['rincian_tagihan'] = $this->billingRows(
                $plan, $current,
                (float) $all->sum(fn ($v) => $v['_discount'] ?? 0),
                $all->contains(fn ($v) => ! empty($v['_discount_info']))
            );
            $values['status'] = $current === []
                ? '<span style="color:#1E8E3E;font-weight:bold;">Lunas</span>'
                : 'Belum Lunas';
        } else {
            // Tanpa rencana tagihan: rincian diberi judul per kelas
            $values['rincian_tagihan'] = $all->map(fn ($v) => '<tr><td colspan="5" style="border:1px solid #000;padding:3px 6px;font-weight:bold;">'
                . $v['kelas'] . '</td></tr>' . $v['rincian_tagihan'])->implode('');
        }

        return [
            $values,
            collect($parts)->contains(fn ($p) => $p[1]),
            collect($parts)->contains(fn ($p) => $p[2]),
        ];
    }

    private function valuesFor(Payment $payment): array
    {
        $enrollment = $payment->enrollment;
        $student = $enrollment->student;

        $package = $enrollment->private_package_id
            ? $enrollment->privatePackage
            : $enrollment->programPackage;

        $months = $this->installments->monthsFor($enrollment);

        $lesTotal = (float) (
            $this->installments->packageTotal($enrollment) ?? 0
        );

        $paid = (float) $payment->amount_paid;
        $remaining = (float) $payment->remaining_bill;

        // Hanya menghitung pembayaran paket sebelumnya.
        $previous = (float) $enrollment->packagePayments()
            ->where('id', '<', $payment->id)
            ->sum('amount_paid');

        $unpaid = $remaining > 0;
        $hasInstallment = $unpaid || $previous > 0;

        $levelName = $this->installments->levelNameFor($enrollment);

        $paymentDate = $payment->payment_date;

        $nextDueDate = null;

        if ($unpaid && $paymentDate) {
            // Jarak ke pembayaran berikutnya mengikuti paket: 1 bulan untuk termin bulanan,
            // 3 bulan untuk HSK 6 bulan dengan 2 termin, dst. Skema Lunas tetap 1 bulan.
            $nextDueDate = $this->installments->nextDueDate($enrollment, $paymentDate);
        }

        // Invoice tagihan: rincian pendaftaran, aktivitas, dan Lunas / Termin 1..N dengan jatuh tempo dari admin
        $homeVisit = $this->homeVisitAtConversion($enrollment);
        $plan    = $this->billingPlan(
            $enrollment,
            $enrollment->packagePayments()->where('id', '<=', $payment->id)->orderBy('id')->get(),
            $homeVisit
        );
        $current = $this->currentDueIndexes($plan);

        $tahap = $current !== []
            ? implode(' & ', array_map(fn (int $i) => $plan[$i]['label'], $current))
            : (string) $payment->payment_stage;

        $tahap = $this->stageDisplay($tahap);

        // Tanggal tagihan = jatuh tempo yang diinput admin; kalau kosong, pakai jarak otomatis seperti sebelumnya.
        // Kalau sudah lunas semua, tampilkan tanggal pembayaran terakhir ini.
        $billDate = $current !== []
            ? ($plan[$current[0]]['due'] ?? $nextDueDate)
            : ($unpaid ? $nextDueDate : $payment->payment_date);

        $discount = (float) $enrollment->discount;
        $hvAmount = (float) ($homeVisit['amount'] ?? 0);
        $planSum  = array_sum(array_column($plan, 'amount')) - $hvAmount;
        $totalBill = (float) $payment->total_bill;

        // Baris Diskon hanya ditampilkan kalau rincian di atas belum memotong diskon
        $showDiscount = $discount > 0 && abs(($planSum - $totalBill) - $discount) < 1;

        $values = [
            'logo' => $this->logoTag(),

            'watermark' => $this->watermarkTag(),

            // Satu invoice per pendaftaran: nomor = nomor pembayaran pertama (sama dengan invoice tagihan sebelum bayar)
            'nomor_invoice' => e(
                $enrollment->packagePayments()->orderBy('id')->value('invoice_number') ?: $payment->invoice_number
            ),

            // Format lama, dipertahankan untuk template yang sudah diedit admin
            'tanggal_bayar' => e(
                $this->dateId($payment->payment_date)
            ),

            'tanggal_tagihan' => e($this->dateId($billDate)),
            'tahap' => e($tahap),
            // Lunas = hijau; Belum Lunas ikut warna merah dari template
            'status' => $unpaid
                ? 'Belum Lunas'
                : '<span style="color:#1E8E3E;font-weight:bold;">Lunas</span>',
            'rincian_tagihan' => $this->billingRows($plan, $current, $discount, ! $showDiscount),
            // Untuk menggabungkan rincian dua program; dibuang sebelum dirender
            '_plan'     => $plan,
            '_discount'      => (float) $discount,
            '_discount_info' => ! $showDiscount,
            'alamat_home_visit' => filled($enrollment->home_visit_address)
                ? nl2br(e(trim($enrollment->home_visit_address)))
                : '',

            'nama_siswa' => e($student?->name),
            'level' => e($levelName),
            'kelas' => e($enrollment->class?->class_name ?: 'Belum masuk kelas'),
            'daftar_pertemuan' => $this->sessionDatesByMonth($enrollment) ?: '-',

            'jadwal' => implode(
                '<br>',
                array_map(
                    'e',
                    $this->scheduleLines($enrollment)
                )
            ) ?: '-',

            'lokasi' => 'Haoyou Educator',

            'paket' => e($package?->package_name),
            'jumlah_pertemuan' => e($package?->total_meetings),
            'jumlah_bulan' => (string) $months,

            'harga_per_bulan' => $this->rupiah(
                $months > 0
                    ? round($lesTotal / $months)
                    : $lesTotal
            ),

            'harga_paket' => $this->rupiah($lesTotal),

            // Baris di atas Biaya Les: pendaftaran dan aktivitas
            'rincian_awal' =>
                $this->feeRow(
                    'Biaya pendaftaran',
                    (float) $enrollment->registration_fee
                )
                . $this->feeRow(
                    'Biaya aktivitas',
                    (float) $enrollment->activity_fee
                ),

            // Baris diskon tidak ditampilkan pada invoice.
            'rincian_diskon' => '',

            // Dipertahankan untuk template lama yang masih memakai satu penanda.
            'rincian_tambahan' =>
                $this->feeRow(
                    'Biaya pendaftaran',
                    (float) $enrollment->registration_fee
                )
                . $this->feeRow(
                    'Biaya aktivitas',
                    (float) $enrollment->activity_fee
                ),

            // Termasuk Home Visit saat konversi (digabung di invoice yang sama)
            'total_tagihan' => $this->rupiah(
                (float) $payment->total_bill + $hvAmount
            ),

            'catatan' => filled($enrollment->notes)
                ? nl2br(e(trim($enrollment->notes)))
                : '',

            'sudah_dibayar' => $this->rupiah($previous),
            'rincian_dibayar' => e($this->paidComponentsLabel($enrollment, $payment, $previous, $paid)),
            'jumlah_dibayar' => $this->rupiah($paid),
            'sisa_setelah_ini' => $this->rupiah($remaining),

            'jatuh_tempo_berikutnya' => $nextDueDate
                ? e($this->dateId($nextDueDate))
                : '',

            // Bagian kosong (mis. private tanpa level) dibuang supaya tidak ada titik ganda.
            'contoh_keterangan' => $unpaid
                ? e(implode('.', array_filter([
                    Str::lower(Str::slug((string) $student?->name, '')),
                    str_replace(' ', '', (string) $levelName),
                    $this->nextStage(
                        $payment->payment_stage,
                        $enrollment->payment_scheme,
                        $this->installments->terminCountFor($enrollment),
                    ),
                ], fn ($part) => $part !== '')))
                : '',
        ];

        return [$values, $hasInstallment, $unpaid];
    }

    /**
     * Rencana tagihan enrollment per baris: Biaya Pendaftaran, Biaya Aktivitas, lalu Lunas / Pelunasan
     * atau Termin 1..N. Status lunas dihitung sampai pembayaran invoice ini (id <= payment ini), jadi
     * invoice lama tetap menunjukkan kondisi pada saat itu. Jatuh tempo = tanggal yang diinput admin
     * saat konversi (class_enrollments.form_manual); kosong kalau admin belum mengisinya.
     *
     * @return array<int, array{label: string, due: ?Carbon, amount: float, paid: bool, paid_date: mixed}>
     */
    private function billingPlan(
        \App\Models\ClassEnrollment $enrollment,
        \Illuminate\Support\Collection $ordered,
        ?array $homeVisit = null,
    ): array {
        // $ordered = pembayaran paket sampai invoice ini; kosong = invoice tagihan sebelum ada pembayaran
        // (enrollment belum tersimpan), jadwal dihitung dengan asumsi DP minimal.
        $first      = $ordered->first();
        $firstStage = $first?->payment_stage;

        $manual = is_array($enrollment->form_manual) ? $enrollment->form_manual : [];

        // Skema Lunas: kolom Rincian Bayar di invoice memakai nama paket, bukan kata "Lunas"
        // (kolom Tahap tetap "Lunas" karena memakai 'label').
        $lunasName = $enrollment->programPackage?->package_name
            ?? $enrollment->privatePackage?->package_name
            ?? $enrollment->class?->programPackage?->package_name;

        $manualDate = function (string ...$keys) use ($manual): ?Carbon {
            foreach ($keys as $key) {
                $raw = $manual[$key] ?? null;

                if ($raw === null || trim((string) $raw) === '') {
                    continue;
                }

                try {
                    return Carbon::parse($raw);
                } catch (\Throwable) {
                    // tanggal tidak valid: abaikan
                }
            }

            return null;
        };

        // Sebaran uang per pembayaran: pendaftaran, aktivitas, lalu biaya les (urutan sama dengan formulir)
        $due        = $this->installments->componentsDue($enrollment);
        $previous   = 0.0;
        $regPaid    = 0.0;
        $actPaid    = 0.0;
        $regDate    = null;
        $actDate    = null;
        $hvPaid     = 0.0;
        $hvDate     = null;
        $lesByStage = [];

        foreach ($ordered as $paid) {
            $amount = (float) $paid->amount_paid;
            $parts  = $this->installments->paymentComponents($enrollment, $previous, $amount);

            $regPaid += $parts['pendaftaran'];
            $actPaid += $parts['aktivitas'];
            $hvPaid  += $parts['home_visit'];

            if ($parts['pendaftaran'] > 0) {
                $regDate = $paid->payment_date;
            }

            if ($parts['aktivitas'] > 0) {
                $actDate = $paid->payment_date;
            }

            if ($parts['home_visit'] > 0) {
                $hvDate = $paid->payment_date;
            }

            $lesByStage[$paid->payment_stage] = ['amount' => $parts['les'], 'date' => $paid->payment_date];
            $previous += $amount;
        }

        $lines = [];

        if ($due['pendaftaran'] > 0) {
            $lines[] = [
                'label'     => 'Biaya Pendaftaran',
                'due'       => $manualDate('dp_pendaftaran_tanggal'),
                'amount'    => (float) $due['pendaftaran'],
                'paid'      => $regPaid + 0.005 >= $due['pendaftaran'],
                'paid_date' => $regDate,
                'paid_amount' => min($regPaid, (float) $due['pendaftaran']),
            ];
        } else {
            // Tidak ada biaya pendaftaran: tetap tampil Rp0 supaya jelas tidak ada tagihan
            $lines[] = ['label' => 'Biaya Pendaftaran', 'due' => null, 'amount' => 0.0, 'paid' => true,
                'paid_date' => null, 'paid_amount' => 0.0, 'none' => true];
        }

        if ($due['aktivitas'] > 0) {
            $lines[] = [
                'label'     => 'Biaya Aktivitas',
                'due'       => $manualDate('dp_aktivitas_tanggal'),
                'amount'    => (float) $due['aktivitas'],
                'paid'      => $actPaid + 0.005 >= $due['aktivitas'],
                'paid_date' => $actDate,
                'paid_amount' => min($actPaid, (float) $due['aktivitas']),
            ];
        } else {
            $lines[] = ['label' => 'Biaya Aktivitas', 'due' => null, 'amount' => 0.0, 'paid' => true,
                'paid_date' => null, 'paid_amount' => 0.0, 'none' => true];
        }

        // Home Visit bagian dari tagihan paket (kelas private baru): uang masuk menutup pendaftaran, aktivitas,
        // lalu Home Visit (Rp50.000 per pertemuan) sebelum biaya les. Pertemuan yang belum tertutup tetap Belum Lunas.
        if (($due['home_visit'] ?? 0) > 0) {
            $meetings = $this->installments->homeVisitMeetingsFor($enrollment);
            $perFee   = ExtraFeeService::FEE_HOME_VISIT;
            $hvLunas  = $hvPaid + 0.005 >= $due['home_visit'];
            $closed   = $hvLunas ? $meetings : min($meetings, (int) floor(($hvPaid + 0.005) / $perFee));

            $lines[] = [
                'label'       => 'Biaya Home Visit (' . $meetings . ' pertemuan)',
                'due'         => $manualDate('dp_home_visit_tanggal', 'dp_pendaftaran_tanggal'),
                'amount'      => (float) $due['home_visit'],
                'paid'        => $hvLunas,
                'paid_date'   => $hvDate,
                'paid_amount' => min($hvPaid, (float) $due['home_visit']),
                'danger'      => true,
                'detail'      => $closed . ' dari ' . $meetings . ' pertemuan lunas',
            ];
        }

        // Home Visit lama (dicatat per pertemuan bersama DP): dibayar bersamaan dengan DP, jatuh tempo mengikuti tanggal DP
        if ($homeVisit && $homeVisit['amount'] > 0) {
            $lines[] = [
                'label'     => 'Biaya Home Visit' . ($homeVisit['sessions'] ? ' (' . $homeVisit['sessions'] . ' pertemuan)' : ''),
                'due'       => $manualDate('dp_home_visit_tanggal', 'dp_pendaftaran_tanggal'),
                'amount'    => (float) $homeVisit['amount'],
                'paid'      => (bool) $homeVisit['paid'],
                'paid_date' => $homeVisit['paid_date'],
            ];
        }

        // Invoice sebelum ada pembayaran mengasumsikan DP minimal. Kalau tidak ada biaya pendaftaran/aktivitas
        // (siswa lama), batas minimal Rp1 di sistem hanya syarat input, bukan tagihan: jangan dikurangkan dari biaya les.
        $dp = $first
            ? (float) $first->amount_paid
            : (((float) $enrollment->registration_fee > 0 || (float) $enrollment->activity_fee > 0)
                ? $this->installments->minimumDownPayment(
                    (float) $enrollment->registration_fee,
                    (float) $enrollment->activity_fee,
                    (float) ($this->installments->totalBillFor($enrollment) ?? 0),
                )
                : 0.0);

        if ($firstStage === 'Lunas') {
            // Dibayar sekaligus: biaya les masuk baris Lunas
            $les = $lesByStage['Lunas'] ?? null;

            if ($les && $les['amount'] > 0) {
                $lines[] = [
                    'label'     => 'Lunas',
                    'display'   => $lunasName ?: 'Lunas',
                    'due'       => $manualDate('termin1_lunas_tanggal', 'termin1_tanggal'),
                    'amount'    => (float) $les['amount'],
                    'paid'      => true,
                    'paid_date' => $les['date'],
                ];
            }
        } elseif ($enrollment->payment_scheme === 'Termin') {
            // Termin 1..N sebanyak jumlah termin program; yang sudah dibayar memakai nominal sebenarnya
            $shares = $this->installments->terminLesShares($enrollment, $dp)['shares'];

            foreach (range(1, count($shares)) as $n) {
                $paidLes = $lesByStage['Termin ' . $n] ?? null;
                $isPaid  = $paidLes !== null && $paidLes['amount'] > 0;

                $lines[] = [
                    'label'     => 'Termin ' . $n,
                    'due'       => $n === 1
                        ? $manualDate('termin1_lunas_tanggal', 'termin1_tanggal')
                        : $manualDate('termin' . $n . '_tanggal'),
                    'amount'    => (float) ($isPaid ? $paidLes['amount'] : ($shares[$n - 1] ?? 0)),
                    'paid'      => $isPaid,
                    'paid_date' => $isPaid ? $paidLes['date'] : null,
                ];
            }
        } else {
            // Skema Lunas dengan DP: pelunasan membayar sisa biaya les
            $paidLes = $lesByStage['Pelunasan'] ?? null;
            $isPaid  = $paidLes !== null && $paidLes['amount'] > 0;
            $amount  = $isPaid
                ? $paidLes['amount']
                : $this->installments->terminLesShares($enrollment, $dp)['les_remaining'];

            if ($amount > 0) {
                $lines[] = [
                    'label'     => 'Lunas',
                    'display'   => $lunasName ?: 'Lunas',
                    'due'       => $manualDate('termin1_lunas_tanggal', 'termin1_tanggal'),
                    'amount'    => (float) $amount,
                    'paid'      => $isPaid,
                    'paid_date' => $isPaid ? $paidLes['date'] : null,
                ];
            }
        }

        return $lines;
    }

    /**
     * Biaya Home Visit yang dibayar saat konversi (dicatat bersamaan dengan DP, per pertemuan), digabung
     * ke invoice tagihan. Home Visit yang ditagih belakangan per sesi tetap punya invoice sendiri
     * (invoice biaya tambahan): hanya pembayaran yang dibuat dalam transaksi konversi yang sama yang dihitung.
     *
     * @return array{amount: float, paid: bool, paid_date: mixed, sessions: int}|null
     */
    private function homeVisitAtConversion(\App\Models\ClassEnrollment $enrollment): ?array
    {
        $first = $enrollment->packagePayments()->orderBy('id')->first();

        if (! $first || ! $first->created_at) {
            return null;
        }

        $charges = Payment::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('payment_type', Payment::TYPE_HOME_VISIT)
            ->where(function ($q) use ($first) {
                // Satu nomor invoice dengan DP; data lama (nomor terpisah) dikenali lewat waktu pembuatan
                $q->where('invoice_number', $first->invoice_number)
                    ->orWhereBetween('created_at', [
                        $first->created_at->copy()->subMinutes(2),
                        $first->created_at->copy()->addMinutes(2),
                    ]);
            })
            ->get();

        if ($charges->isEmpty()) {
            return null;
        }

        return [
            'amount'    => (float) $charges->sum('amount_paid'),
            'paid'      => true,
            'paid_date' => $charges->first()->payment_date,
            'sessions'  => $charges->count(),
        ];
    }

    /**
     * Baris yang harus dibayar sekarang: baris belum lunas yang pertama, ditambah baris belum lunas
     * berikutnya yang jatuh tempo di tanggal yang sama (mis. Aktivitas bersama Termin 1).
     *
     * @return array<int, int> indeks baris di $plan
     */
    private function currentDueIndexes(array $plan): array
    {
        $indexes = [];
        $dueDate = null;

        foreach ($plan as $i => $line) {
            if ($line['paid']) {
                continue;
            }

            $date = $line['due']?->toDateString();

            if ($indexes === []) {
                $indexes[] = $i;
                $dueDate   = $date;

                continue;
            }

            if ($dueDate !== null && $date === $dueDate) {
                $indexes[] = $i;
            }
        }

        return $indexes;
    }

    /**
     * Baris tabel rincian bayar invoice tagihan (header dan baris Total tagihan ada di template).
     * Baris yang harus dibayar sekarang berwarna merah. Keterangan: "Lunas" (hijau) atau "Belum Lunas", tanggal lunas di kolom sendiri.
     */
    private function billingRows(array $plan, array $current, float $discount, bool $info = false): string
    {
        $td = 'border:1px solid #000;padding:3px 6px;vertical-align:top;';

        $html = '';

        foreach ($plan as $i => $line) {
            $row = $td . (in_array($i, $current, true)
                ? 'color:#EE0000;font-weight:bold;background:#FDECEC;'
                : '');

            // Keterangan: Lunas (hijau) atau Belum Lunas; tanggal lunas di kolom terpisah
            // Home Visit yang belum lunas selalu merah
            $note = ! empty($line['none'])
                ? '-'
                : ($line['paid']
                ? '<span style="color:#1E8E3E;font-weight:bold;">Lunas</span>'
                : (! empty($line['danger'])
                    ? '<span font-weight:bold;">Belum Lunas</span>'
                    : 'Belum Lunas'));

            // Nominal tagihan ada di kolom Nominal; dibayar dan sisa ditulis di bawah status
            $paidAmount = (float) ($line['paid_amount'] ?? ($line['paid'] ? $line['amount'] : 0.0));
            $sisa       = max((float) $line['amount'] - $paidAmount, 0.0);

            $paidDate = ($line['paid'] && $line['paid_date']) ? e($this->dateId($line['paid_date'])) : '-';

            $html .= '<tr>'
                . '<td style="' . $row . '">' . e($line['display'] ?? $line['label']) . '</td>'
                . '<td style="' . $row . 'text-align:center;">' . ($line['due'] ? e($this->dateId($line['due'])) : '-') . '</td>'
                . '<td style="' . $row . 'text-align:right;white-space:nowrap;">' . $this->rupiah($line['amount']) . '</td>'
                . '<td style="' . $row . 'text-align:center;">' . $note . '</td>'
                . '<td style="' . $row . 'text-align:center;">' . $paidDate . '</td>'
                . '</tr>';
        }

        return $html;
    }

    /* ==========================================================
     * INVOICE BIAYA TAMBAHAN
     * ========================================================== */

    private function extraValuesFor(Payment $payment, ?\Illuminate\Support\Collection $group = null): array
    {
        $group = ($group === null || $group->isEmpty()) ? collect([$payment]) : $group;

        $session = $payment->session;
        $enrollment = $payment->enrollment;

        // Siswa harus berasal dari enrollment pembayar.
        $student = $enrollment->student;

        // Kelas diambil dari enrollment karena sesi pengganti
        // dapat memiliki class_id = null.
        $className = $enrollment->class?->class_name ?? '';

        $sessionDate = $session->session_date;

        $startTime = $session->start_time;
        $endTime = $session->end_time;

        $time = $startTime
            ? substr((string) $startTime, 0, 5)
            : '';

        if ($endTime) {
            $time .= ($time !== '' ? ' - ' : '')
                . substr((string) $endTime, 0, 5);
        }

        $label = fn (Payment $p) => match ($p->payment_type) {
            Payment::TYPE_REPLACEMENT =>
                'Pertemuan tambahan (kelas pengganti)',

            Payment::TYPE_HOME_VISIT =>
                'Biaya guru mengajar ke rumah murid',

            default => (string) $p->payment_type,
        };

        $rows = $group->map(fn (Payment $p) => $this->extraRow(
            $label($p),
            $this->rupiah((float) $p->amount_paid)
        ))->implode('');

        $jenisBiaya = $group->map(fn (Payment $p) => e($label($p)))->implode('<br>');
        $total      = (float) $group->sum('amount_paid');

        // Jatuh tempo diambil dari tagihan dengan nomor invoice yang sama; invoice lama tanpa tagihan memakai tanggal bayar
        $billDue = \App\Models\ReplacementBill::where('invoice_number', $payment->invoice_number)->value('due_date')
            ?: $payment->payment_date;

        $lines = $group->map(fn (Payment $p) => [
            'label'     => $p->payment_type === Payment::TYPE_HOME_VISIT ? 'Home Visit (guru ke rumah)' : 'Kelas Pengganti',
            'due'       => $billDue ? Carbon::parse($billDue) : null,
            'amount'    => (float) $p->amount_paid,
            'paid'      => true,
            'paid_date' => $p->payment_date,
        ])->values()->all();

        $location = collect([
            $session->location_type,
            $session->room,
            $session->location_type === 'Online' ? $session->meeting_link : null,
        ])->filter()->unique()->implode(' - ');

        return [
            'logo' => $this->logoTag(),

            'nomor_invoice' => e($payment->invoice_number),

            'tanggal_bayar' => e(
                $this->dateId($payment->payment_date)
            ),

            'jenis_biaya' => $jenisBiaya,
            'rincian_biaya' => $rows,

            'nama_siswa' => e($student?->name),
            'kelas' => e($className),

            'tanggal_pertemuan' => e(
                $this->dateId($sessionDate)
            ),

            'jam_pertemuan' => e($time),

            'guru' => e($session->teacher?->name),

            'lokasi' => e(
                $location !== ''
                    ? $location
                    : 'Haoyou Educator'
            ),

            'jumlah_dibayar' => $this->rupiah($total),

            'metode_bayar' => e(
                $payment->payment_method
            ),

            // Invoice tagihan: jatuh tempo dari tagihan yang terbit sebelum bayar (kalau ada)
            'tanggal_tagihan' => e($this->dateId($billDue)),
            'status'          => '<span style="color:#1E8E3E;font-weight:bold;">Lunas</span>',
            'rincian_tagihan' => $this->billingRows($lines, [], 0.0),
            'total_tagihan'   => $this->rupiah($total),
        ];
    }

    /**
     * Daftar tanggal pertemuan kelas per bulan, mis. "November 2026: 3, 10, 17, 24".
     * Kosong kalau siswa belum masuk kelas.
     */
    private function sessionDatesByMonth(\App\Models\ClassEnrollment $enrollment): string
    {
        if (! $enrollment->class_id) {
            return '';
        }

        $dates = ClassSession::where('class_id', $enrollment->class_id)
            ->where('kind', 'Regular')
            ->orderBy('session_date')
            ->pluck('session_date');

        if ($dates->isEmpty()) {
            return '';
        }

        $lines = $dates
            ->map(fn ($d) => Carbon::parse($d))
            ->groupBy(fn (Carbon $d) => $d->format('Y-m'))
            ->map(function ($group) {
                $month = e($group->first()->copy()->locale('id')->translatedFormat('F Y'));
                $days  = $group->map(fn (Carbon $d) => $d->format('j'))->implode(', ');

                return '<strong>' . $month . ':</strong> ' . e($days);
            });

        return $lines->implode('<br>');
    }

    /**
     * Label komponen yang dibayar pada invoice ini, mis. "Biaya Aktivitas & Termin 1",
     * "Biaya Pendaftaran", atau "Pelunasan". Dihitung dari urutan penyebaran uang
     * (pendaftaran, aktivitas, biaya les).
     */
    private function paidComponentsLabel(\App\Models\ClassEnrollment $enrollment, Payment $payment, float $previous, float $paid): string
    {
        $parts = $this->installments->paymentComponents($enrollment, $previous, $paid);

        $labels = [];

        if ($parts['pendaftaran'] > 0) {
            $labels[] = 'Biaya Pendaftaran';
        }

        if ($parts['aktivitas'] > 0) {
            $labels[] = 'Biaya Aktivitas';
        }

        if (($parts['home_visit'] ?? 0) > 0) {
            $labels[] = 'Biaya Home Visit';
        }

        if ($parts['les'] > 0) {
            $labels[] = match ($payment->payment_stage) {
                'DP'     => 'Biaya Les (DP)',
                'Lunas'  => 'Biaya Les (Lunas)',
                default  => $payment->payment_stage,   // Termin 1..N / Pelunasan
            };
        }

        return $labels !== [] ? implode(' & ', $labels) : (string) $payment->payment_stage;
    }

    /* ==========================================================
     * RENDER DAN PDF
     * ========================================================== */

    private function render(
        string $html,
        array $values,
        bool $hasInstallment,
        bool $unpaid
    ): string {
        // Daftar pertemuan dibagi dua kolom: separuh pertama di kiri, sisanya di kanan
        if (! empty($values['daftar_pertemuan'])) {
            $values['daftar_pertemuan'] = $this->splitInTwoColumns((string) $values['daftar_pertemuan']);
        }

        $html = str_replace(
            [
                '<!--RINCIAN_AWAL-->',
                '<!--RINCIAN_DISKON-->',
                '<!--RINCIAN_TAMBAHAN-->',
                '<!--RINCIAN_TAGIHAN-->',
            ],
            [
                $values['rincian_awal'] ?? '',
                $values['rincian_diskon'] ?? '',
                $values['rincian_tambahan'] ?? '',
                $values['rincian_tagihan'] ?? '',
            ],
            $html
        );

        $html = $this->block(
            $html,
            'JIKA_ADA_CICILAN',
            $hasInstallment
        );

        $html = $this->block(
            $html,
            'JIKA_BELUM_LUNAS',
            $unpaid
        );

        $html = $this->block(
            $html,
            'JIKA_ADA_CATATAN',
            ($values['catatan'] ?? '') !== ''
        );

        $html = $this->block(
            $html,
            'JIKA_HOME_VISIT',
            ($values['alamat_home_visit'] ?? '') !== ''
        );

        $map = [];

        foreach ($values as $key => $value) {
            $map['{' . $key . '}'] =
                ($value === '' || $value === null)
                    ? '&nbsp;'
                    : (string) $value;
        }

        // Template hanya diproses sebagai teks HTML.
        return strtr($html, $map);
    }

    private function block(
        string $html,
        string $tag,
        bool $keep
    ): string {
        return preg_replace_callback(
            '/<!--\s*' . $tag . '\s*-->(.*?)<!--\s*\/'
                . $tag . '\s*-->/s',
            fn ($matches) => $keep ? $matches[1] : '',
            $html
        );
    }

    private function toPdf(string $body, bool $landscape = false): string
    {
        $html = '<!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <style>
                @page {
                    margin: ' . ($landscape ? '1.2cm 2cm' : '1.6cm') . ';
                }

                body {
                    font-family: Helvetica, Arial, sans-serif;
                    font-size: 11pt;
                    color: #1f1a17;
                }

                table {
                    border-collapse: collapse;
                }
            </style>
        </head>
        <body>'
            . $body
            . '</body>
        </html>';

        $make = fn (string $h) => Pdf::loadHTML($h)
            ->setPaper('a4', $landscape ? 'landscape' : 'portrait')
            ->output();

        try {
            return $make($html);
        } catch (\Dompdf\Exception $e) {
            // Template tersimpan kadang punya <tr>/<td> di luar <table>
            // (mis. sisa editor). Rapikan lalu coba sekali lagi.
            if (! str_contains($e->getMessage(), 'Parent table not found')) {
                throw $e;
            }

            return $make($this->repairOrphanTableCells($html));
        }
    }

    /**
     * Membungkus <td>/<th> tanpa <tr> dan <tr> tanpa <table> agar dompdf
     * tidak error "Parent table not found for table cell".
     */
    private function repairOrphanTableCells(string $html): string
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);

        // 1) sel tanpa baris
        foreach (iterator_to_array($xpath->query('//td[not(ancestor::tr)] | //th[not(ancestor::tr)]')) as $cell) {
            $tr = $dom->createElement('tr');
            $cell->parentNode->insertBefore($tr, $cell);
            $tr->appendChild($cell);
        }

        // 2) baris tanpa tabel
        foreach (iterator_to_array($xpath->query('//tr[not(ancestor::table)]')) as $tr) {
            $table = $dom->createElement('table');
            $table->setAttribute('style', 'width:100%;border-collapse:collapse;');
            $tr->parentNode->insertBefore($table, $tr);
            $table->appendChild($tr);
        }

        return $dom->saveHTML();
    }

    /* ==========================================================
     * HELPER
     * ========================================================== */

    /**
     * Contoh keterangan transfer untuk tahap berikutnya.
     * Skema Termin: DP lalu Termin 1, Termin 2, ... sampai jumlah termin enrollment, lalu Pelunasan.
     * Skema Lunas: DP lalu Pelunasan.
     */
    private function nextStage(?string $stage, ?string $scheme = null, int $terminCount = 3): string
    {
        if ($stage === 'DP') {
            return $scheme === 'Termin' ? 'Termin1' : 'Pelunasan';
        }

        if (preg_match('/^Termin (\d+)$/', (string) $stage, $m) === 1) {
            $n = (int) $m[1];

            return $n < $terminCount ? 'Termin' . ($n + 1) : 'Pelunasan';
        }

        return 'Termin';
    }

    /**
     * Nama tahap bayar untuk kolom Info Pembayaran: "Lunas" ditampilkan sebagai "Pelunasan".
     * Tahap lain (DP, Termin 1, Biaya Aktivitas, dst.) tidak berubah. Rincian Bayar tetap memakai label aslinya.
     */
    private function stageDisplay(string $stage): string
    {
        return implode(' & ', array_map(
            fn (string $part) => trim($part) === 'Lunas' ? 'Pelunasan' : trim($part),
            explode(' & ', $stage)
        ));
    }

    /**
     * Bagi baris-baris (dipisah <br>) menjadi dua kolom sama banyak: kalau 8 baris, 1-4 di kiri dan 5-8 di kanan.
     * Ganjil: kolom kiri mendapat satu baris lebih banyak. Kurang dari 2 baris dibiarkan apa adanya.
     */
    private function splitInTwoColumns(string $html): string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/<br\s*\/?\s*>/i', $html)),
            fn (string $line) => $line !== ''
        ));

        if (count($lines) < 2) {
            return $html;
        }

        $half = (int) ceil(count($lines) / 2);
        $td   = 'width:50%;vertical-align:top;border:none;padding:0 ';

        return '<table style="width:100%;border-collapse:collapse;"><tr>'
            . '<td style="' . $td . '8px 0 0;">' . implode('<br>', array_slice($lines, 0, $half)) . '</td>'
            . '<td style="' . $td . '0 0 8px;">' . implode('<br>', array_slice($lines, $half)) . '</td>'
            . '</tr></table>';
    }

    /** Satu baris tabel Rincian Biaya invoice biaya tambahan. */
    private function extraRow(string $label, string $amount): string
    {
        $td = 'border:1px solid #000;padding:3px 6px;vertical-align:top;';

        return '<tr><td style="' . $td . '">' . e($label) . '</td>'
            . '<td style="' . $td . 'text-align:right;white-space:nowrap;">'
            . e($amount) . '</td></tr>';
    }

    private function feeRow(
        string $label,
        float $amount,
        bool $negative = false
    ): string {
        if ($amount <= 0) {
            return '';
        }

        $td = 'border:1px solid #000;'
            . 'padding:3px 6px;'
            . 'vertical-align:top;';

        return '<tr><td style="' . $td . '">'
            . e($label)
            . '</td>'
            . '<td style="' . $td
            . 'text-align:right;white-space:nowrap;">'
            . ($negative ? '- ' : '')
            . $this->rupiah($amount)
            . '</td></tr>';
    }

    private function dateId($date): string
    {
        if (! $date) {
            return '';
        }

        return Carbon::parse($date)
            ->locale('id')
            ->translatedFormat('j F Y');
    }

    /** Watermark logo di latar invoice paket. Kosong kalau file gambarnya belum ada. */
    private function watermarkTag(): string
    {
        $path = public_path('assets/img/invoice-watermark.png');

        if (! is_file($path)) {
            return '';
        }

        // Posisi tengah halaman A4 landscape (lebar isi kira-kira 728pt)
        return '<img src="data:image/png;base64,'
            . base64_encode(file_get_contents($path))
            . '" style="position:absolute;left:202pt;top:100pt;width:324pt;height:324pt;">';
    }

    private function logoTag(): string
    {
        $path = public_path('assets/img/logo.png');

        if (! is_file($path)) {
            return '';
        }

        return '<img src="data:image/png;base64,'
            . base64_encode(file_get_contents($path))
            . '" style="width:125px;height:auto;display:block;">';
    }

    private function rupiah(float $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }

    private function scheduleLines($enrollment): array
    {
        $schedules = $enrollment->class?->schedules;

        if (! $schedules || $schedules->isEmpty()) {
            return [];
        }

        return $schedules
            ->map(
                fn ($schedule) => $schedule->day
                    . ' '
                    . substr((string) $schedule->start_time, 0, 5)
            )
            ->values()
            ->all();
    }
}