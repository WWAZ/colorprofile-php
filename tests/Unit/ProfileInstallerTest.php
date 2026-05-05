<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use wwaz\Colorprofile\ColorprofileException;
use wwaz\Colorprofile\Console\ColorprofileCommand;
use wwaz\Colorprofile\ProfileInstaller;
use wwaz\Colorprofile\ProfileManifest;

final class ProfileInstallerTest extends TestCase
{
    private static string $fixturesDir;

    private static string $miniZipPath;

    private static string $miniZipSha256;

    public static function setUpBeforeClass(): void
    {
        self::$fixturesDir = dirname(__DIR__) . '/fixtures';
        self::$miniZipPath = self::$fixturesDir . '/registry-mini.zip';
        self::$miniZipSha256 = hash_file('sha256', self::$miniZipPath);
    }

    public function testInstallRegistryProfileFromFileZip(): void
    {
        $base = sys_get_temp_dir() . '/wwaz_cp_install_' . bin2hex(random_bytes(4));
        mkdir($base . '/rgb', 0755, true);
        mkdir($base . '/cmyk', 0755, true);

        $manifestPath = $base . '/manifest.json';
        $zipUrl = 'file://' . self::$miniZipPath;
        $manifest = [
            'version' => 1,
            'profiles' => [
                [
                    'name' => 'MiniFixture',
                    'space' => 'rgb',
                    'source' => 'TestFixture',
                    'kind' => 'zip',
                    'archiveUrl' => $zipUrl,
                    'fileInArchive' => 'zip_content/inner/MINI.icc',
                    'sha256' => self::$miniZipSha256,
                    'licenseUrl' => 'https://example.invalid/license',
                    'licenseSummary' => 'Test fixture only.',
                    'redistributable' => true,
                    'safeForBatchInstall' => true,
                ],
            ],
        ];
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        putenv('COLORPROFILE_PROFILES_DIR=' . $base);
        $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;

        $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
        $r = $installer->installRegistryProfile('MiniFixture', false, ProfileInstaller::defaultProfileBaseDir());

        $this->assertFileExists($r['installed']);
        $this->assertFileExists($r['license']);
        $this->assertStringEndsWith('MiniFixture.icc', $r['installed']);
        $json = json_decode((string) file_get_contents($r['license']), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('registry', $json['sourceType']);

        $this->rrmdir($base);
        putenv('COLORPROFILE_PROFILES_DIR');
        unset($_ENV['COLORPROFILE_PROFILES_DIR']);
    }

    public function testRegistryShaMismatchThrows(): void
    {
        $this->expectException(ColorprofileException::class);

        $base = sys_get_temp_dir() . '/wwaz_cp_bad_' . bin2hex(random_bytes(4));
        mkdir($base . '/rgb', 0755, true);
        mkdir($base . '/cmyk', 0755, true);
        $manifestPath = $base . '/manifest.json';
        $zipUrl = 'file://' . self::$miniZipPath;
        $manifest = [
            'version' => 1,
            'profiles' => [
                [
                    'name' => 'Bad',
                    'space' => 'rgb',
                    'source' => 'TestFixture',
                    'kind' => 'zip',
                    'archiveUrl' => $zipUrl,
                    'fileInArchive' => 'zip_content/inner/MINI.icc',
                    'sha256' => str_repeat('0', 64),
                    'licenseUrl' => 'https://example.invalid/license',
                    'licenseSummary' => 'Test fixture only.',
                    'redistributable' => true,
                    'safeForBatchInstall' => true,
                ],
            ],
        ];
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
        putenv('COLORPROFILE_PROFILES_DIR=' . $base);
        $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;

        try {
            $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
            $installer->installRegistryProfile('Bad', false, ProfileInstaller::defaultProfileBaseDir());
        } finally {
            $this->rrmdir($base);
            putenv('COLORPROFILE_PROFILES_DIR');
            unset($_ENV['COLORPROFILE_PROFILES_DIR']);
        }
    }

    public function testInstallAllRejectsForce(): void
    {
        $this->expectException(ColorprofileException::class);
        $installer = new ProfileInstaller(new ProfileManifest());
        $installer->installAllSafeForBatch(true);
    }

    public function testInstallAllSkipsWhenIccAndLicenseExist(): void
    {
        $base = sys_get_temp_dir() . '/wwaz_cp_batchskip_' . bin2hex(random_bytes(4));
        mkdir($base . '/rgb', 0755, true);
        mkdir($base . '/cmyk', 0755, true);

        $manifestPath = $base . '/manifest.json';
        $zipUrl = 'file://' . self::$miniZipPath;
        $manifest = [
            'version' => 1,
            'profiles' => [
                [
                    'name' => 'MiniFixture',
                    'space' => 'rgb',
                    'source' => 'TestFixture',
                    'kind' => 'zip',
                    'archiveUrl' => $zipUrl,
                    'fileInArchive' => 'zip_content/inner/MINI.icc',
                    'sha256' => self::$miniZipSha256,
                    'licenseUrl' => 'https://example.invalid/license',
                    'licenseSummary' => 'Test fixture only.',
                    'redistributable' => true,
                    'safeForBatchInstall' => true,
                ],
            ],
        ];
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        putenv('COLORPROFILE_PROFILES_DIR=' . $base);
        $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;

        try {
            $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
            $first = iterator_to_array($installer->installAllSafeForBatch(false, ProfileInstaller::defaultProfileBaseDir()), false);
            $this->assertCount(1, $first);
            $this->assertSame('installed', $first[0]['status']);

            $second = iterator_to_array($installer->installAllSafeForBatch(false, ProfileInstaller::defaultProfileBaseDir()), false);
            $this->assertCount(1, $second);
            $this->assertSame('skipped', $second[0]['status']);
        } finally {
            $this->rrmdir($base);
            putenv('COLORPROFILE_PROFILES_DIR');
            unset($_ENV['COLORPROFILE_PROFILES_DIR']);
        }
    }

    public function testColorprofileCommandList(): void
    {
        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'list', 'registry']);
        ob_end_clean();
        $this->assertSame(0, $code);
    }

    public function testColorprofileCommandConfigSetGetListUnset(): void
    {
        $configPath = sys_get_temp_dir() . '/wwaz_cp_cli_cfg_' . bin2hex(random_bytes(4)) . '.json';
        $base = sys_get_temp_dir() . '/wwaz_cp_cfgbase_' . bin2hex(random_bytes(4));
        mkdir($base, 0755, true);
        putenv('COLORPROFILE_CONFIG_FILE=' . $configPath);
        $_ENV['COLORPROFILE_CONFIG_FILE'] = $configPath;

        try {
            ob_start();
            $setCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'set', 'profiles-dir', $base]);
            $setOutput = (string) ob_get_clean();
            $this->assertSame(0, $setCode);
            $this->assertStringContainsString('profiles-dir=', $setOutput);

            ob_start();
            $getCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'get', 'profiles-dir']);
            $getOutput = trim((string) ob_get_clean());
            $this->assertSame(0, $getCode);
            $this->assertSame($base, $getOutput);

            ob_start();
            $listCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'list']);
            $listOutput = (string) ob_get_clean();
            $this->assertSame(0, $listCode);
            $this->assertStringContainsString('profiles-dir=' . $base, $listOutput);

            ob_start();
            $unsetCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'unset', 'profiles-dir']);
            ob_end_clean();
            $this->assertSame(0, $unsetCode);
        } finally {
            $this->rrmdir($base);
            @unlink($configPath);
            putenv('COLORPROFILE_CONFIG_FILE');
            unset($_ENV['COLORPROFILE_CONFIG_FILE']);
        }
    }

    public function testColorprofileCommandConfigAddAndRemovePath(): void
    {
        $configPath = sys_get_temp_dir() . '/wwaz_cp_cli_cfg_' . bin2hex(random_bytes(4)) . '.json';
        $baseA = sys_get_temp_dir() . '/wwaz_cp_cfgbase_a_' . bin2hex(random_bytes(4));
        $baseB = sys_get_temp_dir() . '/wwaz_cp_cfgbase_b_' . bin2hex(random_bytes(4));
        mkdir($baseA, 0755, true);
        mkdir($baseB, 0755, true);
        putenv('COLORPROFILE_CONFIG_FILE=' . $configPath);
        $_ENV['COLORPROFILE_CONFIG_FILE'] = $configPath;

        try {
            ob_start();
            $setCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'set', 'profiles-dir', $baseA]);
            ob_end_clean();
            $this->assertSame(0, $setCode);

            ob_start();
            $addCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'add', $baseB]);
            $addOutput = (string) ob_get_clean();
            $this->assertSame(0, $addCode);
            $this->assertStringContainsString('Added', $addOutput);

            ob_start();
            $listCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'list']);
            $listOutput = (string) ob_get_clean();
            $this->assertSame(0, $listCode);
            $this->assertStringContainsString('profiles-dir=' . $baseA . PATH_SEPARATOR . $baseB, $listOutput);

            ob_start();
            $removeCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'remove', $baseB]);
            $removeOutput = (string) ob_get_clean();
            $this->assertSame(0, $removeCode);
            $this->assertStringContainsString('Removed', $removeOutput);

            ob_start();
            $listAfterCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'list']);
            $listAfterOutput = (string) ob_get_clean();
            $this->assertSame(0, $listAfterCode);
            $this->assertStringContainsString('profiles-dir=' . $baseA, $listAfterOutput);
        } finally {
            $this->rrmdir($baseA);
            $this->rrmdir($baseB);
            @unlink($configPath);
            putenv('COLORPROFILE_CONFIG_FILE');
            unset($_ENV['COLORPROFILE_CONFIG_FILE']);
        }
    }

    public function testDefaultProfileBaseDirUsesConfigWhenEnvUnset(): void
    {
        $configPath = sys_get_temp_dir() . '/wwaz_cp_cli_cfg_' . bin2hex(random_bytes(4)) . '.json';
        $base = sys_get_temp_dir() . '/wwaz_cp_cfgbase_' . bin2hex(random_bytes(4));
        file_put_contents($configPath, json_encode(['profiles-dir' => $base], JSON_THROW_ON_ERROR));
        putenv('COLORPROFILE_CONFIG_FILE=' . $configPath);
        $_ENV['COLORPROFILE_CONFIG_FILE'] = $configPath;
        putenv('COLORPROFILE_PROFILES_DIR');
        unset($_ENV['COLORPROFILE_PROFILES_DIR']);

        try {
            $this->assertSame($base, ProfileInstaller::defaultProfileBaseDir());
        } finally {
            @unlink($configPath);
            putenv('COLORPROFILE_CONFIG_FILE');
            unset($_ENV['COLORPROFILE_CONFIG_FILE']);
        }
    }

    private function rrmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            $file->isDir() ? @rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
