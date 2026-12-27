<?php

namespace App\Support;

use App\Http\Controllers\FamilyController;
use Illuminate\Validation\ValidationException;

final class FamilyCsv
{
    public static function parse(string $content): array
    {
        if (strlen($content) > 512 * 1024 || ! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['csv' => 'Gunakan CSV UTF-8 maksimal 512 KB.']);
        }
        $lines = preg_split('/\r\n|\n|\r/', preg_replace('/^\xEF\xBB\xBF/', '', $content));
        $header = array_shift($lines);
        $cols = ['kode_rumah', 'kode_keluarga', 'kepala_keluarga', 'nama_anggota', 'hubungan'];
        $delimiter = null;
        foreach ([',', ';'] as $d) {
            if ($header === implode($d, $cols) || $header === '"'.implode('"'.$d.'"', $cols).'"') {
                $delimiter = $d;
            }
        }
        if (! $delimiter) {
            throw ValidationException::withMessages(['csv' => 'Header tidak sesuai. Unduh template impor keluarga.']);
        }
        $field = '(?:"(?:[^"]|"")*"|[^"'.preg_quote($delimiter, '~').']*)';
        $pattern = '~^'.$field.str_repeat(preg_quote($delimiter, '~').$field, 4).'$~D';
        $families = [];
        $errors = [];
        $count = 0;
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (++$count > 500) {
                throw ValidationException::withMessages(['csv' => 'Maksimal 500 baris per file.']);
            }
            $number = $i + 2;
            $bad = fn ($reason) => ['line' => $number, 'reason' => $reason];
            if (strlen($line) > 2048 || ! preg_match($pattern, $line)) {
                $errors[] = $bad('Format lima kolom tidak valid.');

                continue;
            }
            [$house,$code,$head,$name,$relation] = array_map('trim', str_getcsv($line, $delimiter, '"', ''));
            if (! $house || ! $code || ! $head || mb_strlen($house) > 64 || mb_strlen($code) > 64 || mb_strlen($head) > 120 || mb_strlen($name) > 120 || preg_match('/[\x00-\x1F\x7F]/', $house.$code.$head.$name.$relation) || count(array_filter([$house, $code, $head, $name], fn ($v) => preg_match('/^[=+@-]/', $v)))) {
                $errors[] = $bad('Kode/nama tidak valid, karakter kontrol atau rumus ditolak.');

                continue;
            }
            if (($name === '') !== ($relation === '') || ($name !== '' && ! array_key_exists($relation, FamilyController::RELATIONS))) {
                $errors[] = $bad('Nama anggota dan hubungan harus terisi bersama dengan pilihan yang valid.');

                continue;
            }
            $key = mb_strtolower($code);
            if (! isset($families[$key])) {
                $families[$key] = ['line' => $number, 'house' => $house, 'code' => $code, 'head' => $head, 'members' => [], 'empty' => false];
            }
            $f = &$families[$key];
            if ($f['house'] !== $house || $f['code'] !== $code || $f['head'] !== $head) {
                $errors[] = $bad('Kode keluarga berulang dengan rumah atau kepala keluarga berbeda.');
                unset($f);

                continue;
            }
            if ($name === '') {
                if ($f['empty'] || $f['members']) {
                    $errors[] = $bad('Baris keluarga tanpa anggota duplikat atau bercampur dengan daftar anggota.');
                } else {
                    $f['empty'] = true;
                }
            } else {
                $mk = mb_strtolower($name);
                if ($f['empty'] || isset($f['members'][$mk]) || $mk === mb_strtolower($head)) {
                    $errors[] = $bad('Nama anggota berulang, sama dengan kepala, atau bercampur dengan baris kosong. Masukkan kasus nama sama secara manual.');
                } else {
                    $f['members'][$mk] = ['name' => $name, 'relationship' => $relation];
                }
            }
            unset($f);
        }
        if (! $count) {
            throw ValidationException::withMessages(['csv' => 'CSV kosong.']);
        }
        foreach ($families as &$f) {
            $f['members'] = array_values($f['members']);
            unset($f['empty']);
        }unset($f);

        return ['families' => array_values($families), 'errors' => $errors];
    }
}
