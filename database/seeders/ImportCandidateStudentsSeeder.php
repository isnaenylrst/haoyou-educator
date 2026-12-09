<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Import data calon siswa dari database/seeders/data/candidate_students.csv ke tabel candidate_students.
 *
 * Cara menjalankan:
 *   php artisan db:seed --class=ImportCandidateStudentsSeeder --force
 *
 * Aman dijalankan ulang: baris yang sudah ada (kombinasi name + gender + birth_date + phone + tanggal created_at)
 * otomatis dilewati agar tidak terjadi duplikasi data.
 */
class ImportCandidateStudentsSeeder extends Seeder
{
    private const CSV_RELATIVE_PATH = 'seeders/data/candidate_students.csv';
    private const CHUNK_SIZE = 500;

    public function run(): void
    {
        $path = database_path(self::CSV_RELATIVE_PATH);

        if (! is_file($path)) {
            throw new RuntimeException("File CSV tidak ditemukan di: {$path}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV: {$path}");
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header === false || count($header) < 5) {
                throw new RuntimeException('Header CSV tidak valid. Format wajib: name,gender,birth_date,phone,created_at');
            }

            // Bersihkan UTF-8 BOM jika ada pada kolom pertama
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($col) => strtolower(trim((string) $col)), $header);

            $required = ['name', 'gender', 'birth_date', 'phone', 'created_at'];
            $indexes = [];
            foreach ($required as $col) {
                $idx = array_search($col, $header, true);
                if ($idx === false) {
                    throw new RuntimeException("Kolom wajib '{$col}' tidak ditemukan di header CSV.");
                }
                $indexes[$col] = $idx;
            }

            // Kumpulkan key data yang sudah ada di DB agar aman dijalankan ulang tanpa duplikat
            $existingKeys = [];
            DB::table('candidate_students')
                ->select(['name', 'gender', 'birth_date', 'phone', 'created_at'])
                ->orderBy('id')
                ->chunk(1000, function ($records) use (&$existingKeys) {
                    foreach ($records as $rec) {
                        $key = $this->makeKey(
                            (string) $rec->name,
                            (string) $rec->gender,
                            substr((string) $rec->birth_date, 0, 10),
                            (string) $rec->phone,
                            substr((string) $rec->created_at, 0, 10)
                        );
                        $existingKeys[$key] = true;
                    }
                });

            $toInsert = [];
            $totalRead = 0;
            $skippedDuplicate = 0;
            $skippedInvalid = 0;
            $lineNo = 1;

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $lineNo++;

                // Lewati baris kosong
                if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $totalRead++;

                $name      = trim((string) ($row[$indexes['name']] ?? ''));
                $genderRaw = trim((string) ($row[$indexes['gender']] ?? ''));
                $birthDate = trim((string) ($row[$indexes['birth_date']] ?? ''));
                $phone     = trim((string) ($row[$indexes['phone']] ?? ''));
                $createdAt = trim((string) ($row[$indexes['created_at']] ?? ''));

                $gender = match (strtolower($genderRaw)) {
                    'male', 'l', 'laki-laki'     => 'Male',
                    'female', 'p', 'perempuan'   => 'Female',
                    default                      => null,
                };

                if ($name === '' || $phone === '' || $gender === null || ! $this->isValidDate($birthDate) || ! $this->isValidDate($createdAt)) {
                    $skippedInvalid++;
                    $this->command?->warn("Baris {$lineNo} dilewati (data tidak valid): {$name}");
                    continue;
                }

                $key = $this->makeKey($name, $gender, $birthDate, $phone, $createdAt);
                if (isset($existingKeys[$key])) {
                    $skippedDuplicate++;
                    continue;
                }

                $existingKeys[$key] = true;
                $timestamp = $createdAt . ' 00:00:00';

                $toInsert[] = [
                    'name'                    => $name,
                    'gender'                  => $gender,
                    'birth_date'              => $birthDate,
                    'phone'                   => $phone,
                    'trial_status'            => 'Pending',
                    'lead_status'             => 'Cold',
                    'registration_fee_status' => 'Pending',
                    'created_at'              => $timestamp,
                    'updated_at'              => $timestamp,
                ];
            }

            $inserted = 0;
            if (! empty($toInsert)) {
                DB::transaction(function () use ($toInsert, &$inserted) {
                    foreach (array_chunk($toInsert, self::CHUNK_SIZE) as $chunk) {
                        DB::table('candidate_students')->insert($chunk);
                        $inserted += count($chunk);
                    }
                });
            }

            $this->command?->info("Import selesai: {$inserted} baris ditambahkan, {$skippedDuplicate} dilewati (sudah ada), {$skippedInvalid} tidak valid (dari {$totalRead} baris CSV).");
        } finally {
            fclose($handle);
        }
    }

    private function makeKey(string $name, string $gender, string $birthDate, string $phone, string $createdDate): string
    {
        return mb_strtolower(trim($name)) . '|' . $gender . '|' . $birthDate . '|' . trim($phone) . '|' . $createdDate;
    }

    private function isValidDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        try {
            $dt = Carbon::createFromFormat('!Y-m-d', $value);

            return $dt !== false && $dt->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }
}
