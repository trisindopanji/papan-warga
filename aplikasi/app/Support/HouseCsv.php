<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class HouseCsv
{
    public static function parse(string $content): array
    {
        if (strlen($content) > 512 * 1024 || ! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['csv' => 'Gunakan file CSV UTF-8 maksimal 512 KB.']);
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\n|\r/', $content);
        $header = array_shift($lines);
        if (in_array($header, ['kode_rumah,alamat', '"kode_rumah","alamat"'], true)) {
            $delimiter = ',';
        } elseif (in_array($header, ['kode_rumah;alamat', '"kode_rumah";"alamat"'], true)) {
            $delimiter = ';';
        } else {
            throw ValidationException::withMessages(['csv' => 'Header harus kode_rumah,alamat (atau dipisah titik koma). Unduh template.']);
        }
        $d = preg_quote($delimiter, '~');
        $field = '(?:"(?:[^"]|"")*"|[^"'.$d.']*)';
        $pattern = '~^'.$field.$d.$field.'$~D';
        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $lineNo = $index + 2;
            if (count($rows) + count($errors) >= 500) {
                throw ValidationException::withMessages(['csv' => 'Maksimal 500 baris rumah per file.']);
            }
            if (strlen($line) > 2048 || ! preg_match($pattern, $line)) {
                $errors[] = ['line' => $lineNo, 'reason' => 'Format CSV tidak valid atau jumlah kolom bukan dua.'];

                continue;
            }
            [$code, $address] = array_map('trim', str_getcsv($line, $delimiter, '"', ''));
            $key = mb_strtolower($code);
            if ($code === '' || mb_strlen($code) > 64 || mb_strlen($address) > 255 || preg_match('/[\x00-\x1F\x7F]/', $code.$address) || preg_match('/^[=+@-]/', $code) || preg_match('/^[=+@-]/', $address)) {
                $errors[] = ['line' => $lineNo, 'reason' => 'Kode wajib, maksimum 64 karakter; alamat maksimum 255; rumus dan karakter kontrol ditolak.'];

                continue;
            }
            if (isset($seen[$key])) {
                $errors[] = ['line' => $lineNo, 'reason' => 'Kode rumah duplikat di file, termasuk beda huruf besar/kecil.'];

                continue;
            }
            $seen[$key] = true;
            $rows[] = ['line' => $lineNo, 'code' => $code, 'address' => $address === '' ? null : $address];
        }
        if (! $rows && ! $errors) {
            throw ValidationException::withMessages(['csv' => 'CSV tidak berisi data rumah.']);
        }

        return ['rows' => $rows, 'errors' => $errors];
    }
}
