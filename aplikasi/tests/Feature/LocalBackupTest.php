<?php

namespace Tests\Feature;

use App\Support\LocalBackup;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Tests\TestCase;

class LocalBackupTest extends TestCase
{
    private string $root;

    private string $source;

    private string $receiptRoot;

    private string $key;

    private string $fakeReceipt = 'Bukti pembayaran FIKTIF untuk pengujian backup.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'papan-backup-test-'.Str::uuid();
        mkdir($this->root);
        $this->source = $this->root.DIRECTORY_SEPARATOR.'original.sqlite';
        $this->receiptRoot = $this->root.DIRECTORY_SEPARATOR.'original-receipts';
        mkdir($this->receiptRoot);
        $this->key = str_repeat('a', 64);
        file_put_contents($this->receiptRoot.DIRECTORY_SEPARATOR.$this->key, $this->fakeReceipt);
        $db = new PDO('sqlite:'.$this->source);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec('CREATE TABLE houses (id INTEGER PRIMARY KEY, code TEXT NOT NULL)');
        $db->exec('CREATE TABLE dues_receipts (id INTEGER PRIMARY KEY, house_id INTEGER REFERENCES houses(id), storage_key TEXT UNIQUE, bytes INTEGER, sha256 TEXT)');
        $db->exec("INSERT INTO houses (id,code) VALUES (1,'FIKTIF-01')");
        $statement = $db->prepare('INSERT INTO dues_receipts (house_id,storage_key,bytes,sha256) VALUES (1,?,?,?)');
        $statement->execute([$this->key, strlen($this->fakeReceipt), hash('sha256', $this->fakeReceipt)]);
    }

    protected function tearDown(): void
    {
        // Test-created temporary data only; never recurse into an arbitrary user-provided path.
        if (isset($this->root)) {
            $absolute = realpath($this->root);
            $parent = realpath(sys_get_temp_dir());
            if ($absolute && $parent && dirname($absolute) === $parent && str_starts_with(basename($absolute), 'papan-backup-test-')) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                    if ($entry->isDir() && ! $entry->isLink()) {
                        rmdir($entry->getPathname());
                    } else {
                        unlink($entry->getPathname());
                    }
                }
                rmdir($absolute);
            }
        }
        parent::tearDown();
    }

    public function test_consistent_snapshot_receipt_and_restore_to_separate_path(): void
    {
        $service = new LocalBackup;
        $backup = $this->root.DIRECTORY_SEPARATOR.'backup';
        $restore = $this->root.DIRECTORY_SEPARATOR.'restored';
        $result = $service->create($this->source, $this->receiptRoot, $backup);
        $this->assertSame(1, $result['receipt_count']);
        $this->assertFileExists($backup.DIRECTORY_SEPARATOR.'manifest.json');
        $this->assertSame(hash('sha256', $this->fakeReceipt), hash_file('sha256', $backup.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$this->key));
        $db = new PDO('sqlite:'.$this->source);
        $db->exec("UPDATE houses SET code='FIKTIF-BARU'");
        $db = null;
        $restored = $service->restoreTest($backup, $restore);
        $this->assertSame(1, $restored['receipt_count']);
        $copy = new PDO('sqlite:'.$restore.DIRECTORY_SEPARATOR.'database.sqlite');
        $this->assertSame('FIKTIF-01', $copy->query('SELECT code FROM houses')->fetchColumn());
        $this->assertSame('ok', $copy->query('PRAGMA integrity_check')->fetchColumn());
        $copy = null;
        $db = new PDO('sqlite:'.$this->source);
        $this->assertSame('FIKTIF-BARU', $db->query('SELECT code FROM houses')->fetchColumn());
        $db = null;
        $this->assertSame($this->fakeReceipt, file_get_contents($restore.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$this->key));
        $this->assertSame($result['database_bytes'], $restored['database_bytes']);
    }

    public function test_tampered_or_missing_receipts_fail_verification(): void
    {
        $service = new LocalBackup;
        $backup = $this->root.DIRECTORY_SEPARATOR.'backup';
        $service->create($this->source, $this->receiptRoot, $backup);
        file_put_contents($backup.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$this->key, 'changed');
        try {
            $service->verify($backup);
            $this->fail('Tampered backup accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Hash', $exception->getMessage());
        }
        $restore = $this->root.DIRECTORY_SEPARATOR.'restore';
        try {
            $service->restoreTest($backup, $restore);
            $this->fail('Tampered backup restored.');
        } catch (RuntimeException) {
            $this->assertDirectoryDoesNotExist($restore);
        }
        unlink($this->receiptRoot.DIRECTORY_SEPARATOR.$this->key);
        $missing = $this->root.DIRECTORY_SEPARATOR.'missing';
        try {
            $service->create($this->source, $this->receiptRoot, $missing);
            $this->fail('Missing source receipt accepted.');
        } catch (RuntimeException) {
            $this->assertFileDoesNotExist($missing.DIRECTORY_SEPARATOR.'manifest.json');
        }
    }

    public function test_existing_destination_and_manifest_mismatch_refused(): void
    {
        $service = new LocalBackup;
        $backup = $this->root.DIRECTORY_SEPARATOR.'backup';
        $service->create($this->source, $this->receiptRoot, $backup);
        $existing = $this->root.DIRECTORY_SEPARATOR.'existing';
        mkdir($existing);
        file_put_contents($existing.DIRECTORY_SEPARATOR.'keep.txt', 'keep');
        try {
            $service->restoreTest($backup, $existing);
            $this->fail('Overwrite allowed.');
        } catch (RuntimeException) {
            $this->assertSame('keep', file_get_contents($existing.DIRECTORY_SEPARATOR.'keep.txt'));
            $this->assertFileDoesNotExist($existing.DIRECTORY_SEPARATOR.'database.sqlite');
        }
        $manifest = $backup.DIRECTORY_SEPARATOR.'manifest.json';
        $data = json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
        $data['receipts'] = [];
        file_put_contents($manifest, json_encode($data, JSON_THROW_ON_ERROR));
        $this->expectException(RuntimeException::class);
        $service->verify($backup);
    }
}
