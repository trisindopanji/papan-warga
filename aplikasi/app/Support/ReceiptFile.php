<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ReceiptFile
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

    public static function validate(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $size = $file->getSize();
        if (! $path || ! $size || $size > self::MAX_BYTES) {
            throw self::invalid();
        }
        $mime = $file->getMimeType();
        if (! isset(self::TYPES[$mime])) {
            throw self::invalid();
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension !== self::TYPES[$mime] && ! ($mime === 'image/jpeg' && $extension === 'jpeg')) {
            throw self::invalid();
        }
        if ($mime === 'application/pdf') {
            $head = file_get_contents($path, false, null, 0, 8);
            $tail = file_get_contents($path, false, null, max(0, $size - 2048), min(2048, $size));
            if (! is_string($head) || ! str_starts_with($head, '%PDF-') || ! is_string($tail) || ! preg_match('/%%EOF[\x00\x09\x0a\x0c\x0d\x20]*\z/D', $tail)) {
                throw self::invalid();
            }
        } else {
            $image = @getimagesize($path);
            if (! $image || $image['mime'] !== $mime || $image[0] < 1 || $image[1] < 1 || $image[0] > 12000 || $image[1] > 12000 || $image[0] * $image[1] > 40000000) {
                throw self::invalid();
            }
        }

        return ['mime' => $mime, 'bytes' => (int) $size, 'sha256' => hash_file('sha256', $path)];
    }

    public static function save(UploadedFile $file, string $key): void
    {
        $stream = fopen($file->getRealPath(), 'rb');
        if (! $stream) {
            throw self::invalid();
        }
        try {
            if (! Storage::disk('dues_receipts')->put($key, $stream)) {
                throw new \RuntimeException('Receipt storage failed.');
            }
        } finally {
            fclose($stream);
        }
    }

    public static function download(object $receipt)
    {
        $disk = Storage::disk('dues_receipts');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $receipt->storage_key) && isset(self::TYPES[$receipt->mime]), 404);
        abort_unless($disk->exists($receipt->storage_key), 404);
        $path = $disk->path($receipt->storage_key);
        abort_unless(filesize($path) === (int) $receipt->bytes && hash_equals($receipt->sha256, hash_file('sha256', $path)), 409, 'Berkas tidak sesuai catatan integritas. Hubungi pengurus.');

        return response()->download($path, 'bukti-iuran-'.$receipt->payment_id.'.'.self::TYPES[$receipt->mime], [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }

    private static function invalid(): ValidationException
    {
        return ValidationException::withMessages(['receipt' => 'Gunakan JPG, PNG atau PDF asli yang valid, maksimal 5 MB.']);
    }
}
