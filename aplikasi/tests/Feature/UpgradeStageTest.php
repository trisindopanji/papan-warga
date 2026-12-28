<?php

namespace Tests\Feature;

use App\Support\LocalBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class UpgradeStageTest extends TestCase
{
    private string $root;

    private string $source;

    private string $receiptRoot;

    private string $backup;

    private string $receiptKey;

    private string $receipt = 'BUKTI FIKTIF - latihan upgrade';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'papan-stage-test-'.Str::uuid();
        mkdir($this->root, 0700);
        $this->source = $this->root.DIRECTORY_SEPARATOR.'alpha1.sqlite';
        touch($this->source);
        $this->receiptRoot = $this->root.DIRECTORY_SEPARATOR.'old-receipts';
        mkdir($this->receiptRoot, 0700);
        $this->backup = $this->root.DIRECTORY_SEPARATOR.'backup';
        $this->receiptKey = str_repeat('b', 64);
        file_put_contents($this->receiptRoot.DIRECTORY_SEPARATOR.$this->receiptKey, $this->receipt);

        // Run the actual migration files as present in alpha.1, not down-migrations.
        $paths = array_filter(glob(database_path('migrations/*.php')), fn ($path) => basename($path) <= '2026_12_27_000018_create_camera_access.php');
        sort($paths);
        $arguments = [PHP_BINARY, base_path('artisan'), 'migrate', '--no-interaction', '--realpath'];
        foreach ($paths as $path) {
            $arguments[] = '--path='.$path;
        }
        $process = new Process($arguments, base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->source,
            'DB_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'APP_CONFIG_CACHE' => 'bootstrap/cache/papan-test-'.Str::uuid().'.php',
            'APP_KEY' => config('app.key'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'PAPAN_PUSH_ENABLED' => 'false',
            'LOG_CHANNEL' => 'stderr',
        ], null, 120);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        $db = new PDO('sqlite:'.$this->source);
        $db->exec('PRAGMA foreign_keys=ON');
        $db->exec("INSERT INTO communities (id,name) VALUES (1,'RT FIKTIF')");
        $statement = $db->prepare("INSERT INTO users (id,name,email,password,community_id,role) VALUES (1,'Admin Fiktif','uji@example.test',?,1,'admin')");
        $statement->execute([password_hash('latihan-hanya-uji', PASSWORD_BCRYPT)]);
        $db->exec("INSERT INTO houses (id,community_id,code) VALUES (1,1,'A-FIKTIF')");
        $db->exec("INSERT INTO families (id,community_id,house_id,code,head_name) VALUES (1,1,1,'KK-FIKTIF','Kepala Fiktif')");
        $db->exec("INSERT INTO family_members (id,family_id,name,relationship) VALUES (1,1,'Anggota Fiktif','anak')");
        $db->exec("INSERT INTO dues_bills (id,community_id,house_id,period,kind,amount,paid_amount,created_by) VALUES (1,1,1,'2026-12','Latihan',10000,10000,1)");
        $db->exec("INSERT INTO dues_payments (id,community_id,bill_id,submitted_by,submission_key,amount,method,payment_date,status) VALUES (1,1,1,1,'00000000-0000-0000-0000-000000000001',10000,'transfer','2026-12-20','verified')");
        $db->exec("INSERT INTO cash_entries (id,community_id,payment_id,direction,source,amount,entry_date,recorded_by,created_at) VALUES (1,1,1,'income','dues',10000,'2026-12-20',1,'2026-12-20 00:00:00')");
        $statement = $db->prepare("INSERT INTO dues_receipts (id,community_id,payment_id,uploaded_by,storage_key,mime,bytes,sha256,created_at) VALUES (1,1,1,1,?,'application/pdf',?,?,'2026-12-20 00:00:00')");
        $statement->execute([$this->receiptKey, strlen($this->receipt), hash('sha256', $this->receipt)]);
        $this->assertSame(24, (int) $db->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
        $db = null;
        (new LocalBackup)->create($this->source, $this->receiptRoot, $this->backup);
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            $absolute = realpath($this->root);
            $parent = realpath(sys_get_temp_dir());
            if ($absolute && $parent && dirname($absolute) === $parent && str_starts_with(basename($absolute), 'papan-stage-test-')) {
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

    public function test_alpha1_data_and_receipts_preserved_in_migrated_copy_and_verified_snapshot(): void
    {
        $stage = $this->root.DIRECTORY_SEPARATOR.'stage';
        $sourceHash = hash_file('sha256', $this->source);
        $backupHash = hash_file('sha256', $this->backup.DIRECTORY_SEPARATOR.'database.sqlite');
        $this->assertSame(0, Artisan::call('papan:upgrade-stage', ['backup' => $this->backup, 'destination' => $stage]), Artisan::output());

        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame($sourceHash, hash_file('sha256', $this->source));
        $this->assertSame($backupHash, hash_file('sha256', $this->backup.DIRECTORY_SEPARATOR.'database.sqlite'));
        $this->assertFileDoesNotExist($stage.DIRECTORY_SEPARATOR.'manifest.json');
        $this->assertFileExists($stage.DIRECTORY_SEPARATOR.'source-manifest.json');
        $report = json_decode(file_get_contents($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json'), true);
        $this->assertSame('staging-verified-not-deployed', $report['status']);
        $this->assertSame(24, $report['source_migrations']);
        $this->assertGreaterThan(24, $report['target_migrations']);
        $this->assertSame(1, $report['receipt_count']);

        $db = new PDO('sqlite:'.$stage.DIRECTORY_SEPARATOR.'database.sqlite');
        $this->assertSame($report['target_migrations'], (int) $db->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
        foreach (['cash_proposals', 'cash_periods', 'info_attachments', 'community_logos'] as $table) {
            $this->assertSame($table, $db->query("SELECT name FROM sqlite_master WHERE name='".$table."'")->fetchColumn());
        }
        $this->assertSame('RT FIKTIF', $db->query('SELECT name FROM communities')->fetchColumn());
        $this->assertNull($db->query('SELECT cash_approval_enabled_at FROM communities')->fetchColumn());
        $this->assertSame('A-FIKTIF', $db->query('SELECT code FROM houses')->fetchColumn());
        $this->assertSame('KK-FIKTIF', $db->query('SELECT code FROM families')->fetchColumn());
        $this->assertSame('Anggota Fiktif', $db->query('SELECT name FROM family_members')->fetchColumn());
        $this->assertSame('Admin Fiktif', $db->query('SELECT name FROM users')->fetchColumn());
        $this->assertTrue(password_verify('latihan-hanya-uji', $db->query('SELECT password FROM users')->fetchColumn()));
        $this->assertSame(10000, (int) $db->query('SELECT amount FROM cash_entries')->fetchColumn());
        $this->assertSame(10000, (int) $db->query('SELECT paid_amount FROM dues_bills')->fetchColumn());
        $this->assertSame('ok', $db->query('PRAGMA integrity_check')->fetchColumn());
        $this->assertSame(hash('sha256', $this->receipt), hash_file('sha256', $stage.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$this->receiptKey));
        $db = null;

        $this->assertSame(1, (new LocalBackup)->verify($stage.DIRECTORY_SEPARATOR.'verified-after')['receipt_count']);
        $this->assertSame(1, (new LocalBackup)->verify($this->backup)['receipt_count']);
        $this->assertSame(1, Artisan::call('papan:upgrade-stage', ['backup' => $this->backup, 'destination' => $stage]));
        $this->assertSame($report, json_decode(file_get_contents($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json'), true));
    }

    public function test_tampered_backup_and_wrong_connection_fail_without_overwriting(): void
    {
        $stage = $this->root.DIRECTORY_SEPARATOR.'stage';
        (new LocalBackup)->restoreTest($this->backup, $stage);
        $hash = hash_file('sha256', $stage.DIRECTORY_SEPARATOR.'database.sqlite');
        $this->assertSame(1, Artisan::call('papan:upgrade-stage', ['backup' => $this->backup, 'destination' => $stage, '--apply-copy' => true]));
        $this->assertSame($hash, hash_file('sha256', $stage.DIRECTORY_SEPARATOR.'database.sqlite'));
        $this->assertFileDoesNotExist($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json');
        $this->assertFileExists($stage.DIRECTORY_SEPARATOR.'manifest.json');

        file_put_contents($this->backup.DIRECTORY_SEPARATOR.'receipts'.DIRECTORY_SEPARATOR.$this->receiptKey, 'tampered');
        $newStage = $this->root.DIRECTORY_SEPARATOR.'tampered';
        $this->assertSame(1, Artisan::call('papan:upgrade-stage', ['backup' => $this->backup, 'destination' => $newStage]));
        $this->assertDirectoryDoesNotExist($newStage);
    }

    public function test_doctor_failure_does_not_mark_candidate_ready(): void
    {
        $db = new PDO('sqlite:'.$this->source);
        $db->exec('UPDATE users SET staff_enabled=0 WHERE id=1');
        $db = null;
        $disabledBackup = $this->root.DIRECTORY_SEPARATOR.'disabled-backup';
        (new LocalBackup)->create($this->source, $this->receiptRoot, $disabledBackup);
        $stage = $this->root.DIRECTORY_SEPARATOR.'disabled-stage';
        $hash = hash_file('sha256', $disabledBackup.DIRECTORY_SEPARATOR.'database.sqlite');
        $this->assertSame(1, Artisan::call('papan:upgrade-stage', ['backup' => $disabledBackup, 'destination' => $stage]));
        $this->assertFileDoesNotExist($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json');
        $this->assertDirectoryDoesNotExist($stage.DIRECTORY_SEPARATOR.'verified-after');
        $this->assertSame($hash, hash_file('sha256', $disabledBackup.DIRECTORY_SEPARATOR.'database.sqlite'));
    }

    public function test_future_migration_history_is_refused(): void
    {
        $db = new PDO('sqlite:'.$this->source);
        $db->exec("INSERT INTO migrations (migration,batch) VALUES ('2099_01_01_future',2)");
        $db = null;
        $futureBackup = $this->root.DIRECTORY_SEPARATOR.'future-backup';
        (new LocalBackup)->create($this->source, $this->receiptRoot, $futureBackup);
        $stage = $this->root.DIRECTORY_SEPARATOR.'future-stage';
        $this->assertSame(1, Artisan::call('papan:upgrade-stage', ['backup' => $futureBackup, 'destination' => $stage]));
        $this->assertFileDoesNotExist($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json');
        $this->assertSame(hash_file('sha256', $futureBackup.DIRECTORY_SEPARATOR.'database.sqlite'), hash_file('sha256', $stage.DIRECTORY_SEPARATOR.'database.sqlite'));
    }
}
