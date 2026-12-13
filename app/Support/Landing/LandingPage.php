<?php

namespace App\Support\Landing;

use App\Models\LandingContent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

/**
 * Sumber konten landing page: nilai bawaan (Defaults) ditimpa data yang disimpan admin.
 */
class LandingPage
{
    private const CACHE = 'landing.content.v1';

    /** Seluruh konten landing: ['hero' => [...], 'program' => [...], ...] */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE, function () {
            $stored = LandingContent::all()->pluck('data', 'section')->all();
            $out = [];
            foreach (Defaults::all() as $section => $default) {
                $saved = is_array($stored[$section] ?? null) ? $stored[$section] : [];
                $out[$section] = array_merge($default, $saved);   // list diganti utuh, bukan digabung per indeks
            }
            return $out;
        });
    }

    public static function section(string $section): array
    {
        return self::all()[$section] ?? [];
    }

    public static function isCustomized(string $section): bool
    {
        return LandingContent::where('section', $section)->exists();
    }

    public static function save(string $section, array $data): void
    {
        LandingContent::updateOrCreate(['section' => $section], ['data' => $data]);
        Cache::forget(self::CACHE);
    }

    public static function reset(string $section): void
    {
        LandingContent::where('section', $section)->delete();
        Cache::forget(self::CACHE);
    }

    /** Nomor WhatsApp admin (angka saja) untuk tombol & redirect. */
    public static function whatsapp(): string
    {
        $n = preg_replace('/\D+/', '', (string) (self::section('kontak')['whatsapp'] ?? ''));

        return $n ?: preg_replace('/\D+/', '', (string) env('ADMIN_WHATSAPP_NUMBER', '62895352684913'));
    }

    /** Kumpulkan semua path foto/video di dalam data section (rekursif, sesuai skema). */
    public static function mediaPaths(array $fields, array $data): array
    {
        $paths = [];
        foreach ($fields as $f) {
            $v = $data[$f['key']] ?? null;
            if (in_array($f['type'], ['image', 'video'], true)) {
                if (is_string($v) && $v !== '') {
                    $paths[] = $v;
                }
            } elseif ($f['type'] === 'list' && is_array($v)) {
                foreach ($v as $item) {
                    if (is_array($item)) {
                        $paths = array_merge($paths, self::mediaPaths($f['item'], $item));
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /** Teks aman: HTML di-escape, **tebal** jadi <b>, baris baru jadi <br>. */
    public static function rich(?string $text): HtmlString
    {
        $s = e((string) $text);
        $s = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $s);

        return new HtmlString(nl2br($s));
    }
}