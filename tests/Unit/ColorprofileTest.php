<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use wwaz\Colorprofile\Exceptions\DirectoryNotExistsException;
use wwaz\Colorprofile\Facades\Finder;
use wwaz\Colorprofile\Model;

final class ColorprofileTest extends TestCase
{
    private static string $projectRoot;

    private static string $fixtureProfiles;

    private static string $tempProfiles;

    public static function setUpBeforeClass(): void
    {
        self::$projectRoot = dirname(__DIR__, 2);
        self::$fixtureProfiles = self::$projectRoot . '/tests/fixtures/profiles';
        self::$tempProfiles = sys_get_temp_dir() . '/wwaz_colorprofile_test_' . bin2hex(random_bytes(4));
        mkdir(self::$tempProfiles . '/rgb', 0755, true);
        mkdir(self::$tempProfiles . '/cmyk', 0755, true);
        self::seedTempProfilesFromFixtures();
        \wwaz\Colorprofile\Settings::path(self::$tempProfiles);
    }

    public static function tearDownAfterClass(): void
    {
        self::rrmdir(self::$tempProfiles);
        \wwaz\Colorprofile\Settings::path(self::$projectRoot . '/storage/profiles');
    }

    protected function tearDown(): void
    {
        putenv('COLORPROFILE_CONFIG_FILE');
        unset($_ENV['COLORPROFILE_CONFIG_FILE']);
        self::resetFinderFacade();
        self::resetSettingsSingleton();
        \wwaz\Colorprofile\Settings::path(self::$tempProfiles);
        \wwaz\Colorprofile\Settings::defaultProfile('cmyk', 'ISOcoated_v2_eci');
        \wwaz\Colorprofile\Settings::defaultProfile('rgb', 'sRGB_v4_ICC_preference');
    }

    public function testMethod(): void
    {
        $profile = colorprofile()->rgb();

        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('rgb', $profile->space());
    }

    public function testDefaultColorprofilesIsRGB(): void
    {
        $profile = Finder::default();

        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('rgb', $profile->space());
    }

    public function testDefaultRGBProfileCanFound(): void
    {
        $profile = Finder::rgb();

        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('rgb', $profile->space());
    }

    public function testDefaultCMYKProfileCanFound(): void
    {
        $profile = Finder::cmyk();

        $this->assertSame(Model::class, $profile::class);
        $this->assertSame('cmyk', $profile->space());
    }

    public function testColorprofileModelIsValid(): void
    {
        $profile = Finder::space('cmyk')->default();

        $this->assertSame(Model::class, $profile::class);
        $this->assertIsString($profile->filename());
        $this->assertFileExists($profile->filename());
        $this->assertIsString($profile->name());
        $this->assertSame('cmyk', $profile->space());
    }

    public function testFindProfileByName(): void
    {
        $profile = Finder::find('TEST_PROFILE');

        $this->assertSame(Model::class, $profile::class);
    }

    public function testFindProfileByFilename(): void
    {
        $profile = Finder::find('TEST_PROFILE.icc');

        $this->assertSame(Model::class, $profile::class);
    }

    public function testDontFindNonExistingProfileByName(): void
    {
        $profile = Finder::find('NOT_EXISTING');

        $this->assertNull($profile);
    }

    public function testDefaultColorprofilesCanBeSet(): void
    {
        $cmyk = 'JapanColor2001Uncoated';

        \wwaz\Colorprofile\Settings::defaultProfile('cmyk', 'JapanColor2001Uncoated');

        $profile = Finder::space('cmyk')->default();

        $this->assertSame($cmyk, $profile->name());
    }

    public function testFinderUsesConfiguredDefaultProfilesFromCliConfig(): void
    {
        $configPath = sys_get_temp_dir() . '/wwaz_cp_cfg_' . bin2hex(random_bytes(4)) . '.json';
        $payload = [
            'profiles-dir' => self::$tempProfiles,
            'default-profile-rgb' => 'sRGB_v4_ICC_preference',
            'default-profile-cmyk' => 'TEST_PROFILE',
        ];
        file_put_contents($configPath, json_encode($payload, JSON_THROW_ON_ERROR));

        putenv('COLORPROFILE_CONFIG_FILE=' . $configPath);
        $_ENV['COLORPROFILE_CONFIG_FILE'] = $configPath;
        self::resetFinderFacade();
        self::resetSettingsSingleton();

        try {
            $this->assertSame('TEST_PROFILE', Finder::cmyk()->name());
            $this->assertSame('sRGB_v4_ICC_preference', Finder::rgb()->name());
        } finally {
            @unlink($configPath);
        }
    }

    public function testFinderReadsMultipleConfiguredProfilePathsFromCliConfig(): void
    {
        $configPath = sys_get_temp_dir() . '/wwaz_cp_cfg_' . bin2hex(random_bytes(4)) . '.json';
        $extraBase = sys_get_temp_dir() . '/wwaz_cp_extra_' . bin2hex(random_bytes(4));
        mkdir($extraBase . '/rgb', 0755, true);
        mkdir($extraBase . '/cmyk', 0755, true);
        copy(self::$fixtureProfiles . '/cmyk/TEST_PROFILE.icc', $extraBase . '/cmyk/EXTRA_PROFILE.icc');

        $payload = [
            'profiles-dir' => self::$tempProfiles . PATH_SEPARATOR . $extraBase,
        ];
        file_put_contents($configPath, json_encode($payload, JSON_THROW_ON_ERROR));

        putenv('COLORPROFILE_CONFIG_FILE=' . $configPath);
        $_ENV['COLORPROFILE_CONFIG_FILE'] = $configPath;
        self::resetFinderFacade();
        self::resetSettingsSingleton();

        try {
            $this->assertNotNull(Finder::find('EXTRA_PROFILE'));
        } finally {
            self::rrmdir($extraBase);
            @unlink($configPath);
        }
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

    public function testFinderIgnoresNonIccFiles(): void
    {
        $noise = self::$tempProfiles . '/rgb/notes.txt';
        file_put_contents($noise, "not an icc\n");
        $allRgb = Finder::space('rgb')->all();
        foreach ($allRgb as $m) {
            $this->assertStringEndsWith('.icc', $m->filename());
        }
        unlink($noise);
    }

    public function testAddInvalidProfilePath(): void
    {
        $file = sys_get_temp_dir() . '/wwaz_colorprofile_not_a_dir_' . bin2hex(random_bytes(4));
        touch($file);

        try {
            $this->expectException(DirectoryNotExistsException::class);
            Finder::addPath($file);
        } finally {
            unlink($file);
        }
    }

    public function testAddProfilePathCreatesMissingCmykFolder(): void
    {
        $basepath = dirname(__DIR__, 2) . '/storage/_test_nocmyk';
        $rgbpath = $basepath . '/rgb';

        Finder::removePath($basepath);
        self::rrmdir($basepath);

        mkdir($basepath, 0755, true);
        mkdir($rgbpath, 0755, true);

        try {
            $this->assertTrue(Finder::addPath($basepath));
            $this->assertDirectoryExists($basepath . '/cmyk');
        } finally {
            Finder::removePath($basepath);
            self::rrmdir($basepath);
        }
    }

    public function testAddProfilePathCreatesNonExistingBaseDirectory(): void
    {
        $basepath = sys_get_temp_dir() . '/wwaz_cp_newroot_' . bin2hex(random_bytes(4));

        $this->assertDirectoryDoesNotExist($basepath);

        try {
            $this->assertTrue(Finder::addPath($basepath));
            $this->assertDirectoryExists($basepath . '/rgb');
            $this->assertDirectoryExists($basepath . '/cmyk');
        } finally {
            Finder::removePath($basepath);
            self::rrmdir($basepath);
        }
    }

    public function testAddProfilePath(): void
    {
        $basepath = dirname(__DIR__, 2) . '/storage/_test_addpath';
        $rgbpath = $basepath . '/rgb';
        $cmykpath = $basepath . '/cmyk';
        $source = self::$fixtureProfiles . '/cmyk/TEST_PROFILE.icc';
        $destination = $cmykpath . '/WWAZ_CP_TMP.icc';

        Finder::removePath($basepath);
        self::rrmdir($basepath);

        if (is_file($destination)) {
            unlink($destination);
        }
        mkdir($basepath, 0755, true);
        mkdir($rgbpath, 0755, true);
        mkdir($cmykpath, 0755, true);

        $this->assertTrue(Finder::addPath($basepath));

        $this->assertTrue(copy($source, $destination));

        $profile = Finder::find('WWAZ_CP_TMP.icc');
        $this->assertNotNull($profile);
        $this->assertInstanceOf(Model::class, $profile);

        Finder::setDefaultProfile('cmyk', $destination);
        $this->assertSame('WWAZ_CP_TMP', Finder::getDefaultProfile('cmyk')->name());
        $this->assertSame('WWAZ_CP_TMP', Finder::cmyk()->name());
        $this->assertSame($destination, Finder::cmyk()->filename());

        Finder::removePath($basepath);
        self::rrmdir($basepath);
    }

    private static function seedTempProfilesFromFixtures(): void
    {
        $files = [
            'rgb/sRGB_v4_ICC_preference.icc',
            'cmyk/ISOcoated_v2_eci.icc',
            'cmyk/ISOcoated_v2_300_eci.icc',
            'cmyk/JapanColor2001Uncoated.icc',
            'cmyk/TEST_PROFILE.icc',
        ];
        foreach ($files as $rel) {
            $src = self::$fixtureProfiles . '/' . $rel;
            $dst = self::$tempProfiles . '/' . $rel;
            if (! copy($src, $dst)) {
                throw new \RuntimeException('Failed to copy fixture: ' . $rel);
            }
        }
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
