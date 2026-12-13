<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\ClassSession;
use App\Models\ProgramPackage;
use App\Models\PrintTemplate;
use App\Models\Setting;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

class RegistrationFormService
{
    /** Daftar penanda yang boleh dipakai di template (ditampilkan di editor). */
    public const PLACEHOLDERS = [
        'Umum' => [
            'logo'                => 'Logo Haoyou',
            'tanggal_pendaftaran' => 'Tanggal pendaftaran',
            'nominal_pendaftaran' => 'Nominal biaya pendaftaran (dari Pengaturan)',
            'nominal_aktivitas'   => 'Nominal biaya aktivitas (dari Pengaturan)',
        ],
        'Wali Murid' => [
            'nama_orang_tua'    => 'Nama orang tua',
            'alamat'            => 'Alamat',
            'telepon_orang_tua' => 'Nomor telepon',
            'sosial_media'      => 'Sosial media',
        ],
        'Siswa' => [
            'nama_siswa'    => 'Nama siswa',
            'tanggal_lahir' => 'Tanggal lahir',
            'usia'          => 'Usia',
            'alergi'        => 'Alergi makanan',
            'sekolah'       => 'Nama sekolah',
        ],
        'Program' => [
            'level'  => 'Level',
            'paket'  => 'Nama paket',
            'jadwal' => 'Jadwal kelas (kosong kalau belum masuk kelas)',
            'total_pertemuan'   => 'Total pertemuan paket',
            'pertemuan_pertama' => 'Tanggal pertemuan pertama siswa ini',
            'expired_date'      => 'Expired date (pertemuan pertama + 1 bulan kalender, untuk private)',
            'materi'            => 'Materi yang diminta siswa (private)',
        ],
        'Biaya (siswa ini)' => [
            'biaya_pendaftaran' => 'Biaya pendaftaran',
            'biaya_aktivitas'   => 'Biaya aktivitas',
            'biaya_les'         => 'Biaya les (harga paket)',
            'total_pembayaran'  => 'Total pembayaran',
            'diskon' => 'Diskon',
            'biaya_home_visit' => 'Biaya Home Visit (Rp50.000 per pertemuan, Rp0 kalau bukan Home Visit)',
        ],
        'Pembayaran' => [
            'dp_pendaftaran_nominal' => 'Biaya pendaftaran: nominal',
            'dp_pendaftaran_tanggal' => 'Biaya pendaftaran: tanggal dibayar',
            'dp_aktivitas_nominal'   => 'Biaya aktivitas: nominal',
            'dp_aktivitas_tanggal'   => 'Biaya aktivitas: tanggal dibayar (kosong sampai lunas)',
            'dp_home_visit_nominal'  => 'Biaya Home Visit: nominal (kosong kalau bukan Home Visit)',
            'dp_home_visit_tanggal'  => 'Biaya Home Visit: tanggal dibayar (kosong sampai lunas)',
            'dp_awal_tanggal'        => 'Pembayaran pertama: tanggal',
            'termin1_lunas_nominal'  => 'Termin 1 / Lunas / Pelunasan: nominal',
            'termin1_lunas_tanggal'  => 'Termin 1 / Lunas / Pelunasan: tanggal',
            'dp_lunas_nominal' => 'DP/Lunas pertama: nominal',
            'dp_lunas_tanggal' => 'DP/Lunas pertama: tanggal',
            'dp_nominal'       => 'DP: nominal',
            'dp_tanggal'       => 'DP: tanggal',
            'lunas_nominal'    => 'Lunas/Pelunasan: nominal',
            'lunas_tanggal'    => 'Lunas/Pelunasan: tanggal',
            'termin1_nominal'  => 'Termin 1: nominal (rencana jadwal, atau yang sudah dibayar)',
            'termin1_tanggal'  => 'Termin 1: tanggal',
            'termin2_nominal'  => 'Termin 2: nominal (rencana jadwal, atau yang sudah dibayar)',
            'termin2_tanggal'  => 'Termin 2: tanggal',
            'termin3_nominal'  => 'Termin 3: nominal (rencana jadwal, atau yang sudah dibayar)',
            'termin3_tanggal'  => 'Termin 3: tanggal',
            'tabel_pembayaran' => 'Tabel pembayaran gabungan (Rincian | Jatuh Tempo | Nominal: pendaftaran, aktivitas, Home Visit kalau ada, lalu Lunas atau Termin 1..N)',
            'tabel_termin'     => 'Tabel semua termin saja (format lama, dipertahankan untuk template yang sudah diedit)',
        ],
    ];

    /** Kolom tanggal yang boleh diisi manual oleh admin (disimpan di class_enrollments.form_manual). */
    public static function manualDateKeys(): array
    {
        $keys = ['dp_pendaftaran_tanggal', 'dp_aktivitas_tanggal', 'dp_home_visit_tanggal', 'termin1_lunas_tanggal'];

        for ($n = 1; $n <= PaymentInstallmentService::TERMIN_MAX; $n++) {
            $keys[] = "termin{$n}_tanggal";
        }

        return $keys;
    }

    /** Aturan validasi untuk isian tanggal manual (dipakai ConvertController). */
    public static function manualRules(string $field = 'form_manual'): array
    {
        $rules = [$field => ['nullable', 'array']];

        foreach (self::manualDateKeys() as $key) {
            $rules["$field.$key"] = ['nullable', 'date'];
        }

        return $rules;
    }

    /**
     * Buang kolom kosong / tidak dikenal dan rapikan tanggal ke Y-m-d sebelum disimpan.
     * Kalau $terminCount diisi, tanggal termin di atas jumlah itu ikut dibuang.
     */
    public static function cleanManual(array $manual, ?int $terminCount = null): array
    {
        $clean = [];

        foreach (self::manualDateKeys() as $key) {
            $raw = $manual[$key] ?? null;

            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }

            if (
                $terminCount !== null
                && preg_match('/^termin(\d+)_tanggal$/', $key, $m)
                && (int) $m[1] > $terminCount
            ) {
                continue;
            }

            try {
                $clean[$key] = Carbon::parse($raw)->toDateString();
            } catch (\Throwable) {
                // tanggal tidak valid: dibuang
            }
        }

        return $clean;
    }

    /**
     * PaymentInstallmentService opsional supaya tempat yang masih memakai
     * `new RegistrationFormService()` tidak error; lewat container otomatis terisi.
     */
    public function __construct(private ?PaymentInstallmentService $installments = null)
    {
    }

    /** Formulir terisi untuk satu siswa (default: enrollment aktif terbaru). */
    public function generate(Student $student, ?ClassEnrollment $enrollment = null): string
    {
        $student->loadMissing('candidateStudent', 'currentLevel.category');

        $enrollment = $enrollment ?? $student->activeEnrollment()->first();

        abort_if(! $enrollment, 404, 'Siswa ini belum punya program/kelas yang bisa dicetak formulirnya.');
        abort_if((int) $enrollment->student_id !== (int) $student->id, 404, 'Enrollment ini bukan milik siswa tersebut.');

        $enrollment->loadMissing([
            'class.schedules',
            'programPackage.program',
            'privatePackage',
            'packagePayments',
        ]);

        // Program gabungan dicetak sebagai satu formulir (satu kelas): selalu dari pendaftaran dengan id terkecil
        $mate = $this->bundleMate($enrollment);

        if ($mate) {
            if ($mate->id < $enrollment->id) {
                [$enrollment, $mate] = [$mate, $enrollment];
            }

            $mate->loadMissing(['class.schedules', 'programPackage.program', 'privatePackage', 'packagePayments']);
        }

        $key = $enrollment->private_package_id ? 'form_private' : 'form_regular';
        $template = PrintTemplate::where('key', $key)->firstOrFail();

        // Tanggal manual admin (disimpan saat konversi) menimpa tanggal otomatis
        $manual = is_array($enrollment->form_manual) ? $enrollment->form_manual : [];
        $values = $this->applyManual($this->valuesFor($student, $enrollment), $manual);

        // Nilai tiap program disimpan terpisah (sebelum digabung) untuk rincian per program di tabel pembayaran
        $programs = [$values];

        if ($mate) {
            $mateManual   = is_array($mate->form_manual) ? $mate->form_manual : [];
            $mateValues   = $this->applyManual($this->valuesFor($student, $mate), $mateManual ?: $manual);
            $programs[]   = $mateValues;
            $values       = $this->mergeBundleValues($values, $mateValues);
        }

        // Tabel pembayaran dibuat setelah tanggal manual (jatuh tempo dari admin) diterapkan
        $isTermin    = $enrollment->payment_scheme === 'Termin';
        $terminCount = $isTermin ? $this->installments()->terminCountFor($enrollment) : 0;

        // Tabel gabungan: Pendaftaran, Aktivitas, lalu Lunas atau Termin 1..N dalam satu tabel
        $values['tabel_pembayaran'] = $this->paymentTable($values, $isTermin, $terminCount, $programs);

        // Format lama (tabel termin terpisah), tetap diisi supaya template yang sudah diedit admin tidak rusak
        $values['tabel_termin'] = $isTermin ? $this->terminTable($values, $terminCount) : '';

        // Tabel pembayaran formulir reguler mengikuti skema siswa (Termin atau Lunas)
        // Template private lama masih memakai tabel DP | LUNAS: samakan dengan tabel formulir reguler
        $content = $enrollment->private_package_id
            ? $this->useCombinedPaymentTable($template->content)
            : $template->content;

        return $this->toPdf($this->render(
            $content,
            $values,
            $enrollment->payment_scheme === 'Termin',
        ));
    }

    /** Pasangan program gabungan (satu kelompok, siswa sama, tanggal daftar sama, aktif). Null kalau bukan tepat satu. */
    public function bundleMate(ClassEnrollment $enrollment): ?ClassEnrollment
    {
        if (! $enrollment->program_package_id || $enrollment->private_package_id) {
            return null;
        }

        if (blank(ProgramPackage::find($enrollment->program_package_id)?->gabungan_kelompok)) {
            return null;
        }

        $mates = ClassEnrollment::query()
            ->where('student_id', $enrollment->student_id)
            ->where('id', '!=', $enrollment->id)
            ->whereIn('program_package_id', app(PaketGabunganService::class)->idSetara($enrollment->program_package_id))
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->whereDate('enrollment_date', $enrollment->enrollment_date)
            ->get();

        return $mates->count() === 1 ? $mates->first() : null;
    }

    /** True untuk pendaftaran kedua dalam program gabungan (tombol formulirnya disembunyikan). */
    public function isBundleSecondary(ClassEnrollment $enrollment): bool
    {
        $mate = $this->bundleMate($enrollment);

        return $mate !== null && $mate->id < $enrollment->id;
    }

    /** Gabungkan nilai formulir dua program: nominal dijumlah, nama dan jadwal digabung. */
    private function mergeBundleValues(array $a, array $b): array
    {
        $money = fn ($v) => (float) preg_replace('/\D/', '', strip_tags((string) $v));
        $date  = fn ($v) => $v !== '' ? Carbon::createFromFormat('d/m/Y', $v) : null;

        foreach (['biaya_pendaftaran', 'biaya_aktivitas', 'biaya_les', 'diskon', 'biaya_home_visit', 'total_pembayaran'] as $k) {
            $a[$k] = $this->rupiah($money($a[$k] ?? '') + $money($b[$k] ?? ''));
        }

        $a['total_pertemuan'] = e((int) strip_tags((string) ($a['total_pertemuan'] ?? 0)) + (int) strip_tags((string) ($b['total_pertemuan'] ?? 0)));

        foreach (['paket'] as $k) {
            $a[$k] = trim(($a[$k] ?? '') . ' + ' . ($b[$k] ?? ''), ' +');
        }

        foreach (['jadwal'] as $k) {
            $a[$k] = trim(($a[$k] ?? '') . '<br>' . ($b[$k] ?? ''), '<br>');
        }

        // Pasangan *_nominal / *_tanggal: nominal dijumlah; tanggal terisi hanya kalau semua komponen yang ada sudah dibayar
        foreach (array_keys($a) as $k) {
            if (! str_ends_with($k, '_nominal')) {
                continue;
            }

            $dateKey = substr($k, 0, -strlen('_nominal')) . '_tanggal';
            $na = $money($a[$k]);
            $nb = $money($b[$k] ?? '');

            if ($na > 0 && $nb > 0) {
                $da = $date($a[$dateKey] ?? '');
                $db = $date($b[$dateKey] ?? '');
                $a[$dateKey] = ($da && $db) ? ($da->gte($db) ? $da : $db)->format('d/m/Y') : '';
            } elseif ($nb > 0) {
                $a[$dateKey] = $b[$dateKey] ?? '';
            }

            if ($na > 0 || $nb > 0) {
                $a[$k] = $this->rupiah($na + $nb);
            }
        }

        return $a;
    }

    /** Nama paket untuk baris skema Lunas (kembali ke "Lunas" kalau paket tidak ditemukan). */
    private function lunasLabel(ClassEnrollment $enrollment): string
    {
        return (string) ($enrollment->programPackage?->package_name
            ?? $enrollment->privatePackage?->package_name
            ?? $enrollment->class?->programPackage?->package_name
            ?? 'Lunas');
    }

    /**
     * Jadwal tagihan satu enrollment (dipakai invoice tagihan), satu entri per komponen:
     * Biaya Pendaftaran, Biaya Aktivitas, lalu Lunas (skema Lunas) atau Termin 1..N (skema Termin).
     *
     * - due       = jatuh tempo yang diinput admin (form_manual, Y-m-d), null kalau tidak diisi
     * - nominal   = nominal komponen (sudah berformat Rp), komponen tanpa nominal dilewati
     * - paid      = true kalau komponen sudah dibayar (ada tanggal bayar tercatat)
     * - paid_date = tanggal bayar (Y-m-d), null kalau belum dibayar
     *
     * @return array<int, array{label:string, due:?string, nominal:string, paid:bool, paid_date:?string}>
     */
    public function billingRows(Student $student, ClassEnrollment $enrollment): array
    {
        $student->loadMissing('candidateStudent', 'currentLevel.category');

        $enrollment->loadMissing([
            'class.schedules',
            'programPackage.program',
            'privatePackage',
            'packagePayments',
        ]);

        // Nilai otomatis (tanpa tanggal manual): tanggal komponen terisi hanya kalau sudah dibayar
        $auto   = $this->valuesFor($student, $enrollment);
        $manual = is_array($enrollment->form_manual) ? $enrollment->form_manual : [];

        $isTermin = $enrollment->payment_scheme === 'Termin';

        $lines = [
            ['Biaya Pendaftaran', 'dp_pendaftaran'],
            ['Biaya Aktivitas', 'dp_aktivitas'],
            [(string) ($auto['dp_home_visit_label'] ?? 'Biaya Home Visit'), 'dp_home_visit'],
        ];

        if ($isTermin) {
            $count = $this->installments()->terminCountFor($enrollment);

            for ($n = 1; $n <= $count; $n++) {
                $lines[] = ['Termin ' . $n, 'termin' . $n];
            }
        } else {
            // Skema Lunas: baris memakai nama paket, bukan kata "Lunas"
            $lines[] = [$this->lunasLabel($enrollment), 'termin1_lunas'];
        }

        $toDate = function ($raw): ?string {
            if ($raw === null || trim((string) $raw) === '') {
                return null;
            }

            try {
                return Carbon::parse($raw)->toDateString();
            } catch (\Throwable) {
                return null;
            }
        };

        $rows = [];

        foreach ($lines as [$label, $prefix]) {
            $nominal = (string) ($auto[$prefix . '_nominal'] ?? '');

            if ($nominal === '') {
                continue;
            }

            // Termin 1 dan "Termin 1 / Lunas" adalah satu isian yang sama
            $dueRaw = $manual[$prefix . '_tanggal'] ?? null;

            if ($dueRaw === null && $prefix === 'termin1') {
                $dueRaw = $manual['termin1_lunas_tanggal'] ?? null;
            }

            // Home Visit dibayar bersama pendaftaran: tanpa jatuh tempo sendiri, ikut tanggal pendaftaran
            if ($dueRaw === null && $prefix === 'dp_home_visit') {
                $dueRaw = $manual['dp_pendaftaran_tanggal'] ?? null;
            }

            $paidRaw  = (string) ($auto[$prefix . '_tanggal'] ?? '');
            $paidDate = null;

            if ($paidRaw !== '') {
                try {
                    $paidDate = Carbon::createFromFormat('d/m/Y', $paidRaw)->toDateString();
                } catch (\Throwable) {
                    $paidDate = null;
                }
            }

            $rows[] = [
                'label'     => $label,
                'due'       => $toDate($dueRaw),
                'nominal'   => $nominal,
                'paid'      => $paidDate !== null,
                'paid_date' => $paidDate,
            ];
        }

        return $rows;
    }

    /**
     * Ganti blok tabel lama formulir private (catatan "Pembayaran Terisi Otomatis" + tabel
     * Keterangan | DP | LUNAS) dengan tabel gabungan {tabel_pembayaran}
     * (Rincian Pembayaran | Jatuh Tempo | Nominal), sama seperti formulir reguler.
     * Kalau template sudah memakai {tabel_pembayaran} atau polanya tidak ditemukan, dibiarkan apa adanya.
     */
    private function useCombinedPaymentTable(string $html): string
    {
        if (str_contains($html, '{tabel_pembayaran}')) {
            return $html;
        }

        $pos = stripos($html, 'Pembayaran Terisi Otomatis');

        if ($pos === false) {
            return $html;
        }

        $before = substr($html, 0, $pos);

        // Awal blok = tag <p>/<div> terdekat sebelum kalimat penanda
        if (preg_match_all('/<(?:p|div)\b/i', $before, $m, PREG_OFFSET_CAPTURE) && $m[0]) {
            $start = end($m[0])[1];
        } else {
            $start = strrpos($before, '<');
        }

        // Akhir blok = </table> pertama setelah header "LUNAS" (tabel DP/LUNAS)
        $lunas = strpos($html, 'LUNAS', $pos);
        $close = $lunas === false ? false : stripos($html, '</table>', $lunas);

        if ($start === false || $close === false) {
            return $html;
        }

        $end = $close + strlen('</table>');

        if (stripos(substr($html, $start, $end - $start), '<table') === false) {
            return $html;
        }

        $replacement = '<p style="margin:0 0 4px;"><em>*Khusus Pembayaran Cicilan Termin wajib di isi tanggalnya dan di tandatangani.</em></p>'
            . '{tabel_pembayaran}';

        return substr($html, 0, $start) . $replacement . substr($html, $end);
    }

    /** Pratinjau dengan data contoh (isi editor yang belum disimpan pun bisa). */
    public function preview(string $content): string
    {
        return $this->toPdf($this->render($content, $this->sampleValues()));
    }

    /* ---------------------------------------------------------- */

    private function installments(): PaymentInstallmentService
    {
        return $this->installments ??= new PaymentInstallmentService();
    }

    /**
     * @param  bool|null  $termin  true = skema Termin, false = skema Lunas, null = tampilkan keduanya (pratinjau editor)
     */
    private function render(string $html, array $values, ?bool $termin = null): string
    {
        // Bagian template khusus skema: <!--JIKA_TERMIN-->...<!--/JIKA_TERMIN--> dan <!--JIKA_LUNAS-->...<!--/JIKA_LUNAS-->
        $html = $this->block($html, 'JIKA_TERMIN', $termin !== false);
        $html = $this->block($html, 'JIKA_LUNAS', $termin !== true);

        $map = [];

        foreach ($values as $key => $value) {
            // Sel kosong diganti &nbsp; supaya tinggi barisnya tidak menyusut di PDF
            $map['{' . $key . '}'] = ($value === '' || $value === null) ? '&nbsp;' : $value;
        }

        // Hanya mengganti penanda yang dikenal. Isi template tidak pernah dijalankan sebagai kode.
        return strtr($html, $map);
    }

    private function block(string $html, string $tag, bool $keep): string
    {
        return preg_replace_callback(
            '/<!--\s*' . $tag . '\s*-->(.*?)<!--\s*\/' . $tag . '\s*-->/s',
            fn ($matches) => $keep ? $matches[1] : '',
            $html
        );
    }

    private function toPdf(string $body): string
    {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page { margin: 1.5cm; }
            body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.35; color: #000; }
            table, td, th, p, li { font-family: "Times New Roman", Times, serif; }
            table { border-collapse: collapse; }
            ol, ul { margin: 0; }
        </style></head><body>' . $body . '</body></html>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    private function valuesFor(Student $student, ClassEnrollment $enrollment): array
    {
        $cs = $student->candidateStudent;
        $package = $enrollment->private_package_id ? $enrollment->privatePackage : $enrollment->programPackage;

        $registrationFee = (float) $enrollment->registration_fee;
        $activityFee = (float) $enrollment->activity_fee;
        // Total biaya les = harga paket (sama dengan yang dipakai total_bill)
        $lesTotal = (float) ($this->installments()->packageTotal($enrollment) ?? 0);

        // Paket private: kalau service belum menghitung total, pakai harga paket langsung
        if ($lesTotal <= 0 && $package) {
            $lesTotal = (float) ($package->price ?? 0);
        }

        $discount = (float) $enrollment->discount;

        // Biaya Home Visit (kelas private Home Visit): bagian dari tagihan paket, Rp50.000 per pertemuan
        $homeVisitFee      = (float) ($this->installments()->componentsDue($enrollment)['home_visit'] ?? 0);
        $homeVisitMeetings = $homeVisitFee > 0 ? $this->installments()->homeVisitMeetingsFor($enrollment) : 0;

        $firstSession = $this->firstSessionFor($enrollment);

        $values = [
            'logo'                => $this->logoTag(),
            'tanggal_pendaftaran' => e($enrollment->enrollment_date?->format('d/m/Y')),
            'nominal_pendaftaran' => $this->rupiah((float) Setting::get('registration_fee', 0)),
            'nominal_aktivitas'   => $this->rupiah((float) Setting::get('activity_fee', 0)),

            'nama_orang_tua'    => e($cs?->parent_name),
            'alamat'            => e($cs?->address),
            'telepon_orang_tua' => e($cs?->parent_phone),
            'sosial_media'      => e($cs?->source),

            'nama_siswa'    => e($student->name),
            'tanggal_lahir' => e($cs?->birth_date?->format('d/m/Y')),
            'usia'          => $student->age ? e($student->age . ' tahun') : '',
            'alergi'        => e($cs?->allergy),
            'sekolah'       => e($cs?->school),

            'level'  => e($this->levelLabel($student)),
            'paket'  => e($package?->package_name),
            'jadwal' => implode('<br>', array_map('e', $this->scheduleLines($enrollment))),

            'total_pertemuan'   => e($package?->total_meetings),
            'pertemuan_pertama' => $firstSession ? e(Carbon::parse($firstSession->session_date)->format('d/m/Y')) : '',
            // Expired paket private = pertemuan pertama + 1 bulan kalender (EnrollmentExpiryService)
            'expired_date'      => ($firstSession && $enrollment->private_package_id)
                ? e(app(EnrollmentExpiryService::class)
                    ->packageExpiry($enrollment, Carbon::parse($firstSession->session_date))
                    ?->format('d/m/Y'))
                : '',
            'materi'            => $enrollment->private_package_id && filled($enrollment->requested_material)
                ? nl2br(e(trim($enrollment->requested_material)))
                : '',

            'biaya_pendaftaran' => $this->rupiah($registrationFee),
            'biaya_aktivitas'   => $this->rupiah($activityFee),
            'biaya_les'         => $this->rupiah($lesTotal),
            'diskon'            => $this->rupiah($discount),
            'biaya_home_visit'  => $this->rupiah($homeVisitFee),
            'total_pembayaran'  => $this->rupiah(max($lesTotal + $registrationFee + $activityFee + $homeVisitFee - $discount, 0)),
        ];

        // Pembayaran dipetakan ke kolom berdasarkan tahapnya
        $slots = [];

        foreach ($enrollment->packagePayments->sortBy('id') as $payment) {
            $stage = (string) $payment->payment_stage;

            $slot = match (true) {
                $stage === 'DP'                                   => 'dp',
                in_array($stage, ['Lunas', 'Pelunasan'], true)    => 'lunas',
                (bool) preg_match('/^Termin (\d+)$/', $stage, $m) => 'termin' . $m[1],
                default                                           => null,
            };

            if ($slot && ! isset($slots[$slot])) {
                $slots[$slot] = $payment;
            }

            if (in_array($slot, ['dp', 'lunas'], true) && ! isset($slots['dp_lunas'])) {
                $slots['dp_lunas'] = $payment;
            }
        }

        $terminSlots = array_map(fn (int $n) => 'termin' . $n, range(1, PaymentInstallmentService::TERMIN_MAX));

        foreach (array_merge(['dp', 'lunas', 'dp_lunas'], $terminSlots) as $slot) {
            $payment = $slots[$slot] ?? null;

            $values[$slot . '_nominal'] = $payment ? $this->rupiah((float) $payment->amount_paid) : '';
            $values[$slot . '_tanggal'] = $payment?->payment_date?->format('d/m/Y') ?? '';
        }

        // Tabel pembayaran formulir reguler, satu kolom per komponen:
        //   Pendaftaran | Aktivitas | Termin 1 / Lunas | Termin 2 | Termin 3
        // Nominal komponen langsung diisi (termin: sisa biaya les dibagi 3). Tanggal diisi dari
        // pembayaran yang benar-benar tercatat, jadi bisa berbeda per kolom (mis. aktivitas dibayar
        // bersama Termin 1). Tanggal dikosongkan sampai komponennya lunas, diisi tangan di formulir.
        $ordered = $enrollment->packagePayments->sortBy('id')->values();
        $first   = $ordered->get(0);
        $due     = $this->installments()->componentsDue($enrollment);
        $fmt     = fn ($date) => $date?->format('d/m/Y') ?? '';

        $previous = 0.0;
        $regPaid  = 0.0;
        $actPaid  = 0.0;
        $regDate  = null;
        $actDate  = null;
        $hvPaid   = 0.0;
        $hvDate   = null;
        $lesByStage = [];

        foreach ($ordered as $payment) {
            $amount = (float) $payment->amount_paid;
            $parts  = $this->installments()->paymentComponents($enrollment, $previous, $amount);

            $regPaid += $parts['pendaftaran'];
            $actPaid += $parts['aktivitas'];
            $hvPaid  += (float) ($parts['home_visit'] ?? 0);

            if (($parts['home_visit'] ?? 0) > 0) {
                $hvDate = $payment->payment_date;
            }

            if ($parts['pendaftaran'] > 0) {
                $regDate = $payment->payment_date;
            }

            if ($parts['aktivitas'] > 0) {
                $actDate = $payment->payment_date;
            }

            $lesByStage[$payment->payment_stage] = ['amount' => $parts['les'], 'date' => $payment->payment_date];
            $previous += $amount;
        }

        $values['dp_awal_tanggal']        = $fmt($first?->payment_date);
        $values['dp_pendaftaran_nominal'] = $due['pendaftaran'] > 0 ? $this->rupiah($due['pendaftaran']) : '';
        $values['dp_pendaftaran_tanggal'] = ($due['pendaftaran'] > 0 && $regPaid + 0.005 >= $due['pendaftaran']) ? $fmt($regDate) : '';
        $values['dp_aktivitas_nominal']   = $due['aktivitas'] > 0 ? $this->rupiah($due['aktivitas']) : '';
        $values['dp_aktivitas_tanggal']   = ($due['aktivitas'] > 0 && $actPaid + 0.005 >= $due['aktivitas']) ? $fmt($actDate) : '';

        $hvDue = (float) ($due['home_visit'] ?? 0);

        $values['dp_home_visit_nominal']  = $hvDue > 0 ? $this->rupiah($hvDue) : '';
        $values['dp_home_visit_tanggal']  = ($hvDue > 0 && $hvPaid + 0.005 >= $hvDue) ? $fmt($hvDate) : '';
        $values['dp_home_visit_label']    = 'Biaya Home Visit' . ($homeVisitMeetings > 0 ? ' (' . $homeVisitMeetings . ' pertemuan)' : '');

        $values['termin1_lunas_nominal'] = '';
        $values['termin1_lunas_tanggal'] = '';

        if ($first) {
            $dp = (float) $first->amount_paid;

            if ($first->payment_stage === 'Lunas') {
                // Dibayar sekaligus: biaya les masuk kolom Lunas
                $les = $lesByStage['Lunas'] ?? null;

                if ($les && $les['amount'] > 0) {
                    $values['termin1_lunas_nominal'] = $this->rupiah($les['amount']);
                    $values['termin1_lunas_tanggal'] = $fmt($les['date']);
                }
            } elseif ($enrollment->payment_scheme === 'Termin') {
                // Termin 1..N: nominal sesuai kesepakatan (sisa biaya les dibagi sesuai jumlah termin); yang sudah
                // dibayar memakai nominal sebenarnya. Aktivitas yang belum lunas ada di kolom Aktivitas, bukan di Termin 1.
                $shares = $this->installments()->terminLesShares($enrollment, $dp)['shares'];

                foreach (range(1, count($shares)) as $n) {
                    $paid   = $lesByStage['Termin ' . $n] ?? null;
                    $amount = $paid ? $paid['amount'] : ($shares[$n - 1] ?? 0);
                    $text   = $amount > 0 ? $this->rupiah($amount) : '';
                    $date   = $paid ? $fmt($paid['date']) : '';

                    $values['termin' . $n . '_nominal'] = $text;
                    $values['termin' . $n . '_tanggal'] = $date;

                    if ($n === 1) {
                        $values['termin1_lunas_nominal'] = $text;
                        $values['termin1_lunas_tanggal'] = $date;
                    }
                }
            } else {
                // Skema Lunas dengan DP: pelunasan membayar sisa (aktivitas + biaya les)
                $paid   = $lesByStage['Pelunasan'] ?? null;
                $amount = $paid
                    ? $paid['amount']
                    : $this->installments()->terminLesShares($enrollment, $dp)['les_remaining'];

                if ($amount > 0) {
                    $values['termin1_lunas_nominal'] = $this->rupiah($amount);
                    $values['termin1_lunas_tanggal'] = $paid ? $fmt($paid['date']) : '';
                }
            }
        }

        // Belum ada pembayaran sama sekali (mis. program kedua dari pendaftaran gabungan dengan DP kecil):
        // nominal diambil dari rencana tagihan supaya jumlah gabungan di formulir tetap lengkap
        if (! $first && ! $enrollment->private_package_id) {
            if ($enrollment->payment_scheme === 'Termin') {
                $shares = $this->installments()->terminLesShares($enrollment, 0.0)['shares'];

                foreach (range(1, count($shares)) as $n) {
                    $text = ($shares[$n - 1] ?? 0) > 0 ? $this->rupiah($shares[$n - 1]) : '';

                    $values['termin' . $n . '_nominal'] = $text;

                    if ($n === 1) {
                        $values['termin1_lunas_nominal'] = $text;
                    }
                }
            } else {
                $les = max($lesTotal - $discount, 0);

                $values['termin1_lunas_nominal'] = $les > 0 ? $this->rupiah($les) : '';
            }
        }

        // Formulir private (kolom DP / Lunas): nominal terisi otomatis dari tagihan,
        // tanggal tetap kosong sampai benar-benar dibayar.
        if ($enrollment->private_package_id) {
            $total  = max($lesTotal + $registrationFee + $activityFee + $homeVisitFee - $discount, 0);
            $dpPaid = (float) ($slots['dp']->amount_paid ?? 0);

            if (! isset($slots['lunas'])) {
                $remaining = $total - $dpPaid;

                $values['lunas_nominal'] = $remaining > 0 ? $this->rupiah($remaining) : '';
                $values['lunas_tanggal'] = '';
            }
        }

        return $values;
    }

    /**
     * Pertemuan pertama siswa ini: pertemuan reguler pertama kelas pada/setelah tanggal pendaftaran
     * (siswa yang masuk di tengah kelas dihitung dari pertemuan berikutnya). Jatuh ke pertemuan
     * pertama kelas kalau tidak ada yang lebih baru.
     */
    private function firstSessionFor(ClassEnrollment $enrollment): ?ClassSession
    {
        if (! $enrollment->class_id) {
            return null;
        }

        $base = ClassSession::where('class_id', $enrollment->class_id)->where('kind', 'Regular');

        return (clone $base)
            ->whereDate('session_date', '>=', $enrollment->enrollment_date?->toDateString() ?? now()->toDateString())
            ->orderBy('session_date')
            ->first()
            ?? $base->orderBy('session_date')->first();
    }

    private function sampleValues(): array
    {
        $values = [];

        foreach (self::PLACEHOLDERS as $group) {
            foreach ($group as $key => $label) {
                $values[$key] = '[' . e($label) . ']';
            }
        }

        $values['logo'] = $this->logoTag();

        // Contoh tabel termin (3 baris) supaya tata letaknya terlihat di pratinjau editor
        $sample = [];

        foreach (range(1, 3) as $n) {
            $sample["termin{$n}_tanggal"] = '[Tanggal]';
            $sample["termin{$n}_nominal"] = '[Nominal]';
        }

        $values['tabel_termin'] = $this->terminTable($sample, 3);

        $sample['dp_home_visit_label'] = 'Biaya Home Visit';

        foreach (['dp_pendaftaran', 'dp_aktivitas', 'dp_home_visit', 'termin1_lunas'] as $prefix) {
            $sample[$prefix . '_tanggal'] = '[Tanggal]';
            $sample[$prefix . '_nominal'] = '[Nominal]';
        }

        $values['tabel_pembayaran'] = $this->paymentTable($sample, true, 3);

        return $values;
    }

    private function logoTag(): string
    {
        $path = public_path('assets/img/logo.png');

        if (! is_file($path)) {
            return '';
        }

        return '<img src="data:image/png;base64,' . base64_encode(file_get_contents($path)) . '" style="width:90px;">';
    }

    private function rupiah(float $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }

    /**
     * Tabel pembayaran gabungan (satu tabel): Rincian Pembayaran | Jatuh Tempo | Nominal.
     * Baris: Biaya Pendaftaran, Biaya Aktivitas, lalu "Lunas" (skema Lunas) atau Termin 1..N (skema Termin,
     * sebanyak $terminCount). Tanggal = jatuh tempo yang diinput admin saat konversi (form_manual);
     * kalau tidak diisi, tetap memakai tanggal otomatis seperti sebelumnya.
     *
     * Program gabungan ($programs berisi nilai tiap program, minimal 2): pendaftaran dan aktivitas tetap satu baris
     * (hanya dikenakan sekali). Skema Lunas: satu baris per program (nama paket + nominalnya sendiri).
     * Skema Termin: tiap baris Termin n menampilkan total kedua program, dengan rincian nominal per program di bawahnya.
     *
     * Nilai di $values sudah berformat (rupiah / d/m/Y), jadi aman dimasukkan ke HTML.
     *
     * @param  array<int, array<string, mixed>>  $programs
     */
    private function paymentTable(array $values, bool $termin, int $terminCount, array $programs = []): string
    {
        // Tiap baris: [nama, tanggal, nominal]. Program gabungan sudah dijumlahkan di $values.
        $lines = [];

        $push = function (string $name, string $prefix, bool $zero = false) use (&$lines, $values) {
            $tanggal = (string) ($values[$prefix . '_tanggal'] ?? '');
            $nominal = (string) ($values[$prefix . '_nominal'] ?? '');

            // Tidak ada tagihan (mis. siswa lama tanpa biaya pendaftaran): tampil Rp0 dan "-"
            if ($zero && $nominal === '') {
                [$tanggal, $nominal] = ['-', $this->rupiah(0)];
            }

            $lines[] = [$name, $tanggal, $nominal];
        };

        $push('Biaya Pendaftaran', 'dp_pendaftaran', true);
        $push('Biaya Aktivitas', 'dp_aktivitas', true);

        // Baris Biaya Home Visit hanya muncul kalau kelas private ini Home Visit
        if (($values['dp_home_visit_nominal'] ?? '') !== '') {
            $push((string) ($values['dp_home_visit_label'] ?? 'Biaya Home Visit'), 'dp_home_visit');
        }

        if ($termin) {
            for ($n = 1; $n <= $terminCount; $n++) {
                $push('Termin ' . $n, 'termin' . $n);
            }
        } else {
            // Skema Lunas: baris memakai nama paket (program gabungan: "A + B"), bukan kata "Lunas"
            $push((($values['paket'] ?? '') !== '' ? $values['paket'] : 'Lunas'), 'termin1_lunas');
        }

        // Baris dipadatkan kalau terlalu banyak supaya formulir tidak meluber ke halaman berikutnya
        $height = count($lines) <= 6 ? 22 : 18;

        $base  = 'border:1px solid #000;padding:2px 6px;vertical-align:middle;text-align:center;';
        $head  = $base . 'background:#e6e6e6;font-weight:bold;font-size:12pt;';
        $cell  = $base . 'height:' . $height . 'px;';
        $label = $cell . 'text-align:left;font-weight:bold;';

        $rows = '';

        foreach ($lines as [$name, $tanggal, $nominal]) {
            $rows .= '<tr>'
                . '<td style="' . $label . '">' . $name . '</td>'
                . '<td style="' . $cell . '">' . ($tanggal === '' ? '&nbsp;' : $tanggal) . '</td>'
                . '<td style="' . $cell . '">' . ($nominal === '' ? '&nbsp;' : $nominal) . '</td>'
                . '</tr>';
        }

        return '<table style="width:100%;border-collapse:collapse;margin-bottom:8px;">'
            . '<tr>'
            . '<th style="' . $head . 'width:34%;text-align:left;">Rincian Pembayaran</th>'
            . '<th style="' . $head . 'width:33%;">Jatuh Tempo</th>'
            . '<th style="' . $head . 'width:33%;">Nominal</th>'
            . '</tr>' . $rows . '</table>';
    }

    /**
     * Tabel termin untuk formulir: satu baris per termin (Termin | Tanggal | Nominal).
     * Gaya & lebar kolom (20% / 40% / 40%) disamakan dengan tabel DP (Pendaftaran | Aktivitas)
     * di PrintTemplateSeeder, jadi garis kolom kedua tabel lurus. Tinggi baris mengecil kalau
     * terminnya banyak supaya formulir tidak meluber ke halaman berikutnya.
     * Nilai di $values sudah berformat (rupiah / d/m/Y), jadi aman dimasukkan ke HTML.
     */
    private function terminTable(array $values, int $count): string
    {
        $height = $count <= 4 ? 40 : 30;

        $base  = 'border:1px solid #000;padding:4px 6px;vertical-align:middle;text-align:center;';
        $head  = $base . 'background:#e6e6e6;font-weight:bold;font-size:12pt;';
        $cell  = $base . 'height:' . $height . 'px;';
        $label = $cell . 'text-align:left;font-weight:bold;';

        $rows = '';

        for ($n = 1; $n <= $count; $n++) {
            $nominal = $values["termin{$n}_nominal"] ?? '';
            $tanggal = $values["termin{$n}_tanggal"] ?? '';

            $rows .= '<tr>'
                . '<td style="' . $label . '">Termin ' . $n . '</td>'
                . '<td style="' . $cell . '">' . ($tanggal === '' ? '&nbsp;' : $tanggal) . '</td>'
                . '<td style="' . $cell . '">' . ($nominal === '' ? '&nbsp;' : $nominal) . '</td>'
                . '</tr>';
        }

        return '<table style="width:100%;border-collapse:collapse;margin-bottom:8px;">'
            . '<tr>'
            . '<th style="' . $head . 'width:20%;text-align:left;">Termin</th>'
            . '<th style="' . $head . 'width:40%;">Tanggal</th>'
            . '<th style="' . $head . 'width:40%;">Nominal</th>'
            . '</tr>' . $rows . '</table>';
    }

    /** Timpa tanggal otomatis dengan tanggal manual; yang tidak diisi tetap otomatis. */
    private function applyManual(array $values, array $manual): array
    {
        foreach (self::manualDateKeys() as $key) {
            $raw = $manual[$key] ?? null;

            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }

            try {
                $values[$key] = Carbon::parse($raw)->format('d/m/Y');
            } catch (\Throwable) {
                // tanggal tidak valid: abaikan
            }
        }

        // Home Visit dibayar bersama pendaftaran: kalau tanggalnya belum diisi, ikut tanggal pendaftaran
        if (
            ($values['dp_home_visit_nominal'] ?? '') !== ''
            && ($values['dp_home_visit_tanggal'] ?? '') === ''
            && filled($manual['dp_pendaftaran_tanggal'] ?? null)
        ) {
            $values['dp_home_visit_tanggal'] = $values['dp_pendaftaran_tanggal'];
        }

        // Kolom "Termin 1 / Lunas" dan "Termin 1" adalah satu isian yang sama
        if (filled($manual['termin1_lunas_tanggal'] ?? null)) {
            $values['termin1_tanggal'] = $values['termin1_lunas_tanggal'];
        } elseif (filled($manual['termin1_tanggal'] ?? null)) {
            $values['termin1_lunas_tanggal'] = $values['termin1_tanggal'];
        }

        return $values;
    }

    private function levelLabel(Student $student): ?string
    {
        if (! $student->currentLevel) {
            return null;
        }

        $category = $student->currentLevel->category?->category_name;

        return $category
            ? "{$category} — {$student->currentLevel->level_name}"
            : $student->currentLevel->level_name;
    }

    private function scheduleLines(ClassEnrollment $enrollment): array
    {
        $schedules = $enrollment->class?->schedules;

        if (! $schedules || $schedules->isEmpty()) {
            return [];
        }

        return $schedules
            ->map(fn ($s) => substr($s->day, 0, 3) . ' ' . substr($s->start_time, 0, 5) . '–' . substr($s->end_time, 0, 5))
            ->values()
            ->all();
    }
}