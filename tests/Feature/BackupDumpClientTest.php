<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The backup works with MySQL's mysqldump and with MariaDB's (Hostinger), which has no --set-gtid-purged option. */
class BackupDumpClientTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/portfolio-dump-client-'.uniqid();
        mkdir($this->dir.'/backups', 0700, true);
        config(['portfolio.backup_path' => $this->dir.'/backups']);
        config(['database.connections.migrate' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3306',
            'database' => 'portfolio', 'username' => 'portfolio', 'password' => 'secret', 'unix_socket' => '']]);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    /** A stand-in mysqldump that records its arguments and, like the real clients, refuses unknown options. */
    private function fakeDump(bool $knowsGtid): string
    {
        $bin = $this->dir.'/mysqldump';
        $help = $knowsGtid ? 'echo "  --set-gtid-purged[=name]"' : 'echo "  --single-transaction"';
        file_put_contents($bin, "#!/bin/bash\nif [ \"\$1\" = --help ]; then {$help}; exit 0; fi\n"
            .'echo "$@" > '.escapeshellarg($this->dir.'/args')."\n"
            .($knowsGtid ? '' : "for a in \"\$@\"; do [[ \$a == --set-gtid-purged* ]] && { echo \"mysqldump: unknown variable 'set-gtid-purged=OFF'\" >&2; exit 7; }; done\n")
            ."for i in \$(seq 1 300); do echo \"INSERT INTO t VALUES (\$i, '\$RANDOM\$RANDOM');\"; done\n");
        chmod($bin, 0755);

        return $bin;
    }

    public function test_mariadb_client_backs_up_without_the_gtid_option(): void
    {
        config(['portfolio.mysqldump' => $this->fakeDump(knowsGtid: false)]);

        $this->assertSame(0, Artisan::call('portfolio:backup', ['--no-media' => true]), Artisan::output());
        $this->assertCount(1, glob($this->dir.'/backups/db-portfolio-*.sql.gz'));
        $this->assertStringNotContainsString('gtid', file_get_contents($this->dir.'/args'));
    }

    public function test_mysql_client_still_gets_the_gtid_option(): void
    {
        config(['portfolio.mysqldump' => $this->fakeDump(knowsGtid: true)]);

        $this->assertSame(0, Artisan::call('portfolio:backup', ['--no-media' => true]), Artisan::output());
        $this->assertStringContainsString('--set-gtid-purged=OFF', file_get_contents($this->dir.'/args'));
    }
}
