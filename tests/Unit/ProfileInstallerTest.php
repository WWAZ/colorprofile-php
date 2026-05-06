<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use wwaz\Colorprofile\ColorprofileException;
use wwaz\Colorprofile\Console\ColorprofileCliConfig;
use wwaz\Colorprofile\Console\ColorprofileCommand;
use wwaz\Colorprofile\ProfileInstaller;
use wwaz\Colorprofile\ProfileManifest;

final class ProfileInstallerTest extends TestCase
{
    private static string $miniZipPath;
    private static string $miniZipSha256;
    private string $tmpDir;
    private string $configPath;

    public static function setUpBeforeClass(): void
    {
        $fixturesDir = dirname(__DIR__) . '/fixtures';
        self::$miniZipPath = $fixturesDir . '/registry-mini.zip';
        self::$miniZipSha256 = hash_file('sha256', self::$miniZipPath);
    }

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/wwaz_cp_it_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/storage/profiles/rgb', 0755, true);
        mkdir($this->tmpDir . '/storage/profiles/cmyk', 0755, true);
        $this->configPath = $this->tmpDir . '/.colorprofile.config.json';
        file_put_contents($this->configPath, json_encode([
            'path' => './storage/profiles',
            'default' => ['rgb' => null, 'cmyk' => null],
        ], JSON_THROW_ON_ERROR));
        ColorprofileCliConfig::setPathOverrideForTesting($this->configPath);
    }

    protected function tearDown(): void
    {
        $this->rrmdir($this->tmpDir);
        ColorprofileCliConfig::setPathOverrideForTesting(null);
        ColorprofileCliConfig::setRootOverrideForTesting(null);
    }

    public function testInstallRegistryProfileFromFileZip(): void
    {
        $manifestPath = $this->tmpDir . '/manifest.json';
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

        $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
        $r = $installer->installRegistryProfile('MiniFixture');

        $this->assertFileExists($r['installed']);
        $this->assertFileExists($r['license']);
        $this->assertStringEndsWith('MiniFixture.icc', $r['installed']);
        $json = json_decode((string) file_get_contents($r['license']), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('registry', $json['sourceType']);

        $this->assertSame('MiniFixture', ColorprofileCliConfig::get('default-rgb'));
    }

    public function testRegistryShaMismatchThrows(): void
    {
        $this->expectException(ColorprofileException::class);

        $manifestPath = $this->tmpDir . '/manifest-bad.json';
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
        $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
        $installer->installRegistryProfile('Bad');
    }

    public function testInstallAllRejectsForce(): void
    {
        $this->expectException(ColorprofileException::class);
        $installer = new ProfileInstaller(new ProfileManifest());
        $installer->installAllSafeForBatch(true);
    }

    public function testInstallAllSkipsWhenIccAndLicenseExist(): void
    {
        $manifestPath = $this->tmpDir . '/manifest-batch.json';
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

        $installer = new ProfileInstaller(new ProfileManifest($manifestPath));
        $first = iterator_to_array($installer->installAllSafeForBatch(false, null), false);
        $this->assertCount(1, $first);
        $this->assertSame('installed', $first[0]['status']);

        $second = iterator_to_array($installer->installAllSafeForBatch(false, null), false);
        $this->assertCount(1, $second);
        $this->assertSame('skipped', $second[0]['status']);
    }

    public function testColorprofileCommandInstallColorSpaceOnlyBatch(): void
    {
        $manifestPath = $this->tmpDir . '/manifest-rgb-batch.json';
        $zipUrl = 'file://' . self::$miniZipPath;
        $manifest = [
            'version' => 1,
            'profiles' => [
                [
                    'name' => 'MiniRgb',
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
                [
                    'name' => 'MiniCmyk',
                    'space' => 'cmyk',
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

        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'install', '--rgb', '--manifest=' . $manifestPath]);
        ob_end_clean();

        $this->assertSame(0, $code);
        $this->assertFileExists($this->tmpDir . '/storage/profiles/rgb/MiniRgb.icc');
        $this->assertFileDoesNotExist($this->tmpDir . '/storage/profiles/cmyk/MiniCmyk.icc');
        $this->assertSame('MiniRgb', ColorprofileCliConfig::get('default-rgb'));
        $this->assertNull(ColorprofileCliConfig::get('default-cmyk'));

        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'install', '--cmyk', '--manifest=' . $manifestPath]);
        ob_end_clean();

        $this->assertSame(0, $code);
        $this->assertFileExists($this->tmpDir . '/storage/profiles/cmyk/MiniCmyk.icc');
        $this->assertSame('MiniCmyk', ColorprofileCliConfig::get('default-cmyk'));
    }

    public function testColorprofileCommandList(): void
    {
        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'list', 'registry']);
        ob_end_clean();
        $this->assertSame(0, $code);
    }

    public function testColorprofileCommandInstallAllFlag(): void
    {
        $manifestPath = $this->tmpDir . '/manifest-batch-all-flag.json';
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

        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'install', '--all', '--manifest=' . $manifestPath]);
        ob_end_clean();

        $this->assertSame(0, $code);
        $this->assertFileExists($this->tmpDir . '/storage/profiles/rgb/MiniFixture.icc');
    }

    public function testColorprofileCommandInstallAllFlagConflictsWithProfileName(): void
    {
        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'install', 'MiniFixture', '--all']);
        ob_end_clean();

        $this->assertSame(1, $code);
    }

    public function testColorprofileCommandInstallRequiresConfig(): void
    {
        @unlink($this->configPath);
        ColorprofileCliConfig::setPathOverrideForTesting(null);
        ColorprofileCliConfig::setRootOverrideForTesting($this->tmpDir);

        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'install', 'ISOcoated_v2_eci']);
        ob_end_clean();

        $this->assertSame(1, $code);
    }

    public function testColorprofileCommandConfigSetAndGet(): void
    {
        $newPath = './storage/new-profiles';
        ob_start();
        $setCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'set', 'path', $newPath]);
        $setOutput = (string) ob_get_clean();
        $this->assertSame(0, $setCode);
        $this->assertStringContainsString('path=' . $newPath, $setOutput);

        ob_start();
        $getCode = ColorprofileCommand::run(['vendor/bin/colorprofile', 'config', 'get', 'path']);
        $getOutput = trim((string) ob_get_clean());
        $this->assertSame(0, $getCode);
        $this->assertSame($newPath, $getOutput);
    }

    public function testColorprofileCommandInitCreatesConfig(): void
    {
        @unlink($this->configPath);
        ColorprofileCliConfig::setPathOverrideForTesting(null);
        ColorprofileCliConfig::setRootOverrideForTesting($this->tmpDir);

        ob_start();
        $code = ColorprofileCommand::run(['vendor/bin/colorprofile', 'init']);
        ob_end_clean();

        $this->assertSame(0, $code);
        $this->assertFileExists($this->tmpDir . '/.colorprofile.config.json');
        $this->assertDirectoryExists($this->tmpDir . '/storage/profiles/rgb');
        $this->assertDirectoryExists($this->tmpDir . '/storage/profiles/cmyk');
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
