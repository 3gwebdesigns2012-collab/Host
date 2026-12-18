<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The nightly database dump: it exists, it is compressed, it keeps only the newest files, and it fails loudly. */
final class BackupDatabaseCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/netbill-backup-'.Str::random(10);
        mkdir($this->dir, 0750, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) { @unlink($file); }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_a_dump_is_written_compressed_and_only_the_newest_dumps_are_kept(): void
    {
        $binary = $this->dir.'/fake-mysqldump';
        file_put_contents($binary, "#!/bin/sh\necho '-- fake dump'\necho 'INSERT INTO t VALUES (1);'\n");
        chmod($binary, 0755);
        foreach (['20200101-000000', '20200102-000000', '20200103-000000'] as $stamp) { file_put_contents($this->dir.'/db-'.$stamp.'.sql.gz', 'old'); }

        self::assertSame(0, Artisan::call('platform:backup', ['--binary' => $binary, '--path' => $this->dir, '--keep' => 2]));

        $dumps = glob($this->dir.'/db-*.sql.gz');
        self::assertCount(2, $dumps);
        self::assertFileDoesNotExist($this->dir.'/db-20200101-000000.sql.gz');
        self::assertFileDoesNotExist($this->dir.'/db-20200102-000000.sql.gz');
        $fresh = array_values(array_diff($dumps, [$this->dir.'/db-20200103-000000.sql.gz']));
        self::assertCount(1, $fresh, 'the new dump is kept next to the newest old one');
        $text = (string) gzdecode((string) file_get_contents($fresh[0]));
        self::assertStringContainsString('fake dump', $text);
        self::assertStringContainsString('INSERT INTO t VALUES (1);', $text);
    }

    public function test_only_one_dump_is_written_per_day_unless_forced(): void
    {
        $binary = $this->dir.'/fake-mysqldump';
        file_put_contents($binary, "#!/bin/sh\necho '-- fake dump'\n");
        chmod($binary, 0755);

        self::assertSame(0, Artisan::call('platform:backup', ['--binary' => $binary, '--path' => $this->dir]));
        self::assertCount(1, glob($this->dir.'/db-*.sql.gz'));
        self::assertSame(0, Artisan::call('platform:backup', ['--binary' => $binary, '--path' => $this->dir]));
        self::assertCount(1, glob($this->dir.'/db-*.sql.gz'), 'a second run on the same day writes nothing');
        self::assertStringContainsString('already exists', Artisan::output());

        self::assertSame(0, Artisan::call('platform:backup', ['--binary' => $binary, '--path' => $this->dir, '--force' => true]));
        self::assertCount(2, glob($this->dir.'/db-*.sql.gz'), '--force writes another dump');
    }

    public function test_a_missing_dump_program_is_reported_and_leaves_no_file(): void
    {
        self::assertSame(1, Artisan::call('platform:backup', ['--binary' => $this->dir.'/no-such-program', '--path' => $this->dir]));
        self::assertSame([], glob($this->dir.'/db-*.sql.gz'));
        self::assertStringContainsString('mysqldump failed', Artisan::output());
    }
}
