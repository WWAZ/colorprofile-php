<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private static string $projectRoot;

    public static function setUpBeforeClass(): void
    {
        self::$projectRoot = dirname(__DIR__, 2);
    }

    public static function tearDownAfterClass(): void
    {
        \wwaz\Colorprofile\Settings::path(self::$projectRoot . '/storage/profiles');
    }

    public function testSetPathReplacesAllExistingPaths(): void
    {
        $a = sys_get_temp_dir() . '/wwaz_settings_a_' . bin2hex(random_bytes(4));
        $b = sys_get_temp_dir() . '/wwaz_settings_b_' . bin2hex(random_bytes(4));
        $c = sys_get_temp_dir() . '/wwaz_settings_c_' . bin2hex(random_bytes(4));

        try {
            $this->assertTrue(\wwaz\Colorprofile\Settings::addPath($a));
            $this->assertTrue(\wwaz\Colorprofile\Settings::addPath($b));

            $paths = \wwaz\Colorprofile\Settings::getPaths();
            $this->assertContains($a, $paths);
            $this->assertContains($b, $paths);
            $this->assertGreaterThan(1, count($paths));

            $this->assertTrue(\wwaz\Colorprofile\Settings::setPath($c));

            $paths = \wwaz\Colorprofile\Settings::getPaths();
            $this->assertSame([$c], $paths);
        } finally {
            self::rrmdir($a);
            self::rrmdir($b);
            self::rrmdir($c);
        }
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
