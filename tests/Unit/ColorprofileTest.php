<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use wwaz\Colorprofile\Console\ColorprofileCliConfig;
use wwaz\Colorprofile\Exceptions\ConfigNotFoundException;
use wwaz\Colorprofile\Facades\Finder;
use wwaz\Colorprofile\Model;

final class ColorprofileTest extends TestCase
{
    private static string $fixtureProfiles;
    private string $tmpDir;
    private string $configPath;

    public static function setUpBeforeClass(): void
    {
        self::$fixtureProfiles = dirname(__DIR__) . '/fixtures/profiles';
    }

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/wwaz_cp_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/storage/profiles/rgb', 0755, true);
        mkdir($this->tmpDir . '/storage/profiles/cmyk', 0755, true);
        copy(self::$fixtureProfiles . '/rgb/sRGB_v4_ICC_preference.icc', $this->tmpDir . '/storage/profiles/rgb/sRGB_v4_ICC_preference.icc');
        copy(self::$fixtureProfiles . '/cmyk/ISOcoated_v2_eci.icc', $this->tmpDir . '/storage/profiles/cmyk/ISOcoated_v2_eci.icc');
        copy(self::$fixtureProfiles . '/cmyk/TEST_PROFILE.icc', $this->tmpDir . '/storage/profiles/cmyk/TEST_PROFILE.icc');

        $this->configPath = $this->tmpDir . '/.colorprofile.config.json';
        file_put_contents($this->configPath, json_encode([
            'path' => './storage/profiles',
            'default' => [
                'rgb' => 'sRGB_v4_ICC_preference',
                'cmyk' => 'ISOcoated_v2_eci',
            ],
        ], JSON_THROW_ON_ERROR));
        ColorprofileCliConfig::setPathOverrideForTesting($this->configPath);
        self::resetFinderFacade();
        self::resetSettingsSingleton();
    }

    protected function tearDown(): void
    {
        @unlink($this->configPath);
        self::rrmdir($this->tmpDir);
        ColorprofileCliConfig::useRuntimeProfilesDir(null);
        ColorprofileCliConfig::setPathOverrideForTesting(null);
        ColorprofileCliConfig::setRootOverrideForTesting(null);
        self::resetFinderFacade();
        self::resetSettingsSingleton();
    }

    public function testDefaultRGBProfileCanBeResolved(): void
    {
        $profile = colorprofile()->rgb();
        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('rgb', $profile->space());
    }

    public function testDefaultCMYKProfileCanBeResolved(): void
    {
        $profile = Finder::cmyk();
        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('cmyk', $profile->space());
    }

    public function testFindProfileByNameAndFilename(): void
    {
        $profile = Finder::find('TEST_PROFILE');
        $this->assertSame(Model::class, $profile::class);
        $this->assertSame(Model::class, Finder::find('TEST_PROFILE.icc')::class);
        $this->assertNull(Finder::find('NOT_EXISTING'));
    }

    public function testAllProfilesAreReadable(): void
    {
        $this->assertIsArray(Finder::all());
    }

    public function testAllProfilesContainNoDuplicates(): void
    {
        $all = Finder::all();
        $keys = array_map(
            static fn (Model $model): string => $model->space() . ':' . $model->name(),
            $all
        );

        $this->assertCount(count(array_unique($keys)), $all);
    }

    public function testAllProfilesAreSortedAlphabeticallyByName(): void
    {
        $all = Finder::all();
        $names = array_map(static fn (Model $model): string => $model->name(), $all);
        $sorted = $names;

        natcasesort($sorted);

        $this->assertSame(array_values($sorted), $names);
    }

    public function testAllRGBProfilesAreReadable(): void
    {
        $this->assertIsArray(Finder::space('rgb')->all());
    }

    public function testAllCMYKProfilesAreReadable(): void
    {
        $this->assertIsArray(Finder::space('cmyk')->all());
    }

    public function testFacadeAddPathSetsProfilePath(): void
    {
        Finder::addPath('./storage/alt-profiles');

        $this->assertSame($this->tmpDir . '/storage/alt-profiles', \wwaz\Colorprofile\Settings::path());
    }

    public function testFacadeAddPathCanBeUsedWithoutConfigFile(): void
    {
        @unlink($this->configPath);
        self::resetFinderFacade();
        self::resetSettingsSingleton();

        Finder::addPath('./storage/profiles');

        $this->assertCount(3, Finder::all());
    }

    public function testFinderIgnoresNonIccFiles(): void
    {
        $noise = $this->tmpDir . '/storage/profiles/rgb/notes.txt';
        file_put_contents($noise, "not an icc\n");
        $allRgb = Finder::space('rgb')->all();
        foreach ($allRgb as $m) {
            $this->assertStringEndsWith('.icc', $m->filename());
        }
        unlink($noise);
    }

    public function testMissingConfigThrows(): void
    {
        @unlink($this->configPath);
        self::resetFinderFacade();
        self::resetSettingsSingleton();
        $this->expectException(ConfigNotFoundException::class);
        Finder::rgb();
    }

    private static function rrmdir(string $dir): void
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

    private static function resetSettingsSingleton(): void
    {
        $ref = new \ReflectionClass(\wwaz\Colorprofile\Settings::class);
        $prop = $ref->getProperty('instance');
        $prop->setValue(null, null);
    }

    private static function resetFinderFacade(): void
    {
        $ref = new \ReflectionClass(\wwaz\Colorprofile\Facades\Finder::class);
        $prop = $ref->getProperty('instance');
        $prop->setValue(null, null);
    }
}
