<?php

declare(strict_types=1);

namespace DbTools\Tests\Command;

use DbTools\Command\VerifyCommand;
use DbTools\Config\Profile;
use DbTools\Config\ProfilesConfig;
use DbTools\Service\BackupServiceInterface;
use DbTools\Service\NullBackupService;
use DbTools\Service\NullBinlogService;
use DbTools\Service\NullCleanService;
use DbTools\Service\NullCollationService;
use DbTools\Service\NullExportService;
use DbTools\Service\NullImportService;
use DbTools\Service\NullMysqlcheckService;
use DbTools\Service\NullPitrInfoService;
use DbTools\Service\NullPitrRestoreService;
use DbTools\Service\NullRestoreService;
use DbTools\Service\NullSizeService;
use DbTools\Service\RuntimeInterface;
use DbTools\Service\VerifyServiceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class VerifyCommandTest extends TestCase
{
    /** @var object{options: array<string,mixed>|null}&VerifyServiceInterface */
    private VerifyServiceInterface $service;

    protected function setUp(): void
    {
        putenv('DBTOOLS_PASSWORD');
        putenv('DBTOOLS_PROFILE');
        $this->service = new class implements VerifyServiceInterface {
            /** @var array<string,mixed>|null */
            public ?array $options = null;
            public function verify(array $options): void
            {
                $this->options = $options;
            }
        };
    }

    protected function tearDown(): void
    {
        putenv('DBTOOLS_PASSWORD');
        putenv('DBTOOLS_PROFILE');
    }

    public function testUsesTheProfilePasswordWhenNoneIsGiven(): void
    {
        $this->verify(['target' => '/tmp/a.sql.zst.gpg'], $this->profiles());

        $this->assertSame('app-secret', $this->service->options['db_password'] ?? null);
    }

    public function testNamedProfileWins(): void
    {
        $this->verify(['target' => '/tmp/a.sql.zst.gpg', '--profile' => 'other'], $this->profiles());

        $this->assertSame('other-secret', $this->service->options['db_password'] ?? null);
    }

    public function testEnvironmentPasswordBeatsTheProfile(): void
    {
        putenv('DBTOOLS_PASSWORD=env-secret');

        $this->verify(['target' => '/tmp/a.sql.zst.gpg'], $this->profiles());

        $this->assertSame('env-secret', $this->service->options['db_password'] ?? null);
    }

    public function testGivenPasswordBeatsEverything(): void
    {
        putenv('DBTOOLS_PASSWORD=env-secret');

        $this->verify(['target' => '/tmp/a.sql.zst.gpg', '--db-password' => 'typed'], $this->profiles());

        $this->assertSame('typed', $this->service->options['db_password'] ?? null);
    }

    public function testNoProfilesMeansNoPassword(): void
    {
        $this->verify(['target' => '/tmp/a.sql.zst.gpg'], null);

        $this->assertNull($this->service->options['db_password'] ?? null);
    }

    private function profiles(): ProfilesConfig
    {
        return new ProfilesConfig([
            'app' => new Profile('app', 'localhost', 3306, 'app', 'u', 'app-secret', null, null, null, null, null),
            'other' => new Profile('other', 'localhost', 3306, 'other', 'u', 'other-secret', null, null, null, null, null),
        ], 'app');
    }

    /**
     * @param array<string,mixed> $input
     */
    private function verify(array $input, ?ProfilesConfig $config): void
    {
        $runtime = new class($this->service) implements RuntimeInterface {
            public function __construct(private VerifyServiceInterface $verify) {}
            public function backupService(): BackupServiceInterface { return new NullBackupService(); }
            public function restoreService(): NullRestoreService { return new NullRestoreService(); }
            public function verifyService(): VerifyServiceInterface { return $this->verify; }
            public function collationService(): NullCollationService { return new NullCollationService(); }
            public function exportService(): NullExportService { return new NullExportService(); }
            public function cleanService(): NullCleanService { return new NullCleanService(); }
            public function pitrInfoService(): NullPitrInfoService { return new NullPitrInfoService(); }
            public function pitrRestoreService(): NullPitrRestoreService { return new NullPitrRestoreService(); }
            public function binlogService(): NullBinlogService { return new NullBinlogService(); }
            public function sizeService(): NullSizeService { return new NullSizeService(); }
            public function importService(): NullImportService { return new NullImportService(); }
            public function mysqlcheckService(): NullMysqlcheckService { return new NullMysqlcheckService(); }
        };

        $tester = new CommandTester(new VerifyCommand($runtime, $config));
        $this->assertSame(0, $tester->execute($input));
    }
}
