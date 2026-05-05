<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Console;

use wwaz\Colorprofile\ColorprofileException;

final class ColorprofileCliConfig
{
    private const KEY_PROFILES_DIR = 'profiles-dir';
    private const KEY_DEFAULT_PROFILE_RGB = 'default-profile-rgb';
    private const KEY_DEFAULT_PROFILE_CMYK = 'default-profile-cmyk';

    /**
     * @return array<int, string>
     */
    public static function allowedKeys(): array
    {
        return [
            self::KEY_PROFILES_DIR,
            self::KEY_DEFAULT_PROFILE_RGB,
            self::KEY_DEFAULT_PROFILE_CMYK,
        ];
    }

    public static function isAllowedKey(string $key): bool
    {
        return in_array($key, self::allowedKeys(), true);
    }

    public static function path(): string
    {
        $override = getenv('COLORPROFILE_CONFIG_FILE');
        if (is_string($override) && $override !== '') {
            return $override;
        }

        $home = getenv('HOME');
        if (! is_string($home) || $home === '') {
            throw new ColorprofileException('Cannot resolve HOME directory for config file path.');
        }

        return rtrim($home, DIRECTORY_SEPARATOR) . '/.colorprofile/config.json';
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new ColorprofileException('Cannot read config file: ' . $path);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new ColorprofileException('Invalid JSON in config file: ' . $path);
        }

        $out = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || ! self::isAllowedKey($key)) {
                continue;
            }
            if (! is_string($value) || $value === '') {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    public static function get(string $key): ?string
    {
        self::assertAllowedKey($key);
        $all = self::all();

        return $all[$key] ?? null;
    }

    public static function set(string $key, string $value): void
    {
        self::assertAllowedKey($key);
        $value = trim($value);
        if ($value === '') {
            throw new ColorprofileException('Config value cannot be empty.');
        }

        if ($key === self::KEY_PROFILES_DIR) {
            $value = self::joinProfileDirs(self::splitProfileDirs($value));
        }

        $all = self::all();
        $all[$key] = $value;
        self::writeAll($all);
    }

    public static function unset(string $key): void
    {
        self::assertAllowedKey($key);
        $all = self::all();
        unset($all[$key]);
        self::writeAll($all);
    }

    /**
     * @return list<string>
     */
    public static function profileDirs(): array
    {
        $value = self::get(self::KEY_PROFILES_DIR);
        if (! is_string($value) || $value === '') {
            return [];
        }

        return self::splitProfileDirs($value);
    }

    /**
     * @param list<string> $paths
     */
    public static function setProfileDirs(array $paths): void
    {
        $normalized = self::splitProfileDirs(self::joinProfileDirs($paths));
        $all = self::all();
        if ($normalized === []) {
            unset($all[self::KEY_PROFILES_DIR]);
            self::writeAll($all);

            return;
        }
        $all[self::KEY_PROFILES_DIR] = self::joinProfileDirs($normalized);
        self::writeAll($all);
    }

    public static function addProfileDir(string $path): bool
    {
        $normalizedPath = self::normalizePath($path);
        if ($normalizedPath === '') {
            throw new ColorprofileException('Config value cannot be empty.');
        }
        $paths = self::profileDirs();
        if (in_array($normalizedPath, $paths, true)) {
            return false;
        }
        $paths[] = $normalizedPath;
        self::setProfileDirs($paths);

        return true;
    }

    public static function removeProfileDir(string $path): bool
    {
        $normalizedPath = self::normalizePath($path);
        if ($normalizedPath === '') {
            throw new ColorprofileException('Config value cannot be empty.');
        }
        $paths = self::profileDirs();
        $next = array_values(array_filter(
            $paths,
            static fn (string $registered): bool => $registered !== $normalizedPath
        ));
        if (count($next) === count($paths)) {
            return false;
        }
        self::setProfileDirs($next);

        return true;
    }

    /**
     * @param array<string, string> $all
     */
    private static function writeAll(array $all): void
    {
        $path = self::path();
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new ColorprofileException('Cannot create config directory: ' . $dir);
        }

        $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($path, $json) === false) {
            throw new ColorprofileException('Cannot write config file: ' . $path);
        }
    }

    private static function assertAllowedKey(string $key): void
    {
        if (! self::isAllowedKey($key)) {
            throw new ColorprofileException('Unknown config key: ' . $key);
        }
    }

    /**
     * @return list<string>
     */
    private static function splitProfileDirs(string $value): array
    {
        $parts = explode(PATH_SEPARATOR, $value);
        $out = [];
        foreach ($parts as $part) {
            $path = self::normalizePath($part);
            if ($path === '' || in_array($path, $out, true)) {
                continue;
            }
            $out[] = $path;
        }

        return $out;
    }

    /**
     * @param list<string> $paths
     */
    private static function joinProfileDirs(array $paths): string
    {
        return implode(PATH_SEPARATOR, array_map(
            static fn (string $path): string => self::normalizePath($path),
            array_values(array_filter(
                $paths,
                static fn (string $path): bool => self::normalizePath($path) !== ''
            ))
        ));
    }

    private static function normalizePath(string $path): string
    {
        return rtrim(trim($path), '/\\');
    }
}
