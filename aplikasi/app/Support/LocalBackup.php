<?php

namespace App\Support;

use PDO;
use RuntimeException;

final class LocalBackup
{
    public function create(string $database, string $receiptRoot, string $destination): array
    {
        $source = $this->checkedFile($database);
        $target = $this->reserveDirectory($destination);
        $db = new PDO('sqlite:'.$source);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('VACUUM INTO '.$db->quote($target.DIRECTORY_SEPARATOR.'database.sqlite'));
        $db = null;
        $snapshot = $target.DIRECTORY_SEPARATOR.'database.sqlite';
        $records = $this->databaseReceipts($snapshot);
        $receiptTarget = $target.DIRECTORY_SEPARATOR.'receipts';
        if (! mkdir($receiptTarget, 0700)) {
            throw new RuntimeException('Folder bukti tidak dapat dibuat.');
        }
        foreach ($records as $key => $record) {
            $from = rtrim($receiptRoot, '/\\').DIRECTORY_SEPARATOR.$key;
            $this->assertFile($from, $record);
            $to = $receiptTarget.DIRECTORY_SEPARATOR.$key;
            if (! copy($from, $to)) {
                throw new RuntimeException('Tidak bisa menyalin bukti.');
            }
            $this->assertFile($to, $record);
        }
        $manifest = [
            'format' => 'papan-warga-local-backup-v1',
            'created_at_utc' => gmdate('c'),
            'database' => $this->metadata($snapshot),
            'receipts' => $records,
        ];
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (file_put_contents($target.DIRECTORY_SEPARATOR.'manifest.json', $json, LOCK_EX) === false) {
            throw new RuntimeException('Manifest tidak dapat ditulis.');
        }

        return $this->verify($target);
    }

    public function verify(string $directory): array
    {
        $root = realpath($directory);
        if (! $root || ! is_dir($root) || is_link($directory)) {
            throw new RuntimeException('Folder backup tidak ditemukan atau tidak sah.');
        }
        $manifestFile = $this->checkedFile($root.DIRECTORY_SEPARATOR.'manifest.json');
        if (filesize($manifestFile) > 32 * 1024 * 1024) {
            throw new RuntimeException('Manifest terlalu besar.');
        }
        $manifest = json_decode(file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== 'papan-warga-local-backup-v1' || ! is_array($manifest['database'] ?? null) || ! is_array($manifest['receipts'] ?? null)) {
            throw new RuntimeException('Manifest tidak sesuai format backup.');
        }
        $snapshot = $root.DIRECTORY_SEPARATOR.'database.sqlite';
        $this->assertFile($snapshot, $manifest['database']);
        $records = $this->databaseReceipts($snapshot);
        // Manifest must independently agree with the attachment ledger inside the database.
        $claimed = $manifest['receipts'];
        ksort($records);
        ksort($claimed);
        if ($records !== $claimed) {
            throw new RuntimeException('Daftar bukti manifest tidak cocok dengan database.');
        }
        $directory = $root.DIRECTORY_SEPARATOR.'receipts';
        if (! is_dir($directory) || is_link($directory)) {
            throw new RuntimeException('Folder bukti backup tidak sah.');
        }
        $files = array_values(array_diff(scandir($directory), ['.', '..']));
        sort($files, SORT_STRING);
        if ($files !== array_keys($records)) {
            throw new RuntimeException('Folder bukti berisi file hilang atau tidak dikenal.');
        }
        foreach ($records as $key => $record) {
            $this->assertFile($directory.DIRECTORY_SEPARATOR.$key, $record);
        }

        return ['path' => $root, 'database_bytes' => (int) $manifest['database']['bytes'], 'receipt_count' => count($records), 'created_at_utc' => $manifest['created_at_utc'] ?? null];
    }

    public function restoreTest(string $backup, string $destination): array
    {
        $verified = $this->verify($backup);
        $source = $verified['path'];
        $target = $this->reserveDirectory($destination);
        if (! mkdir($target.DIRECTORY_SEPARATOR.'receipts', 0700)) {
            throw new RuntimeException('Folder uji bukti gagal dibuat.');
        }
        foreach (['database.sqlite', 'manifest.json'] as $name) {
            if (! copy($source.DIRECTORY_SEPARATOR.$name, $target.DIRECTORY_SEPARATOR.$name)) {
                throw new RuntimeException('Salinan uji pemulihan gagal.');
            }
        }
        $records = $this->databaseReceipts($target.DIRECTORY_SEPARATOR.'database.sqlite');
        foreach ($records as $key => $record) {
            $from = $source.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$key;
            $this->assertFile($from, $record);
            if (! copy($from, $target.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$key)) {
                throw new RuntimeException('Salinan bukti uji gagal.');
            }
        }

        return $this->verify($target);
    }

    private function databaseReceipts(string $snapshot): array
    {
        $file = $this->checkedFile($snapshot);
        $db = new PDO('sqlite:'.$file);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA query_only = ON');
        if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $db->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC) !== false) {
            throw new RuntimeException('Integritas database atau relasi gagal.');
        }
        if (! $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='dues_receipts'")->fetchColumn()) {
            throw new RuntimeException('Schema database belum siap untuk backup terpadu.');
        }
        // Information attachments are stored in the database itself and included in the snapshot.
        // Reject a backup if any retained content has already been corrupted.
        if ($db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='info_attachments'")->fetchColumn()) {
            foreach ($db->query('SELECT bytes, sha256, content_base64 FROM info_attachments') as $row) {
                $content = base64_decode($row['content_base64'], true);
                if ($content === false || (int) $row['bytes'] < 1 || (int) $row['bytes'] > 1048576 || strlen($content) !== (int) $row['bytes'] || ! hash_equals($row['sha256'], hash('sha256', $content))) {
                    throw new RuntimeException('Integritas lampiran informasi gagal.');
                }
            }
        }
        if ($db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='community_logos'")->fetchColumn()) {
            foreach ($db->query('SELECT bytes, sha256, content_base64 FROM community_logos') as $row) {
                $content = base64_decode($row['content_base64'], true);
                if ($content === false || (int) $row['bytes'] < 1 || (int) $row['bytes'] > 524288 || strlen($content) !== (int) $row['bytes'] || ! hash_equals($row['sha256'], hash('sha256', $content))) {
                    throw new RuntimeException('Integritas logo lingkungan gagal.');
                }
            }
        }
        $records = [];
        foreach ($db->query('SELECT storage_key, bytes, sha256 FROM dues_receipts')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = $row['storage_key'];
            if (! is_string($key) || ! preg_match('/^[a-f0-9]{64}$/D', $key) || ! is_string($row['sha256']) || ! preg_match('/^[a-f0-9]{64}$/D', $row['sha256']) || (int) $row['bytes'] < 1) {
                throw new RuntimeException('Metadata bukti tidak sah.');
            }
            $records[$key] = ['bytes' => (int) $row['bytes'], 'sha256' => $row['sha256']];
        }

        return $records;
    }

    private function reserveDirectory(string $path): string
    {
        $parent = realpath(dirname($path));
        $name = basename($path);
        if (! $parent || ! is_dir($parent) || $name === '' || in_array($name, ['.', '..'], true)) {
            throw new RuntimeException('Gunakan path folder baru dengan induk yang sudah ada.');
        }
        $parentNormalized = strtolower(str_replace('\\', '/', $parent));
        $project = strtolower(str_replace('\\', '/', dirname(realpath(base_path()))));
        // Backups contain private data, and must not be placed inside the application tree.
        if ($parentNormalized === $project || str_starts_with($parentNormalized, $project.'/')) {
            throw new RuntimeException('Simpan backup di luar direktori aplikasi.');
        }
        $target = $parent.DIRECTORY_SEPARATOR.$name;
        if (file_exists($target) || is_link($target) || ! mkdir($target, 0700)) {
            throw new RuntimeException('Folder tujuan harus benar-benar baru; tidak menimpa data.');
        }

        return $target;
    }

    private function checkedFile(string $path): string
    {
        $real = realpath($path);
        if (! $real || ! is_file($real) || is_link($path) || ! is_readable($real)) {
            throw new RuntimeException('File backup/bukti tidak ditemukan atau tidak dapat dibaca.');
        }

        return $real;
    }

    private function metadata(string $file): array
    {
        $file = $this->checkedFile($file);
        $bytes = filesize($file);
        $digest = hash_file('sha256', $file);
        if ($bytes === false || $digest === false) {
            throw new RuntimeException('File tidak dapat diperiksa.');
        }

        return ['bytes' => $bytes, 'sha256' => $digest];
    }

    private function assertFile(string $file, array $expected): void
    {
        if (! is_int($expected['bytes'] ?? null) || ! is_string($expected['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $expected['sha256']) || $this->metadata($file) !== $expected) {
            throw new RuntimeException('Hash atau ukuran berkas tidak cocok.');
        }
    }
}
