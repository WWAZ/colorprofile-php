<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use wwaz\Colorprofile\Console\ColorprofileCliConfig;

final class SettingsTest extends TestCase
{
    private string $tmpDir;
    private string $configPath;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/wwaz_settings_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/storage/profiles/rgb', 0755, true);
        mkdir($this->tmpDir . '/storage/profiles/cmyk', 0755, true);
        $this->configPath = $this->tmpDir . '/.colorprofile.config.json';
        file_put_contents($this->configPath, json_encode([
            'path' => './storage/profiles',
            'default' => ['rgb' => null, 'cmyk' => null],
        ], JSON_THROW_ON_ERROR));
        ColorprofileCliConfig::setPathOverrideForTesting($this->configPath);
        self::resetSettingsSingleton();
    }

    protected function tearDown(): void
    {
        self::rrmdir($this->tmpDir);
        ColorprofileCliConfig::setPathOverrideForTesting(null);
        self::resetSettingsSingleton();
    }

    public function testPathGetterReturnsResolvedPath(): void
    {
        $path = \wwaz\Colorprofile\Settings::path();
        $this->assertSame($this->tmpDir . '/storage/profiles', $path);
    }

    public function testSetPathPersistsInConfig(): void
    {
        \wwaz\Colorprofile\Settings::path('./storage/alt-profiles');
        self::resetSettingsSingleton();

        $path = \wwaz\Colorprofile\Settings::path();
        $this->assertSame($this->tmpDir . '/storage/alt-profiles', $path);
        $raw = file_get_contents($this->configPath);
        $this->assertIsString($raw);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('./storage/alt-profiles', $decoded['path']);
    }

    public function testDefaultProfilePersists(): void
    {
        \wwaz\Colorprofile\Settings::defaultProfile('rgb', 'sRGB_v4_ICC_preference.icc');
        self::resetSettingsSingleton();
        $this->assertSame('sRGB_v4_ICC_preference', \wwaz\Colorprofile\Settings::defaultProfile('rgb'));
    }

    private static function resetSettingsSingleton(): void
    {
        $ref = new \ReflectionClass(\wwaz\Colorprofile\Settings::class);
        $prop = $ref->getProperty('instance');
        $prop->setValue(null, null);
    }

    private static function rrmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            $file->isDir() ? @rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
