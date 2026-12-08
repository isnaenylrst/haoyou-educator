<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportCandidateStudents extends Command
{
    protected $signature = 'import:calon-siswa
                            {file : path file CSV}
                            {--commit : simpan ke database (tanpa ini = dry-run)}';

    protected $description = 'Import calon siswa dari CSV (name, gender, birth_date, phone, created_at)';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (!is_file($path)) {
            $this->error("File tidak ditemukan: $path");
            return self::FAILURE;
        }

        $fh = fopen($path, 'r');
        $header = array_map('trim', fgetcsv($fh));
        $header[0] = ltrim($header[0], "\xEF\xBB\xBF"); // buang BOM kalau ada

        if ($header !== ['name', 'gender', 'birth_date', 'phone', 'created_at']) {
            $this->error('Header CSV harus: name,gender,birth_date,phone,created_at');
            return self::FAILURE;
        }

        // data yang sudah ada, supaya command aman dijalankan berulang
        $existing = DB::table('candidate_students')
            ->get(['name', 'birth_date', 'phone'])
            ->mapWithKeys(fn ($r) => [mb_strtolower($r->name) . '|' . $r->birth_date . '|' . $r->phone => true])
            ->all();

        $today  = now()->toDateString();
        $insert = [];
        $errors = [];
        $skipped = 0;
        $line = 1;

        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count($row) !== 5) { $errors[$line] = ['jumlah kolom bukan 5']; continue; }

            $d = array_combine($header, array_map('trim', $row));

            $v = Validator::make($d, [
                'name'       => 'required|string|max:255',
                'gender'     => 'required|in:Male,Female',
                'birth_date' => 'required|date_format:Y-m-d|before_or_equal:' . $today,
                'phone'      => ['required', 'regex:/^\d{6,20}$/'],
                'created_at' => 'required|date_format:Y-m-d|before_or_equal:' . $today,
            ]);

            if ($v->fails()) { $errors[$line] = $v->errors()->all(); continue; }

            $key = mb_strtolower($d['name']) . '|' . $d['birth_date'] . '|' . $d['phone'];
            if (isset($existing[$key])) { $skipped++; continue; }
            $existing[$key] = true;

            $ts = Carbon::parse($d['created_at'])->setTimeFrom(now());

            $insert[] = [
                'name'       => $d['name'],
                'gender'     => $d['gender'],
                'birth_date' => $d['birth_date'],
                'phone'      => $d['phone'],
                'created_at' => $ts,
                'updated_at' => $ts,
            ];
        }
        fclose($fh);

        $this->info('Siap dimasukkan: ' . count($insert) . ' | Sudah ada (dilewati): ' . $skipped . ' | Baris error: ' . count($errors));
        foreach ($errors as $l => $msgs) {
            $this->warn("Baris $l: " . implode('; ', $msgs));
        }

        if ($errors) {
            $this->error('Ada baris error, tidak ada data yang disimpan. Perbaiki CSV lalu jalankan ulang.');
            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('candidate_students')->insert($chunk);
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        if ($this->option('commit')) {
            DB::commit();
            $this->info('✔ Data tersimpan.');
        } else {
            DB::rollBack();
            $this->comment('Dry-run: tidak ada yang disimpan. Tambahkan --commit untuk menyimpan.');
        }

        return self::SUCCESS;
    }
}