<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PointLog;
use App\Models\Student;
use App\Services\PointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PoinSiswaController extends Controller
{
    public function index(Request $request)
    {
        $students = Student::orderBy('name')->get(['id', 'name', 'points', 'status']);

        $logs = PointLog::with(['student', 'inputBy'])
            ->where('type', 'manual')
            ->when($request->filled('search'), fn ($q) => $q->whereHas(
                'student', fn ($s) => $s->where('name', 'like', '%' . $request->search . '%')
            ))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.poin.index', compact('students', 'logs'));
    }

    public function store(Request $request, PointService $points)
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'action'     => ['required', 'in:tambah,kurangi'],
            'points'     => ['required', 'integer', 'min:1', 'max:1000000'],
            'note'       => ['required', 'string', 'max:255'],
        ], [
            'student_id.required' => 'Pilih siswa dari daftar.',
            'note.required'       => 'Keterangan wajib diisi.',
        ]);

        $siswa = Student::findOrFail($data['student_id']);
        $delta = $data['action'] === 'kurangi' ? -$data['points'] : $data['points'];

        try {
            $points->adjust($siswa, $delta, $data['note'], auth()->id());
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.poin.index')
            ->with('success', "Poin {$siswa->name} berhasil " . ($delta > 0 ? 'ditambah' : 'dikurangi') . ' ' . abs($delta) . '.');
    }

    /** Impor Excel/CSV. Semua baris divalidasi dulu; kalau ada satu saja yang salah, tidak ada yang disimpan. */
    public function import(Request $request, PointService $points)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048'],
        ], ['file.required' => 'Pilih file Excel terlebih dahulu.']);

        $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet();
        $rows  = $sheet->toArray(null, true, true, false);
        array_shift($rows); // buang baris header

        $all     = Student::get(['id', 'name', 'points']);
        $byId    = $all->keyBy('id');
        $byName  = $all->groupBy(fn ($s) => mb_strtolower(trim($s->name)));
        $running = $all->pluck('points', 'id')->map(fn ($p) => (int) $p)->all();

        $errors = [];
        $ops    = [];

        foreach ($rows as $i => $r) {
            $line = $i + 2; // baris di Excel (header = 1)

            [$id, $name, $action, $jumlah, $note] = array_pad(array_map(fn ($v) => trim((string) $v), $r), 5, '');

            if ($id === '' && $name === '' && $jumlah === '') {
                continue; // baris kosong
            }

            // cari siswa: ID dulu, kalau kosong pakai nama (harus unik)
            $siswa = null;

            if ($id !== '') {
                $siswa = $byId->get((int) $id);
                if (! $siswa) {
                    $errors[] = "Baris {$line}: ID siswa {$id} tidak ditemukan.";
                    continue;
                }
            } else {
                $found = $byName->get(mb_strtolower($name), collect());
                if ($found->count() === 0) {
                    $errors[] = "Baris {$line}: siswa \"{$name}\" tidak ditemukan.";
                    continue;
                }
                if ($found->count() > 1) {
                    $errors[] = "Baris {$line}: ada {$found->count()} siswa bernama \"{$name}\", isi kolom ID Siswa.";
                    continue;
                }
                $siswa = $found->first();
            }

            $action = mb_strtolower($action);
            if (! in_array($action, ['tambah', 'kurangi'], true)) {
                $errors[] = "Baris {$line}: kolom Aksi harus \"tambah\" atau \"kurangi\".";
                continue;
            }

            if (! ctype_digit(str_replace(['.', ','], '', $jumlah)) || (int) str_replace(['.', ','], '', $jumlah) < 1) {
                $errors[] = "Baris {$line}: Jumlah Poin harus angka bulat lebih dari 0.";
                continue;
            }

            if ($note === '') {
                $errors[] = "Baris {$line}: Keterangan wajib diisi.";
                continue;
            }

            $delta = (int) str_replace(['.', ','], '', $jumlah) * ($action === 'kurangi' ? -1 : 1);

            $running[$siswa->id] += $delta;
            if ($running[$siswa->id] < 0) {
                $errors[] = "Baris {$line}: poin {$siswa->name} akan minus.";
                continue;
            }

            $ops[] = [$siswa, $delta, mb_substr($note, 0, 255)];
        }

        if ($errors === [] && $ops === []) {
            $errors[] = 'File tidak berisi data.';
        }

        if ($errors !== []) {
            return back()->with('import_errors', $errors);
        }

        try {
            DB::transaction(function () use ($ops, $points) {
                foreach ($ops as [$siswa, $delta, $note]) {
                    $points->adjust($siswa, $delta, $note, auth()->id());
                }
            });
        } catch (\DomainException $e) {
            return back()->with('import_errors', [$e->getMessage()]);
        }

        return redirect()->route('admin.poin.index')
            ->with('success', count($ops) . ' baris poin berhasil diimpor.');
    }

    /** Unduh template Excel. */
    public function template()
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Poin Siswa');

        $sheet->fromArray([
            ['ID Siswa', 'Nama Siswa', 'Aksi', 'Jumlah Poin', 'Keterangan'],
            [12, 'Andi Pratama', 'tambah', 150, 'Poin awal dari sistem lama'],
            ['', 'Sinta Dewi', 'kurangi', 10, 'Koreksi salah input'],
        ]);

        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'template-poin-siswa.xlsx');
    }

    /** Hapus entri manual yang salah. Logikanya sama dengan SiswaController::destroyPoint. */
    public function destroy(PointLog $pointLog)
    {
        abort_unless($pointLog->type === 'manual', 404);

        DB::transaction(function () use ($pointLog) {
            $student = Student::whereKey($pointLog->student_id)->lockForUpdate()->firstOrFail();
            $pts     = (int) $pointLog->points; // bisa negatif

            $student->update(['points' => max(0, (int) $student->points - $pts)]);

            PointLog::where('student_id', $student->id)->where('id', '>', $pointLog->id)->decrement('points_before', $pts);
            PointLog::where('student_id', $student->id)->where('id', '>', $pointLog->id)->decrement('points_after', $pts);

            Log::info('Poin manual dihapus', [
                'student_id' => $student->id, 'point_log_id' => $pointLog->id,
                'points' => $pts, 'deleted_by' => auth()->id(),
            ]);

            $pointLog->delete();
        });

        return back()->with('success', 'Entri poin manual dihapus dan total poin siswa disesuaikan.');
    }
}