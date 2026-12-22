<?php

namespace App\Services;

use DateTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Import / export data siswa (satu baris = satu enrollment).
 *
 *  - template() : file kosong + dropdown + sheet Referensi (diambil dari database)
 *  - export()   : data siswa saat ini dengan format kolom yang sama (bisa diimpor ulang)
 *  - process()  : periksa (commit=false) atau simpan (commit=true) file hasil unggahan
 *
 * Aturan inti:
 *  - Status enrollment untuk data BARU hanya 2: Waiting Class (belum dapat kelas) dan Completed (riwayat).
 *    Hasil Export bisa berisi Active (sudah punya kelas) / Cancelled: boleh dibiarkan apa adanya pada enrollment
 *    yang sudah ada (statusnya tidak diubah), tetapi tidak bisa dipakai untuk enrollment baru.
 *  - class_id selalu NULL (impor tidak membuat kelas / jadwal).
 *  - Nama program / paket / level harus sama dengan data sistem. Tidak ada yang dibuat otomatis.
 *  - UPSERT: username jadi kunci siswa. Username sudah ada = data siswa DIPERBARUI; belum ada = siswa BARU dibuat.
 *  - Enrollment dikenali dari siswa + paket + enrollment_date: sudah ada = DIPERBARUI, belum ada = DITAMBAHKAN.
 *  - Sel yang dikosongkan di file TIDAK menimpa data lama; hanya sel yang terisi yang mengubah database.
 *  - Baris yang isinya sama persis dengan database dihitung "tidak berubah", jadi file yang sama aman diunggah ulang.
 *  - class_id enrollment yang sudah ada tidak pernah diubah oleh impor.
 *  - Jatuh tempo (pendaftaran, aktivitas, Termin 1..6 / pelunasan) disimpan ke class_enrollments.form_manual,
 *    kunci yang sama dengan yang diisi admin saat konversi, jadi muncul di formulir dan invoice.
 *    Saat memperbarui, kunci lain di form_manual dibiarkan (digabung, tidak ditimpa).
 *  - Program gabungan: ditentukan oleh program_packages.gabungan_kelompok (data paket), BUKAN kolom Excel.
 *    Dua enrollment siswa yang sama, paket sekelompok, enrollment_date sama, status Waiting Class otomatis
 *    digabung di formulir dan invoice (RegistrationFormService::bundleMate). Impor hanya memberi peringatan
 *    bila pasangan seperti itu tidak akan tergabung.
 */
class StudentImportExportService
{
    private const STUDENT_LEVEL_ID = 5;   // levels.id_level = 'Student'
    private const SHEET_DATA       = 'Data Siswa';
    private const SHEET_REF        = 'Referensi';
    private const SHEET_HELP       = 'Petunjuk';
    private const MAX_ROWS         = 2000;
    private const MAX_ERRORS_SHOWN = 100;
    private const BATCH_USERS      = 25;    // jumlah siswa per transaksi saat menyimpan
    /** Password awal siswa baru bila kolom password kosong dan IMPORT_DEFAULT_PASSWORD tidak diatur. GANTI sesuai kebutuhan. */
    private const DEFAULT_PASSWORD = 'Haoyou123';

    private const STATUS_SISWA      = ['Active', 'Inactive', 'Graduated'];
    private const JENIS_PROGRAM     = ['Reguler', 'Private'];
    private const STATUS_ENROLLMENT = ['Waiting Class', 'Completed'];
    /**
     * Status yang hanya muncul di hasil Export (enrollment sudah punya kelas / dibatalkan lewat sistem).
     * Boleh dipertahankan di file, tetapi HANYA untuk enrollment yang di database memang sudah berstatus itu.
     * Tidak bisa dipakai untuk membuat enrollment baru, dan status-nya tidak diubah oleh impor.
     */
    private const STATUS_LOCKED     = ['Active', 'Cancelled'];
    private const PAYMENT_SCHEME    = ['Lunas', 'Termin'];
    private const GENDER            = ['Male', 'Female'];

    /** key => [header, wajib?, lebar kolom] — URUTAN = urutan kolom di Excel. */
    private const COLUMNS = [
        'nama'                 => ['nama*', true, 28],
        'username'             => ['username*', true, 26],
        'password'             => ['password', false, 16],
        'join_date'            => ['join_date*', true, 13],
        'status_siswa'         => ['status_siswa', false, 14],
        'level_saat_ini'       => ['level_saat_ini', false, 26],
        'jenis_program'        => ['jenis_program*', true, 15],
        'program'              => ['program', false, 18],
        'program_paket'        => ['program_paket*', true, 46],
        'enrollment_date'      => ['enrollment_date*', true, 16],
        'last_class_date'      => ['last_class_date', false, 16],
        'status_enrollment'    => ['status_enrollment*', true, 18],
        'payment_scheme'       => ['payment_scheme', false, 14],
        'termin_count'         => ['termin_count', false, 13],
        'registration_fee'     => ['registration_fee', false, 16],
        'activity_fee'         => ['activity_fee', false, 13],
        'discount'             => ['discount', false, 11],
        'points'               => ['points', false, 9],
        'catatan'              => ['catatan', false, 32],
        'gender'               => ['gender', false, 10],
        'birth_date'           => ['birth_date', false, 13],
        'phone'                => ['phone', false, 16],
        'parent_name'          => ['parent_name', false, 20],
        'parent_phone'         => ['parent_phone', false, 16],
        'address'              => ['address', false, 28],
        'school'               => ['school', false, 20],
        'jatuh_tempo_pendaftaran' => ['jatuh_tempo_pendaftaran', false, 24],
        'jatuh_tempo_aktivitas'   => ['jatuh_tempo_aktivitas', false, 22],
        'jatuh_tempo_termin_1'    => ['jatuh_tempo_termin_1', false, 21],
        'jatuh_tempo_termin_2'    => ['jatuh_tempo_termin_2', false, 21],
        'jatuh_tempo_termin_3'    => ['jatuh_tempo_termin_3', false, 21],
        'jatuh_tempo_termin_4'    => ['jatuh_tempo_termin_4', false, 21],
        'jatuh_tempo_termin_5'    => ['jatuh_tempo_termin_5', false, 21],
        'jatuh_tempo_termin_6'    => ['jatuh_tempo_termin_6', false, 21],
    ];

    /**
     * Kolom jatuh tempo => kunci di class_enrollments.form_manual (urutan = prioritas baca).
     * Termin 1 juga dipakai sebagai jatuh tempo Lunas / Pelunasan (sama seperti InvoiceService::billingPlan).
     */
    private const DUE_KEYS = [
        'jatuh_tempo_pendaftaran' => ['dp_pendaftaran_tanggal'],
        'jatuh_tempo_aktivitas'   => ['dp_aktivitas_tanggal'],
        'jatuh_tempo_termin_1'    => ['termin1_lunas_tanggal', 'termin1_tanggal'],
        'jatuh_tempo_termin_2'    => ['termin2_tanggal'],
        'jatuh_tempo_termin_3'    => ['termin3_tanggal'],
        'jatuh_tempo_termin_4'    => ['termin4_tanggal'],
        'jatuh_tempo_termin_5'    => ['termin5_tanggal'],
        'jatuh_tempo_termin_6'    => ['termin6_tanggal'],
    ];

    private const DATE_KEYS  = [
        'join_date', 'enrollment_date', 'last_class_date', 'birth_date',
        'jatuh_tempo_pendaftaran', 'jatuh_tempo_aktivitas', 'jatuh_tempo_termin_1', 'jatuh_tempo_termin_2',
        'jatuh_tempo_termin_3', 'jatuh_tempo_termin_4', 'jatuh_tempo_termin_5', 'jatuh_tempo_termin_6',
    ];

    /** Batas tahun tanggal: umum 2000-2099, khusus birth_date mulai 1900 (siswa dewasa lahir sebelum 2000). */
    private const DATE_MIN_YEAR   = 2000;
    private const BIRTH_MIN_YEAR  = 1900;
    private const SERIAL_MIN      = 36526;   // 2000-01-01
    private const SERIAL_MIN_BIRTH = 1;      // 1900-01-01
    private const SERIAL_MAX      = 73050;   // 2099-12-31

    private const TEXT_KEYS  = ['username', 'password', 'phone', 'parent_phone'];
    private const MONEY_KEYS = ['registration_fee', 'activity_fee', 'discount'];

    /* ====================================================================
     *  TEMPLATE
     * ==================================================================== */

    /** Buat template kosong, kembalikan path file sementara (.xlsx). */
    public function template(): string
    {
        return $this->build([]);
    }

    /* ====================================================================
     *  EXPORT
     * ==================================================================== */

    /** @param array{status?:?string} $filters */
    public function export(array $filters = []): string
    {
        $q = DB::table('class_enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('candidate_students as c', 'c.id', '=', 's.candidate_student_id')
            ->leftJoin('program_packages as pp', 'pp.id', '=', 'e.program_package_id')
            ->leftJoin('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->leftJoin('private_packages as pv', 'pv.id', '=', 'e.private_package_id')
            ->leftJoin('program_levels as l', 'l.id', '=', 's.current_level_id')
            ->leftJoin('program_categories as lc', 'lc.id', '=', 'l.category_id')
            ->leftJoin('programs as lp', 'lp.id', '=', 'l.program_id')
            ->whereNull('e.deleted_at')
            ->orderBy('s.id')->orderBy('e.enrollment_date')->orderBy('e.id')
            ->select([
                's.name', 'u.username', 's.join_date', 's.status as student_status', 's.points',
                'l.level_name', 'lc.category_name', 'lp.program_name as level_program',
                'e.private_package_id', 'e.enrollment_date', 'e.last_class_date',
                'e.status as enrollment_status', 'e.payment_scheme', 'e.termin_count',
                'e.registration_fee', 'e.activity_fee', 'e.discount', 'e.notes', 'e.form_manual',
                'pr.program_name', 'pp.package_name as reg_package', 'pv.package_name as priv_package',
                'c.gender', 'c.birth_date', 'c.phone', 'c.parent_name', 'c.parent_phone', 'c.address', 'c.school',
            ]);

        $status = $filters['status'] ?? null;
        if ($status && in_array($status, self::STATUS_SISWA, true)) {
            $q->where('s.status', $status);
        }

        $rows = [];
        foreach ($q->get() as $r) {
            $isPrivate = ! empty($r->private_package_id);
            $level = $r->level_name
                ? ($r->category_name ? $r->category_name . ' - ' . $r->level_name : $r->level_name)
                : null;

            $fm = is_array($r->form_manual) ? $r->form_manual : (json_decode((string) $r->form_manual, true) ?: []);

            $row = [
                'nama'                 => $r->name,
                'username'             => $r->username,
                'password'             => null, // tidak pernah diekspor
                'join_date'            => $r->join_date,
                'status_siswa'         => $r->student_status,
                'level_saat_ini'       => $level,
                'jenis_program'        => $isPrivate ? 'Private' : 'Reguler',
                'program'              => $isPrivate ? $r->level_program : $r->program_name,
                'program_paket'        => $isPrivate ? $r->priv_package : $r->reg_package,
                'enrollment_date'      => $r->enrollment_date,
                'last_class_date'      => $r->last_class_date,
                'status_enrollment'    => $r->enrollment_status,
                'payment_scheme'       => $r->payment_scheme,
                'termin_count'         => $r->payment_scheme === 'Termin' ? $r->termin_count : null,
                'registration_fee'     => (float) $r->registration_fee ?: null,
                'activity_fee'         => (float) $r->activity_fee ?: null,
                'discount'             => (float) $r->discount ?: null,
                'points'               => $r->points ?: null,
                'catatan'              => $r->notes,
                'gender'               => $r->gender,
                'birth_date'           => $r->birth_date,
                'phone'                => $r->phone,
                'parent_name'          => $r->parent_name,
                'parent_phone'         => $r->parent_phone,
                'address'              => $r->address,
                'school'               => $r->school,
            ];
            foreach (self::DUE_KEYS as $k => $targets) {
                $row[$k] = $this->dueFrom($fm, $targets);
            }
            $rows[] = $row;
        }

        return $this->build($rows, true);
    }

    /* ====================================================================
     *  PROSES IMPOR
     * ==================================================================== */

    /**
     * @return array{total:int,new_enrollments:int,new_students:int,updated_enrollments:int,updated_students:int,skipped:int,error_count:int,errors:array,warnings:array,fatal:?string}
     */
    public function process(string $path, bool $commit): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::connection()->disableQueryLog();

        $report = [
            'total' => 0, 'new_enrollments' => 0, 'new_students' => 0,
            'updated_enrollments' => 0, 'updated_students' => 0,
            'skipped' => 0, 'error_count' => 0, 'errors' => [], 'warnings' => [], 'fatal' => null,
        ];

        /* ---------- 1. baca file ---------- */
        $book = null;
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([self::SHEET_DATA]);
            if (method_exists($reader, 'setReadEmptyCells')) {
                $reader->setReadEmptyCells(false);
            }

            // Lewati kolom cek_baris (ribuan rumus panjang) supaya baca file jauh lebih cepat & hemat memori.
            // Kolom itu memang tidak dipakai saat impor.
            $checkCol = $this->findCheckColumn($path);
            $reader->setReadFilter($this->skipColumnFilter($checkCol));

            $book  = $reader->load($path);
            $sheet = $book->getSheetByName(self::SHEET_DATA);

            if (! $sheet) {
                $report['fatal'] = "Sheet '" . self::SHEET_DATA . "' tidak ditemukan. Gunakan template dari tombol Template.";

                return $report;
            }

            $highestRow = $sheet->getHighestDataRow();
            if ($highestRow < 2) {
                $report['fatal'] = 'Sheet Data Siswa masih kosong.';

                return $report;
            }

            $highestColIndex = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 60);
            $highestCol      = Coordinate::stringFromColumnIndex($highestColIndex);
            $headerRow       = $sheet->rangeToArray("A1:{$highestCol}1", null, false, false, false)[0] ?? [];

            /* ---------- 2. petakan header ---------- */
            $map = []; // key => huruf kolom Excel (cek_baris diabaikan)
            foreach ($headerRow as $i => $h) {
                $key = $this->headerKey($h);
                if ($key !== null && ! isset($map[$key])) {
                    $map[$key] = Coordinate::stringFromColumnIndex($i + 1);
                }
            }
            $missing = [];
            foreach (self::COLUMNS as $key => [$header, $required]) {
                if ($required && ! isset($map[$key])) {
                    $missing[] = $header;
                }
            }
            if ($missing) {
                $report['fatal'] = 'Kolom wajib tidak ditemukan: ' . implode(', ', $missing)
                    . '. Jangan mengubah / menghapus header; unduh ulang template.';

                return $report;
            }

            /* ---------- 3. kumpulkan baris tidak kosong ---------- */
            $items = [];
            $allKeys = array_keys(self::COLUMNS);
            for ($r = 2; $r <= $highestRow; $r++) {
                $row = [];
                $any = false;
                foreach ($allKeys as $key) {
                    $rawVal = null;
                    if (isset($map[$key])) {
                        $coord = $map[$key] . $r;
                        if ($sheet->cellExists($coord)) {
                            $rawVal = $sheet->getCell($coord)->getValue();
                        }
                    }
                    $v = $this->cleanCell($rawVal, $key);
                    $row[$key] = $v;
                    $any = $any || $v !== null;
                }
                if (! $any) {
                    continue;
                }
                $items[] = ['line' => $r, 'd' => $row];
                if (count($items) > self::MAX_ROWS) {
                    $report['fatal'] = 'Maksimal ' . self::MAX_ROWS . ' baris per file. Pecah menjadi beberapa file.';

                    return $report;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Impor siswa: file tidak terbaca', ['error' => $e->getMessage()]);
            $report['fatal'] = 'File tidak bisa dibaca. Pastikan file berformat .xlsx dan berasal dari template.';

            return $report;
        } finally {
            if ($book instanceof Spreadsheet) {
                $book->disconnectWorksheets();
            }
            unset($book, $sheet);
        }

        $report['total'] = count($items);
        if ($report['total'] === 0) {
            $report['fatal'] = 'Tidak ada baris data pada sheet Data Siswa.';

            return $report;
        }

        /* ---------- 4. data referensi & data yang sudah ada ---------- */
        $ref = $this->loadRefs();

        $usernames = [];
        $hasWaiting = [];
        foreach ($items as $it) {
            $u = $this->username($it['d']['username']);
            if ($u === '') {
                continue;
            }
            $usernames[$u] = true;
            if (in_array($this->norm($it['d']['status_enrollment']), ['waiting class', 'active'], true)) {
                $hasWaiting[$u] = true;
            }
        }

        $users = [];       // username => {id, name, level_id}
        foreach (array_chunk(array_keys($usernames), 500) as $chunk) {
            foreach (DB::table('users')->whereIn('username', $chunk)->get(['id', 'username', 'name', 'level_id']) as $u) {
                $users[mb_strtolower($u->username)] = $u;
            }
        }
        $studentRows   = [];   // user_id => baris students
        $studentOfUser = [];   // user_id => student_id
        $candidateRows = [];   // candidate_student_id => baris candidate_students
        $knownEnroll   = [];   // "studentId|tipe|paketId|tanggal" => baris class_enrollments
        if ($users) {
            $userIds = collect($users)->pluck('id')->all();
            foreach (array_chunk($userIds, 500) as $chunk) {
                $rows = DB::table('students')->whereIn('user_id', $chunk)->get([
                    'id', 'user_id', 'candidate_student_id', 'current_level_id', 'name',
                    'points', 'join_date', 'status',
                ]);
                foreach ($rows as $st) {
                    $studentRows[$st->user_id]   = $st;
                    $studentOfUser[$st->user_id] = $st->id;
                }
            }
            $candIds = collect($studentRows)->pluck('candidate_student_id')->filter()->unique()->values()->all();
            foreach (array_chunk($candIds, 500) as $chunk) {
                $rows = DB::table('candidate_students')->whereIn('id', $chunk)->get([
                    'id', 'name', 'gender', 'birth_date', 'phone', 'parent_name', 'parent_phone', 'address', 'school',
                ]);
                foreach ($rows as $c) {
                    $candidateRows[$c->id] = $c;
                }
            }
            if ($studentOfUser) {
                foreach (array_chunk(array_values($studentOfUser), 500) as $chunk) {
                    $q = DB::table('class_enrollments')->whereNull('deleted_at')->whereIn('student_id', $chunk)
                        ->orderBy('id')
                        ->get([
                            'id', 'student_id', 'class_id', 'program_package_id', 'private_package_id', 'enrollment_date',
                            'last_class_date', 'registration_fee', 'activity_fee', 'discount', 'notes',
                            'payment_scheme', 'termin_count', 'status', 'form_manual',
                        ]);
                    foreach ($q as $e) {
                        $k = $this->enrollKey($e->student_id, $e->private_package_id ? 'P' : 'R',
                            $e->private_package_id ?: $e->program_package_id, substr((string) $e->enrollment_date, 0, 10));
                        $knownEnroll[$k] ??= $e;
                    }
                }
            }
        }

        $defaultPassword = (string) (config('app.import_default_password') ?: self::DEFAULT_PASSWORD);

        /* ---------- 5. validasi tiap baris ---------- */
        $valid        = [];
        $seenInFile   = [];   // kunci enrollment yang sudah muncul di file ini
        $createdUsers = [];   // username yang akan dibuat (siswa baru) dari baris valid sebelumnya
        $plannedStudent = []; // username yang data siswanya sudah direncanakan (baris pertama per siswa yang dipakai)

        foreach ($items as $it) {
            $line = $it['line'];
            $d    = $it['d'];
            $uname = $this->username($d['username']);

            $fail = function (string $msg) use (&$report, $line, $d) {
                $report['error_count']++;
                if (count($report['errors']) < self::MAX_ERRORS_SHOWN) {
                    $report['errors'][] = ['row' => $line, 'username' => $d['username'] ?? '', 'message' => $msg];
                }
            };

            // (a) kolom wajib
            $blank = [];
            foreach (self::COLUMNS as $key => [$header, $required]) {
                if ($required && ($d[$key] === null || $d[$key] === '')) {
                    $blank[] = $header;
                }
            }
            if ($blank) {
                $fail('Kolom wajib kosong: ' . implode(', ', $blank) . '.');
                continue;
            }

            // (b) username
            if (! preg_match('/^[a-z0-9._-]{3,100}$/', $uname)) {
                $fail("username '{$d['username']}' tidak valid (3-100 karakter: huruf, angka, titik, garis bawah, strip; tanpa spasi).");
                continue;
            }
            $existingUser = $users[$uname] ?? null;
            if ($existingUser && (int) $existingUser->level_id !== self::STUDENT_LEVEL_ID) {
                $fail("username '{$uname}' sudah dipakai akun non-siswa. Ganti username.");
                continue;
            }

            // (c) jenis program
            $jenis = $this->pick($d['jenis_program'], self::JENIS_PROGRAM);
            if (! $jenis) {
                $fail("jenis_program '{$d['jenis_program']}' tidak valid. Pilih Reguler atau Private.");
                continue;
            }

            // (d) program
            $programId = null;
            if ($d['program'] !== null) {
                $programId = $ref['programs'][$this->norm($d['program'])] ?? null;
                if (! $programId) {
                    $fail("program '{$d['program']}' tidak ada di sistem. Pilih dari dropdown.");
                    continue;
                }
            } elseif ($jenis === 'Reguler') {
                $fail('Jenis Reguler: kolom program wajib diisi.');
                continue;
            }

            // (e) paket
            if ($jenis === 'Reguler') {
                $pkgId = $ref['reg'][$programId][$this->norm($d['program_paket'])] ?? null;
                if (! $pkgId) {
                    $fail("program_paket '{$d['program_paket']}' tidak ditemukan di program '{$d['program']}'. Pilih dari dropdown.");
                    continue;
                }
                $type = 'R';
            } else {
                $pkgId = $ref['priv'][$this->norm($d['program_paket'])] ?? null;
                if (! $pkgId) {
                    $fail("program_paket '{$d['program_paket']}' bukan paket Private di sistem. Pilih dari dropdown.");
                    continue;
                }
                $type = 'P';
            }

            // (f) tanggal
            $dates = [];
            $bad = null;
            foreach (self::DATE_KEYS as $k) {
                if ($d[$k] === null) {
                    $dates[$k] = null;
                    continue;
                }
                $dt = $this->parseDate($d[$k], $this->minYearFor($k));
                if (! $dt) {
                    $bad = "{$k} '{$d[$k]}' bukan tanggal yang valid (gunakan DD-MM-YYYY, contoh 15-03-2026).";
                    break;
                }
                $dates[$k] = $dt;
            }
            if ($bad) {
                $fail($bad);
                continue;
            }
            if ($dates['last_class_date'] && $dates['last_class_date'] < $dates['enrollment_date']) {
                $fail('last_class_date tidak boleh lebih awal dari enrollment_date.');
                continue;
            }

            // (g) baris kembar di dalam file → dilewati (bukan error). Yang sudah ada di database = diperbarui.
            $studentId = $existingUser ? ($studentOfUser[$existingUser->id] ?? null) : null;
            $keyFile = "{$uname}|{$type}|{$pkgId}|{$dates['enrollment_date']}";
            $existingEnroll = $studentId
                ? ($knownEnroll[$this->enrollKey($studentId, $type, $pkgId, $dates['enrollment_date'])] ?? null)
                : null;
            if (isset($seenInFile[$keyFile])) {
                $report['skipped']++;
                continue;
            }

            // (h) status enrollment & status siswa
            $stEnroll = $this->pick($d['status_enrollment'], array_merge(self::STATUS_ENROLLMENT, self::STATUS_LOCKED));
            if (! $stEnroll) {
                $fail("status_enrollment '{$d['status_enrollment']}' tidak valid. Pilih Waiting Class atau Completed.");
                continue;
            }
            if (in_array($stEnroll, self::STATUS_LOCKED, true)) {
                // Active / Cancelled: hanya mempertahankan enrollment yang sudah ada dengan status yang sama.
                if (! $existingEnroll || $existingEnroll->status !== $stEnroll) {
                    $fail("status_enrollment '{$stEnroll}' hanya untuk enrollment yang SUDAH ada dengan status itu (hasil Export). "
                        . 'Untuk enrollment baru pilih Waiting Class (belum punya kelas) atau Completed (riwayat).');
                    continue;
                }
            } elseif ($stEnroll === 'Waiting Class' && $existingEnroll && ! empty($existingEnroll->class_id)) {
                $fail('Enrollment ini sudah punya kelas, jadi tidak bisa dikembalikan ke Waiting Class lewat impor. '
                    . 'Biarkan Active, atau pilih Completed bila sudah selesai.');
                continue;
            }
            $stStudent = null;
            if ($d['status_siswa'] !== null) {
                $stStudent = $this->pick($d['status_siswa'], self::STATUS_SISWA);
                if (! $stStudent) {
                    $fail("status_siswa '{$d['status_siswa']}' tidak valid. Pilih Active, Inactive atau Graduated.");
                    continue;
                }
            }
            $isRunning       = in_array($stEnroll, ['Waiting Class', 'Active'], true);   // masih berjalan
            $waitingAnywhere = $isRunning || isset($hasWaiting[$uname]);
            if ($stEnroll === 'Waiting Class') {
                if ($dates['last_class_date']) {
                    $fail('Waiting Class: last_class_date harus dikosongkan.');
                    continue;
                }
            } elseif ($stEnroll === 'Completed' && ! $dates['last_class_date']) {
                $fail('Completed: last_class_date wajib diisi.');
                continue;
            }
            if ($stStudent !== null) {
                if ($waitingAnywhere && $stStudent !== 'Active') {
                    $fail('Siswa ini punya enrollment yang masih berjalan (Waiting Class / Active), jadi status_siswa harus Active.');
                    continue;
                }
                if (! $waitingAnywhere && $stStudent === 'Active') {
                    $fail('Tidak ada enrollment yang berjalan pada siswa ini, status_siswa harus Inactive atau Graduated.');
                    continue;
                }
            }

            // (i) level saat ini
            $levelId = null;
            if ($d['level_saat_ini'] !== null) {
                if (! $programId) {
                    $fail('level_saat_ini butuh kolom program.');
                    continue;
                }
                $lv = $ref['levels'][$this->norm($d['level_saat_ini'])] ?? null;
                if (! $lv || (int) $lv['program_id'] !== (int) $programId) {
                    $fail("level_saat_ini '{$d['level_saat_ini']}' tidak ditemukan di program '{$d['program']}'. Pilih dari dropdown (format Kategori - Level).");
                    continue;
                }
                $levelId = $lv['id'];
            }

            // (j) pembayaran
            $scheme = null;   // kosong = tidak mengubah (enrollment baru: Lunas)
            if ($d['payment_scheme'] !== null) {
                $scheme = $this->pick($d['payment_scheme'], self::PAYMENT_SCHEME);
                if (! $scheme) {
                    $fail("payment_scheme '{$d['payment_scheme']}' tidak valid. Pilih Lunas atau Termin.");
                    continue;
                }
            }
            $termin = null;   // kosong = tidak mengubah (enrollment baru: 3)
            if ($d['termin_count'] !== null) {
                if (! ctype_digit($d['termin_count']) || (int) $d['termin_count'] < 2 || (int) $d['termin_count'] > 12) {
                    $fail('termin_count harus bilangan bulat 2-12.');
                    continue;
                }
                $termin = (int) $d['termin_count'];
            }
            $money = [];
            $bad = null;
            foreach (self::MONEY_KEYS as $k) {
                $val = $this->parseMoney($d[$k]);
                if ($val === false) {
                    $bad = "{$k} '{$d[$k]}' harus berupa angka (tanpa Rp / titik).";
                    break;
                }
                $money[$k] = $d[$k] === null ? null : $val;   // kosong = tidak mengubah (enrollment baru: 0)
            }
            if ($bad) {
                $fail($bad);
                continue;
            }
            $points = null;   // kosong = tidak mengubah (siswa baru: 0)
            if ($d['points'] !== null) {
                if (! ctype_digit($d['points'])) {
                    $fail('points harus bilangan bulat >= 0.');
                    continue;
                }
                $points = (int) $d['points'];
            }

            // (k) data diri (calon siswa). Siswa yang belum punya data diri: gender, birth_date, phone harus lengkap.
            $studentRow   = $existingUser ? ($studentRows[$existingUser->id] ?? null) : null;
            $candidateRow = ($studentRow && $studentRow->candidate_student_id)
                ? ($candidateRows[$studentRow->candidate_student_id] ?? null) : null;
            $diri = array_filter([$d['gender'], $d['birth_date'], $d['phone']], fn ($v) => $v !== null);
            $gender = null;
            if ($diri && ! $candidateRow && count($diri) < 3) {
                $fail('Data Diri: gender, birth_date, phone harus diisi semua (atau kosongkan ketiganya).');
                continue;
            }
            if ($d['gender'] !== null) {
                $gender = $this->pick($d['gender'], self::GENDER);
                if (! $gender) {
                    $fail("gender '{$d['gender']}' tidak valid. Pilih Male atau Female.");
                    continue;
                }
            }

            // (l) akun baru / ganti password akun lama (hanya bila kolom password diisi)
            $isNewUser    = ! $existingUser && ! isset($createdUsers[$uname]);
            $isNewStudent = ! $studentId && ! isset($createdUsers[$uname]);
            $password = null;
            if ($isNewUser) {
                $password = $d['password'] ?? $defaultPassword;
                if ($password === '' || $password === null) {
                    $fail('password kosong dan password default tidak tersedia. Isi kolom password.');
                    continue;
                }
                if (mb_strlen($password) < 6) {
                    $fail('password minimal 6 karakter.');
                    continue;
                }
            } elseif ($existingUser && $d['password'] !== null) {
                if (mb_strlen($d['password']) < 6) {
                    $fail('password minimal 6 karakter.');
                    continue;
                }
                $password = $d['password'];
            }
            $passwordChange = ! $isNewUser && $password !== null;

            // jatuh tempo → form_manual (dibaca formulir dan invoice)
            if ($scheme === 'Lunas') {
                $extra = array_filter(array_map(fn ($n) => $dates["jatuh_tempo_termin_{$n}"], range(2, 6)));
                if ($extra) {
                    $fail("jatuh_tempo_termin_2 s/d 6 hanya untuk skema Termin. Skema Lunas cukup isi jatuh_tempo_termin_1 (jatuh tempo pelunasan).");
                    continue;
                }
            }
            $dueNew = [];
            foreach (self::DUE_KEYS as $k => $targets) {
                if ($dates[$k] !== null) {
                    foreach ($targets as $t) {
                        $dueNew[$t] = $dates[$k];
                    }
                }
            }

            /* ---- rencana simpan: baru / diperbarui / tidak berubah ---- */
            $firstOfStudent = ! isset($plannedStudent[$uname]);
            $plannedStudent[$uname] = true;
            $notNull = fn ($x) => $x !== null;

            $studentChanges = $candidateChanges = $userChanges = [];
            $candidateCreate = false;
            if ($firstOfStudent && $studentRow) {
                $studentChanges = $this->changes($studentRow, array_filter([
                    'name'                 => $d['nama'],
                    'current_level_id'     => $levelId,
                    'points'               => $points,
                    'join_date'            => $dates['join_date'],
                    'status'               => $stStudent,
                ], $notNull));

                if ($candidateRow) {
                    $candidateChanges = $this->changes($candidateRow, array_filter([
                        'name'         => $d['nama'],
                        'gender'       => $gender,
                        'birth_date'   => $dates['birth_date'],
                        'phone'        => $d['phone'],
                        'parent_name'  => $d['parent_name'],
                        'parent_phone' => $d['parent_phone'],
                        'address'      => $d['address'],
                        'school'       => $d['school'],
                    ], $notNull));
                } elseif ($gender) {
                    $candidateCreate = true;
                }
            }
            if ($firstOfStudent && $existingUser) {
                $userChanges = $this->changes($existingUser, ['name' => $d['nama']]);
            }
            $studentTouched = $studentChanges || $candidateChanges || $candidateCreate || $userChanges;

            $enrollChanges = [];
            if ($existingEnroll) {
                $enrollNew = array_filter([
                    'registration_fee' => $money['registration_fee'],
                    'activity_fee'     => $money['activity_fee'],
                    'discount'         => $money['discount'],
                    'notes'            => $d['catatan'],
                    'payment_scheme'   => $scheme,
                    'termin_count'     => $termin,
                    'status'           => $stEnroll,
                ], $notNull);
                $enrollNew['last_class_date'] = $dates['last_class_date']; // kosong di sini memang bermakna (Waiting Class)
                $enrollChanges = $this->changes($existingEnroll, $enrollNew);

                if ($dueNew) {
                    $cur = is_array($existingEnroll->form_manual)
                        ? $existingEnroll->form_manual
                        : (json_decode((string) $existingEnroll->form_manual, true) ?: []);
                    $cur    = is_array($cur) ? $cur : [];
                    $merged = array_merge($cur, $dueNew);
                    if ($merged != $cur) {
                        $enrollChanges['form_manual'] = json_encode($merged, JSON_UNESCAPED_UNICODE);
                    }
                }
            }

            $seenInFile[$keyFile] = true;

            // tidak ada yang berbeda dari database → dilewati
            if (! $isNewStudent && ! $studentTouched && ! $passwordChange && $existingEnroll && ! $enrollChanges) {
                $report['skipped']++;
                continue;
            }

            /* ---- baris lolos ---- */
            $createdUsers[$uname] = true;
            $cnt = ['ns' => 0, 'us' => 0, 'ne' => 0, 'ue' => 0]; // dipakai bila penyimpanan baris ini gagal
            if ($isNewStudent) {
                $report['new_students']++;
                $cnt['ns'] = 1;
            } elseif ($studentTouched || $passwordChange) {
                $report['updated_students']++;
                $cnt['us'] = 1;
            }
            if (! $existingEnroll) {
                $report['new_enrollments']++;
                $cnt['ne'] = 1;
            } elseif ($enrollChanges) {
                $report['updated_enrollments']++;
                $cnt['ue'] = 1;
            }

            $valid[] = [
                'line' => $line, 'cnt' => $cnt,
                'uname' => $uname, 'd' => $d, 'dates' => $dates, 'type' => $type, 'pkg' => $pkgId,
                'program_id' => $programId, 'level_id' => $levelId, 'gender' => $gender,
                'st_enroll' => $stEnroll,
                'st_student' => $stStudent ?? ($waitingAnywhere ? 'Active' : 'Inactive'),
                'scheme' => $scheme ?? 'Lunas', 'termin' => $termin ?? 3,
                'money' => array_map(fn ($m) => $m ?? 0.0, $money), 'points' => $points ?? 0,
                'password' => $password, 'new_user' => $isNewUser,
                'student_id' => $studentId, 'candidate_id' => $candidateRow->id ?? null,
                'student_changes' => $studentChanges, 'candidate_changes' => $candidateChanges,
                'candidate_create' => $candidateCreate, 'user_changes' => $userChanges,
                'enroll_id' => $existingEnroll->id ?? null, 'enroll_changes' => $enrollChanges,
                'due_new' => $dueNew,
            ];
        }

        /* ---------- 5b. peringatan program gabungan (tidak menolak baris) ---------- */
        $byGroup = [];
        foreach ($valid as $v) {
            $g = $v['type'] === 'R' ? ($ref['group'][$v['pkg']] ?? null) : null;
            if ($g) {
                $byGroup[$v['uname'] . '|' . $g][] = $v;
            }
        }
        foreach ($byGroup as $k => $list) {
            if (count($list) < 2) {
                continue;
            }
            $sameDate   = count(array_unique(array_map(fn ($x) => $x['dates']['enrollment_date'], $list))) === 1;
            $allWaiting = count(array_filter($list, fn ($x) => $x['st_enroll'] === 'Waiting Class')) === count($list);
            if (count($list) === 2 && $sameDate && $allWaiting) {
                // Pasangan valid. Cek kebiasaan sistem (ConvertController::storeBundle): biaya pendaftaran/aktivitas
                // hanya di program pertama, skema/termin sama, jatuh tempo sama di kedua pendaftaran.
                [$a, $b] = $list;
                $un = explode('|', $k, 2)[0];
                $warn = function (string $msg) use (&$report, $un) {
                    if (count($report['warnings']) < self::MAX_ERRORS_SHOWN) {
                        $report['warnings'][] = "Siswa '{$un}' (program gabungan): {$msg}";
                    }
                };
                if (($a['money']['registration_fee'] > 0 && $b['money']['registration_fee'] > 0)
                    || ($a['money']['activity_fee'] > 0 && $b['money']['activity_fee'] > 0)) {
                    $warn('biaya pendaftaran / aktivitas terisi di kedua baris, tagihan akan dobel. Isi di baris pertama saja.');
                }
                if ($a['scheme'] !== $b['scheme'] || ($a['scheme'] === 'Termin' && $a['termin'] !== $b['termin'])) {
                    $warn('payment_scheme / termin_count kedua baris harus sama.');
                }
                if ($a['due_new'] != $b['due_new']) {
                    $warn('kolom jatuh_tempo_* kedua baris sebaiknya sama (di sistem kedua program memakai tanggal yang sama).');
                }
                continue;
            }
            if (count($report['warnings']) < self::MAX_ERRORS_SHOWN) {
                [$un, $grp] = explode('|', $k, 2);
                $report['warnings'][] = "Siswa '{$un}': {$grp} muncul di " . count($list)
                    . ' baris tetapi tidak akan digabung di formulir/invoice. Agar digabung harus tepat 2 baris dengan enrollment_date sama dan status Waiting Class.';
            }
        }

        // Peringatan (program gabungan) tidak ditampilkan; laporan hanya memuat baris yang benar-benar gagal.
        $report['warnings'] = [];

        /* ---------- 6. simpan ---------- */
        if ($commit && $valid) {
            $this->saveInBatches($valid, $users, $studentOfUser, $report);
        }

        return $report;
    }

    /**
     * Simpan per kelompok kecil (satu transaksi per kelompok), bukan satu transaksi raksasa.
     * - Kelompok yang sudah tersimpan TIDAK dibatalkan bila kelompok berikutnya gagal / proses terhenti.
     * - Bila satu kelompok gagal, dicoba ulang per siswa supaya hanya siswa bermasalah yang ditolak.
     * - Semua baris satu username selalu masuk kelompok yang sama (persist() butuh itu).
     * - Aman diunggah ulang: baris yang sudah masuk dihitung "tidak berubah".
     */
    private function saveInBatches(array $valid, array $users, array $studentOfUser, array &$report): void
    {
        $byUser = [];
        foreach ($valid as $v) {
            $byUser[$v['uname']][] = $v;
        }

        $saved = 0;
        foreach (array_chunk($byUser, self::BATCH_USERS, true) as $group) {
            @set_time_limit(120); // reset penghitung waktu PHP untuk tiap kelompok

            $batch = [];
            foreach ($group as $rows) {
                foreach ($rows as $r) {
                    $batch[] = $r;
                }
            }

            try {
                DB::transaction(fn () => $this->persist($batch, $users, $studentOfUser));
                $saved += count($batch);
                continue;
            } catch (\Throwable $e) {
                Log::warning('Impor siswa: kelompok gagal, dicoba per siswa', ['error' => $e->getMessage()]);
            }

            foreach ($group as $uname => $rows) {
                try {
                    DB::transaction(fn () => $this->persist($rows, $users, $studentOfUser));
                    $saved += count($rows);
                } catch (\Throwable $e) {
                    Log::error('Impor siswa: siswa gagal disimpan', [
                        'username' => $uname,
                        'error'    => $e->getMessage(),
                        'location' => $e->getFile() . ':' . $e->getLine(),
                    ]);
                    foreach ($rows as $r) {
                        $report['new_students']        -= $r['cnt']['ns'];
                        $report['updated_students']    -= $r['cnt']['us'];
                        $report['new_enrollments']     -= $r['cnt']['ne'];
                        $report['updated_enrollments'] -= $r['cnt']['ue'];
                        $report['error_count']++;
                        if (count($report['errors']) < self::MAX_ERRORS_SHOWN) {
                            $report['errors'][] = [
                                'row'      => $r['line'],
                                'username' => $uname,
                                'message'  => 'Gagal disimpan ke database: ' . mb_substr($e->getMessage(), 0, 160),
                            ];
                        }
                    }
                }
            }
        }

        if ($saved === 0) {
            $report['fatal'] = 'Tidak ada data yang berhasil disimpan; periksa log aplikasi.';
        }
    }

    /** Cari huruf kolom "cek_baris" di header (baris 1) tanpa memuat seluruh file. Null bila tidak ada. */
    private function findCheckColumn(string $path): ?string
    {
        $book = null;
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([self::SHEET_DATA]);
            if (method_exists($reader, 'setReadEmptyCells')) {
                $reader->setReadEmptyCells(false);
            }
            $reader->setReadFilter(new class implements IReadFilter {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    if ($row !== 1) {
                        return false;
                    }
                    $len = strlen($columnAddress);

                    return ! ($len > 2 || ($len === 2 && strcmp($columnAddress, 'BH') > 0));
                }
            });
            $book  = $reader->load($path);
            $sheet = $book->getSheetByName(self::SHEET_DATA);
            if (! $sheet) {
                return null;
            }

            $highest = Coordinate::columnIndexFromString($sheet->getHighestDataColumn(1));
            for ($i = 1; $i <= min($highest, 60); $i++) {
                $letter = Coordinate::stringFromColumnIndex($i);
                $val    = $sheet->getCell($letter . '1')->getValue();
                if (is_string($val) && mb_strtolower(trim($val)) === 'cek_baris') {
                    return $letter;
                }
            }

            return null;
        } catch (\Throwable $e) {
            return null; // gagal mendeteksi -> baca penuh seperti biasa
        } finally {
            if ($book instanceof Spreadsheet) {
                $book->disconnectWorksheets();
            }
        }
    }

    /** Filter baca: batasi area aman (maks 5000 baris, maks kolom BH) dan lewati kolom cek_baris di baris data. */
    private function skipColumnFilter(?string $skipLetter): IReadFilter
    {
        return new class($skipLetter) implements IReadFilter {
            private ?string $skip;

            public function __construct(?string $skip)
            {
                $this->skip = $skip;
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                if ($row > 5000) {
                    return false;
                }
                $len = strlen($columnAddress);
                if ($len > 2 || ($len === 2 && strcmp($columnAddress, 'BH') > 0)) {
                    return false;
                }

                return $row === 1 || $this->skip === null || $columnAddress !== $this->skip;
            }
        };
    }

    /** Hash password dengan cache per request + bcrypt cost 10 (4x lebih cepat dari 12, tetap aman). */
    private array $hashCache = [];

    private function hashPassword(string $plain): string
    {
        return $this->hashCache[$plain] ??= Hash::make($plain, ['rounds' => 10]);
    }

    /**
     * @param array<int,array> $valid
     * @param array<string,object> $users
     * @param array<int,int> $studentOfUser
     */
    private function persist(array $valid, array $users, array $studentOfUser): void
    {
        $now = now();
        $studentIds = []; // username => student_id (yang dibuat / dipakai selama impor ini)
        $newEnrollments = [];

        foreach ($valid as $v) {
            $u = $v['uname'];
            $d = $v['d'];

            // Data siswa diproses sekali per siswa (dari baris pertama yang lolos)
            if (! isset($studentIds[$u])) {
                $userId = isset($users[$u]) ? $users[$u]->id : null;
                $sid = $v['student_id'];

                if (! $sid) {
                    /* ---- siswa baru ---- */
                    if (! $userId) {
                        $userId = DB::table('users')->insertGetId([
                            'level_id'   => self::STUDENT_LEVEL_ID,
                            'username'   => $u,
                            'name'       => $d['nama'],
                            'password'   => $this->hashPassword((string) $v['password']),
                            'status'     => 'Active',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    $candidateId = $v['gender'] ? $this->insertCandidate($v, $now) : null;

                    $sid = DB::table('students')->insertGetId([
                        'candidate_student_id' => $candidateId,
                        'user_id'              => $userId,
                        'current_level_id'     => $v['level_id'],
                        'name'                 => $d['nama'],
                        'points'               => $v['points'],
                        'join_date'            => $v['dates']['join_date'],
                        'status'               => $v['st_student'],
                        'created_at'           => $now,
                        'updated_at'           => $now,
                    ]);
                } else {
                    /* ---- siswa sudah ada: perbarui yang berubah ---- */
                    if ($v['student_changes']) {
                        DB::table('students')->where('id', $sid)->update($v['student_changes'] + ['updated_at' => $now]);
                    }
                    if ($v['candidate_changes']) {
                        DB::table('candidate_students')->where('id', $v['candidate_id'])
                            ->update($v['candidate_changes'] + ['updated_at' => $now]);
                    } elseif ($v['candidate_create']) {
                        $candidateId = $this->insertCandidate($v, $now);
                        DB::table('students')->where('id', $sid)
                            ->update(['candidate_student_id' => $candidateId, 'updated_at' => $now]);
                    }
                }

                // akun login lama: nama ikut berubah; password hanya bila kolom password diisi
                $changePassword = $v['password'] !== null && ! $v['new_user'];
                if ($userId && ($v['user_changes'] || $changePassword)) {
                    $upd = $v['user_changes'];
                    if ($changePassword) {
                        $upd['password'] = $this->hashPassword((string) $v['password']);
                    }
                    DB::table('users')->where('id', $userId)->update($upd + ['updated_at' => $now]);
                }

                $studentIds[$u] = $sid;
            }

            if ($v['enroll_id']) {
                // enrollment sudah ada: perbarui yang berubah (class_id tidak disentuh)
                if ($v['enroll_changes']) {
                    DB::table('class_enrollments')->where('id', $v['enroll_id'])
                        ->update($v['enroll_changes'] + ['updated_at' => $now]);
                }
                continue;
            }

            $newEnrollments[] = [
                'student_id'            => $studentIds[$u],
                'class_id'              => null,
                'program_package_id'    => $v['type'] === 'R' ? $v['pkg'] : null,
                'private_package_id'    => $v['type'] === 'P' ? $v['pkg'] : null,
                'enrollment_date'       => $v['dates']['enrollment_date'],
                'last_class_date'       => $v['dates']['last_class_date'],
                'registration_fee'      => $v['money']['registration_fee'],
                'activity_fee'          => $v['money']['activity_fee'],
                'discount'              => $v['money']['discount'],
                'notes'                 => $d['catatan'],
                'payment_scheme'        => $v['scheme'],
                'termin_count'          => $v['termin'],
                'is_additional_program' => 0,
                'form_manual'           => $v['due_new'] ? json_encode($v['due_new'], JSON_UNESCAPED_UNICODE) : null,
                'status'                => $v['st_enroll'],
                'created_at'            => $now,
                'updated_at'            => $now,
            ];
        }

        if ($newEnrollments) {
            foreach (array_chunk($newEnrollments, 500) as $chunk) {
                DB::table('class_enrollments')->insert($chunk);
            }
        }
    }

    /** Buat baris candidate_students (data diri) dari satu baris impor; kembalikan id-nya. */
    private function insertCandidate(array $v, $now): int
    {
        $d = $v['d'];

        return DB::table('candidate_students')->insertGetId([
            'name'                => $d['nama'],
            'gender'              => $v['gender'],
            'birth_date'          => $v['dates']['birth_date'],
            'phone'               => $d['phone'],
            'parent_name'         => $d['parent_name'],
            'parent_phone'        => $d['parent_phone'],
            'address'             => $d['address'],
            'school'              => $d['school'],
            'program_id'          => $v['type'] === 'R' ? $v['program_id'] : null,
            'private_package_id'  => $v['type'] === 'P' ? $v['pkg'] : null,
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);
    }

    /** Tanggal pertama yang valid dari form_manual (urutan kunci = prioritas), format Y-m-d; kosong => null. */
    private function dueFrom($fm, array $keys): ?string
    {
        if (! is_array($fm)) {
            return null;
        }
        foreach ($keys as $k) {
            $raw = $fm[$k] ?? null;
            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }
            try {
                return Carbon::parse($raw)->toDateString();
            } catch (\Throwable) {
                // tanggal tidak valid: abaikan
            }
        }

        return null;
    }

    /** Kolom pada $new yang nilainya berbeda dari baris $current (hanya yang berubah). */
    private function changes(object $current, array $new): array
    {
        $numeric = ['points', 'termin_count', 'current_level_id', 'registration_fee', 'activity_fee', 'discount'];
        $out = [];
        foreach ($new as $k => $v) {
            $cur = $current->{$k} ?? null;
            if (in_array($k, $numeric, true) && $cur !== null && $v !== null) {
                if (abs((float) $cur - (float) $v) < 0.005) {
                    continue;
                }
            } else {
                $a = (is_string($cur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $cur)) ? substr($cur, 0, 10) : (string) $cur;
                if ($a === (string) $v) {
                    continue;
                }
            }
            $out[$k] = $v;
        }

        return $out;
    }

    /* ====================================================================
     *  PEMBUAT WORKBOOK (template & export)
     * ==================================================================== */

    /** @param array<int,array<string,mixed>> $rows */
    private function build(array $rows, bool $forExport = false): string
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $ref = $this->referenceLists($forExport);

        $book = new Spreadsheet();
        $base = false;
        $path = null;
        try {
            $help = $book->getActiveSheet();
            $help->setTitle(self::SHEET_HELP);
            $data = $book->createSheet();
            $data->setTitle(self::SHEET_DATA);
            $refSheet = $book->createSheet();
            $refSheet->setTitle(self::SHEET_REF);

            $this->fillHelp($help);
            $this->fillRef($book, $refSheet, $ref);
            $this->fillData($data, $rows, $ref);

            $book->setActiveSheetIndexByName(self::SHEET_DATA);

            $tmpDir = storage_path('app/temp');
            if (! is_dir($tmpDir)) {
                @mkdir($tmpDir, 0775, true);
            }
            if (! is_dir($tmpDir) || ! is_writable($tmpDir)) {
                $tmpDir = sys_get_temp_dir();
            }

            $base = tempnam($tmpDir, 'siswa_');
            if ($base === false) {
                throw new \RuntimeException('Gagal membuat file sementara di ' . $tmpDir);
            }
            $path = $base . '.xlsx';

            // Jangan pra-hitung 1000+ formula cek_baris di PHP (bisa timeout / OOM / Calculation\Exception);
            // biarkan Excel / Google Sheets menghitung otomatis saat file dibuka.
            $writer = new Xlsx($book);
            $writer->setPreCalculateFormulas(false);
            $writer->save($path);
            @unlink($base);

            return $path;
        } catch (\Throwable $e) {
            if (is_string($base) && file_exists($base)) {
                @unlink($base);
            }
            if (is_string($path) && file_exists($path)) {
                @unlink($path);
            }
            throw $e;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function fillHelp(Worksheet $ws): void
    {
        $lines = [
            ['TEMPLATE IMPOR DATA SISWA - HAOYOU EDUCATOR', 'title'],
            ['', null],
            ['CARA PENGISIAN', 'h'],
            ["1. Isi sheet 'Data Siswa'. Satu baris = satu enrollment (satu program yang diikuti siswa).", null],
            ['2. Siswa yang ikut lebih dari satu program: buat beberapa baris dengan username yang SAMA. Akun dibuat satu kali saja.', null],
            ['3. Kolom berheader MERAH (*) wajib diisi. Kolom biru opsional.', null],
            ['4. Kolom bertanda dropdown WAJIB dipilih dari daftar (jenis_program, program, program_paket, level_saat_ini, status, payment_scheme, gender). Isi tidak boleh diketik bebas.', null],
            ['5. program_paket berisi semua paket. Jenis Reguler: pilih paket Reguler milik program yang dipilih (kolom program wajib diisi). Jenis Private: pilih paket Private. Paket yang tidak cocok ditolak saat impor.', null],
            ['6. level_saat_ini berformat "Kategori - Level" (contoh: Hudie - 1B, HSK Class - HSK 1). Kolom program wajib terisi bila level diisi.', null],
            ['7. Tanggal ditulis DD-MM-YYYY (contoh 15-03-2026). Isian yang bukan tanggal ditolak Excel, dan bila ditempel (paste) sel menjadi merah + cek_baris menolak. Kolom phone / parent_phone berformat teks agar angka 0 di depan tidak hilang.', null],
            ["8. Perhatikan kolom 'cek_baris' (sebelah kolom nama, ikut terkunci saat scroll): semua baris harus 'OK' sebelum diunggah. Isinya memeriksa kolom wajib, isi dropdown / Referensi, format tanggal, angka, dan aturan status. Kolom ini hanya pembantu dan tidak dibaca saat impor. Sel tanggal yang salah format diberi warna merah.", null],
            ['', null],
            ['ATURAN STATUS ENROLLMENT (kolom status_enrollment WAJIB diisi)', 'h'],
            ['Data BARU hanya punya 2 pilihan: Waiting Class (belum dapat kelas) atau Completed (riwayat).', null],
            ['Siswa MASIH BERJALAN, belum punya kelas  ->  status_enrollment = Waiting Class, last_class_date dikosongkan, status_siswa = Active.', null],
            ['Siswa SUDAH SELESAI  ->  status_enrollment = Completed, last_class_date WAJIB diisi, status_siswa = Inactive (atau Graduated bila lulus).', null],
            ['Bila siswa punya satu program berjalan dan satu program selesai, status_siswa = Active di semua barisnya.', null],
            ['Impor TIDAK membuat kelas / jadwal (class_id selalu kosong).', null],
            ['Hasil EXPORT bisa berisi status Active (enrollment sudah punya kelas) atau Cancelled. JANGAN diubah: biarkan apa adanya, statusnya tetap dan kelasnya tidak disentuh, sedangkan kolom lain tetap bisa diperbarui. Active / Cancelled tidak bisa dipakai untuk enrollment baru, dan enrollment yang sudah punya kelas tidak bisa dikembalikan ke Waiting Class lewat impor.', null],
            ['', null],
            ['SETELAH IMPOR', 'h'],
            ["- Siswa 'Waiting Class' muncul sebagai menunggu kelas. Admin membuat kelas (guru + jadwal) lalu meng-assign siswa dari halaman Siswa.", null],
            ["- Siswa 'Completed' hanya tersimpan sebagai riwayat.", null],
            ['- Password kosong = memakai password default dari pengaturan server (di-hash otomatis). Jangan menulis hash sendiri.', null],
            ['- Username dipakai sebagai kunci. Username SUDAH ADA = data siswa DIPERBARUI sesuai isi file; username BELUM ADA = siswa baru dibuat.', null],
            ['- Enrollment dikenali dari siswa + paket + enrollment_date. Sudah ada = DIPERBARUI; belum ada = DITAMBAHKAN. Mengubah paket atau enrollment_date berarti dianggap enrollment baru.', null],
            ['- Sel yang DIKOSONGKAN tidak menghapus / menimpa data lama; hanya sel yang terisi yang mengubah database. Password lama hanya berganti bila kolom password diisi.', null],
            ['- Baris yang isinya sama dengan database dihitung "tidak berubah". Hasil Export boleh diedit lalu diimpor kembali.', null],
            ['- Program gabungan diatur di data paket (gabungan_kelompok, lihat kolom K sheet Referensi), bukan di Excel. Siswa yang ikut 2 paket sekelompok digabung otomatis di formulir dan invoice bila ada 2 baris dengan username sama, enrollment_date sama, dan status Waiting Class. Seperti di sistem: biaya pendaftaran / aktivitas diisi di baris pertama saja; payment_scheme, termin_count, dan jatuh_tempo_* sama di kedua baris.', null],
            ['- Jatuh tempo (kolom jatuh_tempo_*) tampil di formulir dan invoice. Format DD-MM-YYYY. jatuh_tempo_termin_1 juga dipakai sebagai jatuh tempo Lunas / Pelunasan; termin 2 s/d 6 hanya untuk skema Termin.', null],
            ["- gender, birth_date, phone ('Data Diri') dipakai membuat data calon siswa yang ditautkan ke siswa. Bila salah satu diisi, ketiganya wajib.", null],
            ['- Gunakan tombol "Periksa File" dulu untuk melihat error tanpa menyimpan apa pun.', null],
        ];
        foreach ($lines as $i => [$text, $style]) {
            $c = 'A' . ($i + 1);
            $ws->setCellValue($c, $text);
            if ($style === 'title') {
                $ws->getStyle($c)->getFont()->setBold(true)->setSize(14);
            } elseif ($style === 'h') {
                $ws->getStyle($c)->getFont()->setBold(true)->getColor()->setARGB('FFC00000');
            }
        }
        $ws->getColumnDimension('A')->setWidth(150);
    }

    /** @return array<string,array> */
    private function referenceLists(bool $forExport = false): array
    {
        $programs = DB::table('programs')->orderBy('id')->pluck('program_name')->all();

        $regRows = DB::table('program_packages')->where('is_active', 1)
            ->orderBy('program_id')->orderBy('id')->get(['package_name', 'gabungan_kelompok']);
        $reg = $regRows->pluck('package_name')->all();
        $priv = DB::table('private_packages')->where('is_active', 1)
            ->orderBy('id')->pluck('package_name')->all();

        $levels = [];
        $q = DB::table('program_levels as l')
            ->leftJoin('program_categories as c', 'c.id', '=', 'l.category_id')
            ->orderBy('l.program_id')->orderBy('c.sort_order')->orderBy('l.sort_order')
            ->get(['l.level_name', 'c.category_name']);
        foreach ($q as $l) {
            $levels[] = $l->category_name ? $l->category_name . ' - ' . $l->level_name : $l->level_name;
        }

        return [
            'status_siswa'      => self::STATUS_SISWA,
            'jenis_program'     => self::JENIS_PROGRAM,
            // Active / Cancelled hanya ditawarkan di file Export (untuk enrollment lama), tidak di template kosong
            'status_enrollment' => $forExport ? array_merge(self::STATUS_ENROLLMENT, self::STATUS_LOCKED) : self::STATUS_ENROLLMENT,
            'payment_scheme'    => self::PAYMENT_SCHEME,
            'gender'            => self::GENDER,
            'program'           => $programs,
            'level_saat_ini'    => $levels,
            'paket_reguler'     => $reg,
            'paket_private'     => $priv,
            'paket_semua'       => array_merge($reg, $priv),
            // sejajar dengan paket_semua: kelompok gabungan tiap paket (kosong = tidak digabung)
            'paket_gabungan'    => array_merge(
                $regRows->map(fn ($r) => (string) $r->gabungan_kelompok)->all(),
                array_fill(0, count($priv), '')
            ),
        ];
    }

    private function fillRef(Spreadsheet $book, Worksheet $ws, array $ref): void
    {
        // urutan kolom di sheet Referensi
        $cols = [
            'A' => ['status_siswa', 'status_siswa'],
            'B' => ['jenis_program', 'jenis_program'],
            'C' => ['status_enrollment', 'status_enrollment'],
            'D' => ['payment_scheme', 'payment_scheme'],
            'E' => ['gender', 'gender'],
            'F' => ['program', 'program'],
            'G' => ['level_saat_ini', 'level_saat_ini'],
            'H' => ['Reguler', 'paket_reguler'],
            'I' => ['Private', 'paket_private'],
            'J' => ['program_paket (semua)', 'paket_semua'],
            'K' => ['gabungan_kelompok (info)', 'paket_gabungan'],
        ];
        foreach ($cols as $letter => [$title, $key]) {
            $ws->setCellValue($letter . '1', $title);
            $r = 2;
            foreach ($ref[$key] as $val) {
                if ((string) $val !== '') {
                    $ws->setCellValueExplicit($letter . $r, (string) $val, DataType::TYPE_STRING);
                }
                $r++;
            }
            $ws->getColumnDimension($letter)->setAutoSize(true);
        }
        $ws->getStyle('A1:K1')->getFont()->setBold(true);
        $ws->getStyle('A1:K1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE5E7EB');
    }

    /** @return int baris terakhir yang diberi validasi / formula */
    private function fillData(Worksheet $ws, array $rows, array $ref): int
    {
        $keys = array_keys(self::COLUMNS);
        // Tata letak: A = nama, B = cek_baris, C dst = kolom lain (urutan sama seperti COLUMNS).
        // Kolom A dan B dibekukan (freeze pane C2) supaya nama + hasil cek tetap terlihat saat scroll.
        // Impor membaca kolom lewat NAMA HEADER, jadi pergeseran kolom ini tidak mempengaruhi impor.
        $idx      = fn (int $i) => $i === 0 ? 1 : $i + 2;
        $col      = fn (string $k) => Coordinate::stringFromColumnIndex($idx((int) array_search($k, $keys, true)));
        $last     = max(1001, count($rows) + 201);
        $checkCol = 'B'; // cek_baris
        $lastCol  = Coordinate::stringFromColumnIndex($idx(count($keys) - 1));

        // header
        foreach ($keys as $i => $k) {
            [$header, $required, $width] = self::COLUMNS[$k];
            $c = Coordinate::stringFromColumnIndex($idx($i));
            $ws->setCellValue($c . '1', $header);
            $ws->getColumnDimension($c)->setWidth($width);
            $ws->getStyle($c . '1')->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB($required ? 'FFC00000' : 'FF2F75B5');
        }
        $ws->setCellValue($checkCol . '1', 'cek_baris');
        $ws->getColumnDimension($checkCol)->setWidth(38);
        $ws->getStyle($checkCol . '1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF6B7280');
        $hdr = $ws->getStyle("A1:{$lastCol}1");
        $hdr->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $hdr->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $ws->getRowDimension(1)->setRowHeight(24);
        $ws->freezePane('C2');

        // format kolom
        foreach (self::DATE_KEYS as $k) {
            $ws->getStyle("{$col($k)}2:{$col($k)}{$last}")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        }
        foreach (self::TEXT_KEYS as $k) {
            $ws->getStyle("{$col($k)}2:{$col($k)}{$last}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        foreach (self::MONEY_KEYS as $k) {
            $ws->getStyle("{$col($k)}2:{$col($k)}{$last}")->getNumberFormat()->setFormatCode('#,##0');
        }

        // data (export)
        foreach ($rows as $i => $row) {
            $r = $i + 2;
            foreach ($keys as $ci => $k) {
                $v = $row[$k] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                $addr = Coordinate::stringFromColumnIndex($idx($ci)) . $r;
                if (in_array($k, self::DATE_KEYS, true)) {
                    try {
                        $dt = Carbon::parse($v)->startOfDay();
                        $xl = $dt->year >= 1900 ? XlDate::PHPToExcel($dt) : false;
                        if ($xl !== false) {
                            $ws->setCellValue($addr, $xl);
                        } else {
                            $ws->setCellValueExplicit($addr, (string) $v, DataType::TYPE_STRING);
                        }
                    } catch (\Throwable) {
                        $ws->setCellValueExplicit($addr, (string) $v, DataType::TYPE_STRING);
                    }
                } elseif (in_array($k, self::TEXT_KEYS, true) || in_array($k, ['nama', 'program_paket', 'catatan', 'address', 'school', 'parent_name'], true)) {
                    $ws->setCellValueExplicit($addr, (string) $v, DataType::TYPE_STRING);
                } else {
                    $ws->setCellValue($addr, $v);
                }
            }
        }

        // formula cek_baris (kolom B) + pewarnaan
        $letters = [];
        foreach ($keys as $k) {
            $letters[$k] = $col($k);
        }
        for ($r = 2; $r <= $last; $r++) {
            $ws->setCellValue($checkCol . $r, $this->rowCheckFormula($letters, $ref, $r, $last));
        }
        $this->addCondition($ws, "{$checkCol}2:{$checkCol}{$last}", "{$checkCol}2=\"OK\"", 'FFC6EFCE', 'FF006100');
        $this->addCondition($ws, "{$checkCol}2:{$checkCol}{$last}", "AND({$checkCol}2<>\"\",{$checkCol}2<>\"OK\")", 'FFFFC7CE', 'FF9C0006');
        // sel tanggal yang bukan tanggal valid (mis. hasil paste teks) diberi warna merah
        foreach (self::DATE_KEYS as $k) {
            $c0 = $col($k) . '2';
            $this->addCondition(
                $ws,
                "{$col($k)}2:{$col($k)}{$last}",
                "AND({$c0}<>\"\",OR(NOT(ISNUMBER({$c0})),{$c0}<{$this->minSerialFor($k)},{$c0}>" . self::SERIAL_MAX . '))',
                'FFFFC7CE',
                'FF9C0006'
            );
        }

        // dropdown
        $range = fn (string $k) => "{$col($k)}2:{$col($k)}{$last}";
        // Daftar pendek ditulis langsung di validasi (paling kompatibel); daftar panjang merujuk sheet Referensi.
        $lst = function (string $key, string $letter) use ($ref): string {
            $vals = $ref[$key];
            $inline = implode(',', $vals);
            if ($vals && strlen($inline) <= 240 && ! preg_match('/["]/', $inline) && substr_count($inline, ',') === count($vals) - 1) {
                return '"' . $inline . '"';
            }

            return self::SHEET_REF . '!$' . $letter . '$2:$' . $letter . '$' . max(2, count($vals) + 1);
        };

        $this->dropdown($ws, $range('status_siswa'), $lst('status_siswa', 'A'), 'Pilih Active, Inactive atau Graduated.');
        $this->dropdown($ws, $range('jenis_program'), $lst('jenis_program', 'B'), 'Pilih Reguler atau Private.');
        $this->dropdown($ws, $range('status_enrollment'), $lst('status_enrollment', 'C'), 'Pilih Waiting Class atau Completed. (Active / Cancelled hanya untuk baris hasil export; jangan diketik untuk data baru.)');
        $this->dropdown($ws, $range('payment_scheme'), $lst('payment_scheme', 'D'), 'Pilih Lunas atau Termin.');
        $this->dropdown($ws, $range('gender'), $lst('gender', 'E'), 'Pilih Male atau Female.');
        $this->dropdown($ws, $range('program'), $lst('program', 'F'), 'Pilih program dari daftar.');
        $this->dropdown($ws, $range('level_saat_ini'), $lst('level_saat_ini', 'G'), 'Pilih level dari daftar (Kategori - Level).');
        // program_paket: satu rentang biasa (Reguler + Private) agar jalan juga di Google Sheets.
        // Kecocokan dengan jenis_program / program dicek saat impor.
        $this->dropdown($ws, $range('program_paket'), $lst('paket_semua', 'J'), 'Pilih paket dari daftar (paket Reguler atau Private sesuai jenis_program).');

        $this->numberRule($ws, $range('termin_count'), DataValidation::TYPE_WHOLE, 2, 12, 'termin_count: bilangan bulat 2-12.');
        $this->numberRule($ws, $range('points'), DataValidation::TYPE_WHOLE, 0, 1000000, 'points: bilangan bulat >= 0.');
        foreach (self::MONEY_KEYS as $k) {
            $this->numberRule($ws, $range($k), DataValidation::TYPE_DECIMAL, 0, 1000000000, 'Isi angka >= 0 (tanpa Rp / titik).');
        }
        foreach (self::DATE_KEYS as $k) {
            $this->dateRule($ws, $range($k), $k);
        }

        return $last;
    }

    /** Validasi tanggal: tolak isian yang bukan tanggal dengan pesan error yang jelas (2000-2099; birth_date 1900-2099). */
    private function dateRule(Worksheet $ws, string $range, string $key): void
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_DATE);
        $dv->setOperator(DataValidation::OPERATOR_BETWEEN);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank(true);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setPromptTitle('Format tanggal');
        $dv->setPrompt('Tulis DD-MM-YYYY, contoh 15-03-2026.');
        $dv->setErrorTitle('Tanggal tidak valid');
        $dv->setError('Format tanggal salah. Tulis DD-MM-YYYY (contoh 15-03-2026), tahun ' . $this->minYearFor($key) . '-2099.');
        $dv->setFormula1((string) $this->minSerialFor($key));
        $dv->setFormula2((string) self::SERIAL_MAX);
        $ws->setDataValidation($range, $dv);
    }

    /** Tambah aturan pewarnaan bersyarat (rumus relatif terhadap sel kiri-atas $range). */
    private function addCondition(Worksheet $ws, string $range, string $formula, string $fillArgb, string $fontArgb): void
    {
        $c = new Conditional();
        $c->setConditionType(Conditional::CONDITION_EXPRESSION);
        $c->addCondition($formula);
        $c->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($fillArgb);
        $c->getStyle()->getFill()->getEndColor()->setARGB($fillArgb);
        $c->getStyle()->getFont()->getColor()->setARGB($fontArgb);

        $style = $ws->getStyle($range);
        $all   = $style->getConditionalStyles();
        $all[] = $c;
        $style->setConditionalStyles($all);
    }

    /**
     * Rumus kolom cek_baris untuk satu baris. Setiap aturan = [kondisi bermasalah, pesan];
     * pesan pertama yang kondisinya benar yang ditampilkan, bila tidak ada = "OK".
     * Aturan ini sengaja disamakan dengan validasi di process().
     *
     * @param array<string,string> $c  key kolom => huruf kolom
     */
    private function rowCheckFormula(array $c, array $ref, int $r, int $last): string
    {
        $X = fn (string $k) => $c[$k] . $r;
        $rg = function (string $letter, string $key) use ($ref) {
            $n = max(2, count($ref[$key]) + 1);

            return self::SHEET_REF . '!$' . $letter . '$2:$' . $letter . '$' . $n;
        };
        $notIn = fn (string $k, string $letter, string $key) => 'COUNTIF(' . $rg($letter, $key) . ',' . $X($k) . ')=0';
        $colRange = fn (string $k) => '$' . $c[$k] . '$2:$' . $c[$k] . '$' . $last;
        $filled = fn (string $k) => $X($k) . '<>""';

        $rules = [];

        // 1. kolom wajib (header merah)
        foreach (['nama', 'username', 'join_date', 'jenis_program', 'program_paket', 'enrollment_date', 'status_enrollment'] as $k) {
            $rules[] = ['LEN(TRIM(' . $X($k) . '))=0', "{$k} wajib diisi"];
        }

        // 2. username
        $u = $X('username');
        $rules[] = [
            'OR(LEN(' . $u . ')<3,LEN(' . $u . ')>100,SUMPRODUCT((ROW($A$1:$A$100)<=LEN(' . $u . '))*ISERROR(FIND(MID(LOWER(' . $u . '),ROW($A$1:$A$100),1),"abcdefghijklmnopqrstuvwxyz0123456789._-")))>0)',
            'username: 3-100 karakter, huruf/angka/. _ - saja, tanpa spasi',
        ];

        // 3. isi dropdown harus ada di sheet Referensi (menangkap isian hasil paste)
        $rules[] = [$notIn('jenis_program', 'B', 'jenis_program'), 'jenis_program: pilih Reguler / Private'];
        $rules[] = [$notIn('status_enrollment', 'C', 'status_enrollment'), 'status_enrollment tidak valid: pilih dari dropdown'];
        $rules[] = ['AND(' . $filled('status_siswa') . ',' . $notIn('status_siswa', 'A', 'status_siswa') . ')', 'status_siswa: pilih Active / Inactive / Graduated'];
        $rules[] = ['AND(' . $filled('payment_scheme') . ',' . $notIn('payment_scheme', 'D', 'payment_scheme') . ')', 'payment_scheme: pilih Lunas / Termin'];
        $rules[] = ['AND(' . $filled('gender') . ',' . $notIn('gender', 'E', 'gender') . ')', 'gender: pilih Male / Female'];

        // 4. program / paket / level
        $rules[] = ['AND(' . $X('jenis_program') . '="Reguler",' . $X('program') . '="")', 'Reguler: kolom program wajib diisi'];
        $rules[] = ['AND(' . $filled('program') . ',' . $notIn('program', 'F', 'program') . ')', 'program tidak ada di sheet Referensi'];
        $rules[] = [
            'IF(' . $X('jenis_program') . '="Reguler",COUNTIF(' . $rg('H', 'paket_reguler') . ',' . $X('program_paket') . ')=0,'
            . 'IF(' . $X('jenis_program') . '="Private",COUNTIF(' . $rg('I', 'paket_private') . ',' . $X('program_paket') . ')=0,FALSE))',
            'program_paket tidak cocok dengan jenis_program (lihat Referensi)',
        ];
        $rules[] = ['AND(' . $filled('level_saat_ini') . ',' . $X('program') . '="")', 'level_saat_ini butuh kolom program'];
        $rules[] = ['AND(' . $filled('level_saat_ini') . ',' . $notIn('level_saat_ini', 'G', 'level_saat_ini') . ')', 'level_saat_ini tidak ada di Referensi (Kategori - Level)'];

        // 5. tanggal (angka tanggal 2000-2099, birth_date 1900-2099; teks / format salah ditolak)
        foreach (self::DATE_KEYS as $k) {
            $x = $X($k);
            $rules[] = ['AND(' . $x . '<>"",OR(NOT(ISNUMBER(' . $x . ')),' . $x . '<' . $this->minSerialFor($k) . ',' . $x . '>' . self::SERIAL_MAX . '))', "{$k}: tanggal tidak valid (DD-MM-YYYY)"];
        }
        $rules[] = [
            'AND(ISNUMBER(' . $X('last_class_date') . '),ISNUMBER(' . $X('enrollment_date') . '),' . $X('last_class_date') . '<' . $X('enrollment_date') . ')',
            'last_class_date lebih awal dari enrollment_date',
        ];

        // 6. angka
        $t = $X('termin_count');
        $rules[] = ['AND(' . $t . '<>"",IF(ISNUMBER(' . $t . '),OR(' . $t . '<2,' . $t . '>12,' . $t . '<>INT(' . $t . ')),TRUE))', 'termin_count harus bilangan bulat 2-12'];
        $pt = $X('points');
        $rules[] = ['AND(' . $pt . '<>"",IF(ISNUMBER(' . $pt . '),OR(' . $pt . '<0,' . $pt . '<>INT(' . $pt . ')),TRUE))', 'points harus bilangan bulat >= 0'];
        foreach (self::MONEY_KEYS as $k) {
            $m = $X($k);
            $rules[] = ['AND(' . $m . '<>"",IF(ISNUMBER(' . $m . '),' . $m . '<0,TRUE))', "{$k} harus angka >= 0"];
        }
        $rules[] = [
            'AND(' . $X('payment_scheme') . '="Lunas",COUNTA(' . $X('jatuh_tempo_termin_2') . ':' . $X('jatuh_tempo_termin_6') . ')>0)',
            'Lunas: jatuh_tempo_termin_2 s/d 6 harus kosong',
        ];

        // 7. aturan status
        $L = $X('status_enrollment');
        $E = $X('status_siswa');
        $K = $X('last_class_date');
        $rules[] = ['AND(' . $L . '="Waiting Class",' . $K . '<>"")', 'Waiting Class: last_class_date harus kosong'];
        $rules[] = ['AND(OR(' . $L . '="Waiting Class",' . $L . '="Active"),' . $E . '<>"",' . $E . '<>"Active")', 'Waiting Class / Active: status_siswa harus Active'];
        $rules[] = ['AND(' . $L . '="Completed",' . $K . '="")', 'Completed: last_class_date wajib diisi'];
        $running = 'COUNTIFS(' . $colRange('username') . ',' . $X('username') . ',' . $colRange('status_enrollment') . ',"Waiting Class")'
            . '+COUNTIFS(' . $colRange('username') . ',' . $X('username') . ',' . $colRange('status_enrollment') . ',"Active")';
        $rules[] = ['AND(' . $E . '="Active",' . $L . '<>"Waiting Class",' . $L . '<>"Active",' . $running . '=0)', 'Tidak ada enrollment berjalan: status_siswa harus Inactive/Graduated'];

        // 8. data diri, password, baris kembar
        $diri = 'COUNTA(' . $X('gender') . ':' . $X('phone') . ')';
        $rules[] = ['AND(' . $diri . '>0,' . $diri . '<3)', 'Data Diri: gender, birth_date, phone harus diisi semua'];
        $rules[] = ['AND(' . $filled('password') . ',LEN(' . $X('password') . ')<6)', 'password minimal 6 karakter'];
        $rules[] = [
            'COUNTIFS(' . $colRange('username') . ',' . $X('username') . ',' . $colRange('program_paket') . ',' . $X('program_paket') . ',' . $colRange('enrollment_date') . ',' . $X('enrollment_date') . ')>1',
            'Baris kembar (username + paket + enrollment_date sama)',
        ];

        $body = '"OK"';
        foreach (array_reverse($rules) as [$cond, $msg]) {
            $body = 'IF(' . $cond . ',"' . $msg . '",' . $body . ')';
        }
        $first = $c['username'];
        $lastC = end($c);

        return '=IF(COUNTA(' . $c['nama'] . $r . ',' . $first . $r . ':' . $lastC . $r . ')=0,"",IFERROR(' . $body . ',"Isi baris tidak terbaca, periksa ulang"))';
    }

    private function dropdown(Worksheet $ws, string $range, string $formula, string $message): void
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_LIST);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank(true);
        $dv->setShowDropDown(true); // true = panah dropdown tampil di sel
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setErrorTitle('Input tidak valid');
        $dv->setError($message);
        $dv->setFormula1($formula);
        $ws->setDataValidation($range, $dv);
    }

    private function numberRule(Worksheet $ws, string $range, string $type, int $min, int $max, string $message): void
    {
        $dv = new DataValidation();
        $dv->setType($type);
        $dv->setOperator(DataValidation::OPERATOR_BETWEEN);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank(true);
        $dv->setShowErrorMessage(true);
        $dv->setErrorTitle('Input tidak valid');
        $dv->setError($message);
        $dv->setFormula1((string) $min);
        $dv->setFormula2((string) $max);
        $ws->setDataValidation($range, $dv);
    }

    /* ====================================================================
     *  UTIL
     * ==================================================================== */

    /** @return array{programs:array,reg:array,priv:array,levels:array} */
    private function loadRefs(): array
    {
        $programs = [];
        foreach (DB::table('programs')->get(['id', 'program_name']) as $p) {
            $programs[$this->norm($p->program_name)] = (int) $p->id;
        }

        $reg = [];
        $group = [];   // package id => gabungan_kelompok
        foreach (DB::table('program_packages')->where('is_active', 1)->orderBy('id')->get(['id', 'program_id', 'package_name', 'gabungan_kelompok']) as $p) {
            $key = $this->norm($p->package_name);
            $reg[(int) $p->program_id][$key] ??= (int) $p->id;
            if (filled($p->gabungan_kelompok)) {
                $group[(int) $p->id] = trim($p->gabungan_kelompok);
            }
        }

        $priv = [];
        foreach (DB::table('private_packages')->where('is_active', 1)->orderBy('id')->get(['id', 'package_name']) as $p) {
            $priv[$this->norm($p->package_name)] ??= (int) $p->id;
        }

        $levels = [];
        $q = DB::table('program_levels as l')
            ->leftJoin('program_categories as c', 'c.id', '=', 'l.category_id')
            ->get(['l.id', 'l.program_id', 'l.level_name', 'c.category_name']);
        foreach ($q as $l) {
            $label = $l->category_name ? $l->category_name . ' - ' . $l->level_name : $l->level_name;
            $levels[$this->norm($label)] ??= ['id' => (int) $l->id, 'program_id' => (int) $l->program_id];
        }

        return compact('programs', 'reg', 'priv', 'levels', 'group');
    }

    private function headerKey($h): ?string
    {
        if ($h === null) {
            return null;
        }
        $k = mb_strtolower(trim(str_replace('*', '', (string) $h)));

        return isset(self::COLUMNS[$k]) ? $k : null;
    }

    /** Ambil nilai sel sebagai string bersih; kosong => null. */
    private function cleanCell($v, string $key): ?string
    {
        if ($v === null) {
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_float($v) || is_int($v)) {
            // tanggal bisa berupa serial Excel; dibiarkan sebagai angka agar parseDate() yang menangani
            $s = (floor($v) == $v && abs($v) < 1e15) ? (string) (int) $v : rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
        } else {
            $s = trim((string) $v);
        }

        return $s === '' ? null : $s;
    }

    private function norm(?string $v): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $v)));
    }

    private function username(?string $v): string
    {
        return mb_strtolower(trim((string) $v));
    }

    /** Cocokkan nilai (tanpa membedakan huruf besar/kecil) dengan daftar resmi; kembalikan ejaan resmi. */
    private function pick(?string $v, array $allowed): ?string
    {
        $n = $this->norm($v);
        foreach ($allowed as $a) {
            if (mb_strtolower($a) === $n) {
                return $a;
            }
        }

        return null;
    }

    private function minYearFor(string $key): int
    {
        return $key === 'birth_date' ? self::BIRTH_MIN_YEAR : self::DATE_MIN_YEAR;
    }

    private function minSerialFor(string $key): int
    {
        return $key === 'birth_date' ? self::SERIAL_MIN_BIRTH : self::SERIAL_MIN;
    }

    /** @return string|null tanggal Y-m-d, atau null bila tidak valid. */
    private function parseDate(string $s, int $minYear = self::DATE_MIN_YEAR): ?string
    {
        if (preg_match('/^\d{1,5}(\.\d+)?$/', $s)) { // serial Excel (mis. 46100 / 29893)
            try {
                $d = XlDate::excelToDateTimeObject((float) $s);
            } catch (\Throwable) {
                return null;
            }
            $out = $d->format('Y-m-d');
        } else {
            $out = null;
            // DD-MM-YYYY utama; Y-m-d tetap diterima agar file Export lama masih bisa diimpor
            foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'Y/m/d'] as $fmt) {
                $d = DateTime::createFromFormat('!' . $fmt, $s);
                $err = DateTime::getLastErrors();
                if ($d && (! $err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
                    $out = $d->format('Y-m-d');
                    break;
                }
            }
        }
        if (! $out) {
            return null;
        }
        $year = (int) substr($out, 0, 4);

        return ($year >= $minYear && $year <= 2100) ? $out : null;
    }

    /** @return float|false  angka >= 0 (kosong = 0), false bila bukan angka */
    private function parseMoney(?string $v)
    {
        if ($v === null) {
            return 0.0;
        }
        $s = str_ireplace(['rp', ' '], '', $v);
        if (! is_numeric($s) || (float) $s < 0) {
            return false;
        }

        return round((float) $s, 2);
    }

    private function enrollKey($studentId, string $type, $pkgId, string $date): string
    {
        return "{$studentId}|{$type}|{$pkgId}|{$date}";
    }
}