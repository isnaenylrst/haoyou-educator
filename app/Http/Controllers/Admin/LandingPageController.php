<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Landing\LandingPage;
use App\Support\Landing\Schema;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Editor landing page. Dipakai bersama oleh Admin (admin.landing.*) dan Owner (owner.landing.*).
 */
class LandingPageController extends Controller
{
    private const IMG_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const VID_EXT = ['mp4', 'webm'];
    private const IMG_MAX = 5 * 1024 * 1024;    // 5 MB
    private const VID_MAX = 60 * 1024 * 1024;   // 60 MB

    public function edit(Request $request, ?string $section = null)
    {
        $sections = Schema::all();
        $section ??= 'hero';
        abort_unless(isset($sections[$section]), 404);

        return view('admin.landing.edit', [
            'layout'     => $this->prefix($request) === 'owner' ? 'layouts.owner' : 'admin.app',
            'prefix'     => $this->prefix($request),
            'sections'   => $sections,
            'section'    => $section,
            'schema'     => $sections[$section],
            'data'       => LandingPage::section($section),
            'customized' => LandingPage::isCustomized($section),
        ]);
    }

    public function update(Request $request, string $section)
    {
        $schema = Schema::section($section);
        abort_unless($schema, 404);

        $known    = LandingPage::mediaPaths($schema['fields'], LandingPage::section($section));
        $uploaded = [];

        try {
            $data = $this->build(
                $schema['fields'],
                (array) $request->input('d', []),
                (array) $request->file('f', []),
                $known,
                $uploaded
            );
        } catch (\Throwable $e) {
            foreach ($uploaded as $p) {
                Storage::disk('public')->delete(Str::after($p, 'storage/'));
            }
            throw $e;
        }

        LandingPage::save($section, $data);

        // hapus file upload lama yang sudah tidak dipakai (file bawaan di public/assets tidak pernah dihapus)
        foreach (array_diff($known, LandingPage::mediaPaths($schema['fields'], $data)) as $old) {
            if (str_starts_with($old, 'storage/landing/')) {
                Storage::disk('public')->delete(Str::after($old, 'storage/'));
            }
        }

        return redirect()->route($this->prefix($request) . '.landing.edit', $section)
            ->with('status', 'Bagian "' . $schema['label'] . '" berhasil disimpan.');
    }

    public function reset(Request $request, string $section)
    {
        $schema = Schema::section($section);
        abort_unless($schema, 404);

        $before = LandingPage::mediaPaths($schema['fields'], LandingPage::section($section));
        LandingPage::reset($section);
        $after = LandingPage::mediaPaths($schema['fields'], LandingPage::section($section));

        foreach (array_diff($before, $after) as $old) {
            if (str_starts_with($old, 'storage/landing/')) {
                Storage::disk('public')->delete(Str::after($old, 'storage/'));
            }
        }

        return redirect()->route($this->prefix($request) . '.landing.edit', $section)
            ->with('status', 'Bagian "' . $schema['label'] . '" dikembalikan ke isi bawaan.');
    }

    // ------------------------------------------------------------------

    private function prefix(Request $request): string
    {
        return $request->routeIs('owner.*') ? 'owner' : 'admin';
    }

    /** Bersihkan input form berdasarkan skema, sekaligus menyimpan file upload. */
    private function build(array $fields, array $data, array $files, array $known, array &$uploaded): array
    {
        $out = [];

        foreach ($fields as $f) {
            $k = $f['key'];
            $v = $data[$k] ?? null;

            switch ($f['type']) {
                case 'text':
                    $out[$k] = mb_substr(trim(is_string($v) ? $v : ''), 0, 300);
                    break;

                case 'textarea':
                    $out[$k] = mb_substr(trim(is_string($v) ? $v : ''), 0, 6000);
                    break;

                case 'lines':
                    $lines = preg_split('/\R/u', is_string($v) ? $v : '') ?: [];
                    $lines = array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 600), $lines), fn ($l) => $l !== ''));
                    $out[$k] = array_slice($lines, 0, 50);
                    break;

                case 'chk':
                    $out[$k] = ! empty($v) && $v !== '0';
                    break;

                case 'image':
                case 'video':
                    $file = $files[$k] ?? null;
                    if ($file instanceof UploadedFile) {
                        $out[$k] = $this->store($file, $f['type'], $f['label'], $uploaded);
                    } else {
                        $path = is_string($v) ? trim($v) : '';
                        // hanya terima path yang memang sudah ada sebelumnya (cegah path sembarangan)
                        $out[$k] = in_array($path, $known, true) ? $path : '';
                    }
                    break;

                case 'list':
                    $items = [];
                    $vi = is_array($v) ? $v : [];
                    $fi = is_array($files[$k] ?? null) ? $files[$k] : [];
                    foreach ($vi as $idx => $item) {
                        if (! is_array($item) || count($items) >= ($f['max'] ?? 50)) {
                            continue;
                        }
                        $items[] = $this->build($f['item'], $item, is_array($fi[$idx] ?? null) ? $fi[$idx] : [], $known, $uploaded);
                    }
                    $out[$k] = $items;
                    break;
            }
        }

        return $out;
    }

    private function store(UploadedFile $file, string $type, string $label, array &$uploaded): string
    {
        $ext   = strtolower($file->getClientOriginalExtension());
        $okExt = $type === 'image' ? self::IMG_EXT : self::VID_EXT;
        $max   = $type === 'image' ? self::IMG_MAX : self::VID_MAX;

        if (! $file->isValid()
            || ! in_array($ext, $okExt, true)
            || ! str_starts_with((string) $file->getMimeType(), $type . '/')) {
            throw ValidationException::withMessages(['file' => "File untuk \"{$label}\" tidak valid. Gunakan " . strtoupper(implode(', ', $okExt)) . ' (kalau format sudah benar, kemungkinan ukurannya melebihi batas upload server).']);
        }

        if ($file->getSize() > $max) {
            throw ValidationException::withMessages(['file' => "File untuk \"{$label}\" terlalu besar (maks. " . ($max / 1024 / 1024) . ' MB).']);
        }

        $name = Str::uuid() . '.' . $ext;
        $file->storeAs('landing', $name, 'public');
        $path = 'storage/landing/' . $name;
        $uploaded[] = $path;

        return $path;
    }
}