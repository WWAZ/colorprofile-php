<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Console;

use wwaz\Colorprofile\ColorprofileException;
use wwaz\Colorprofile\Config\ConfigData;
use wwaz\Colorprofile\Config\ConfigLocator;
use wwaz\Colorprofile\Config\ConfigStore;
use wwaz\Colorprofile\Exceptions\ConfigNotFoundException;

final class ColorprofileCliConfig
{
    private const KEY_PATH = 'path';
    private const KEY_DEFAULT_RGB = 'default-rgb';
    private const KEY_DEFAULT_CMYK = 'default-cmyk';
    private static ?string $pathOverrideForTesting = null;
    private static ?string $rootOverrideForTesting = null;
    private static ?string $runtimeProfilesDir = null;

    /**
     * @return array<int, string>
     */
    public static function allowedKeys(): array
    {
        return [
            self::KEY_PATH,
            self::KEY_DEFAULT_RGB,
            self::KEY_DEFAULT_CMYK,
        ];
    }

    public static function isAllowedKey(string $key): bool
    {
        return in_array($key, self::allowedKeys(), true);
    }

    public static function configFileExists()
    {
        if (is_file(self::path())) {
            return true;
        }
        return false;
    }

    public static function path(): string
    {
        if (self::$pathOverrideForTesting !== null) {
            return self::$pathOverrideForTesting;
        }

        if (self::$rootOverrideForTesting !== null) {
            return ConfigLocator::configPathFromRoot(self::$rootOverrideForTesting);
        }

        return ConfigLocator::resolveConfigPath();
    }

    /**
     * @internal Nur fuer Tests.
     */
    public static function setPathOverrideForTesting(?string $path): void
    {
        self::$pathOverrideForTesting = $path;
    }

    /**
     * @internal Nur fuer Tests.
     */
    public static function setRootOverrideForTesting(?string $root): void
    {
        self::$rootOverrideForTesting = $root;
        ConfigLocator::setRootOverrideForTesting($root);
    }

    public static function useRuntimeProfilesDir(?string $path): void
    {
        if ($path === null) {
            self::$runtimeProfilesDir = null;
            return;
        }

        $path = trim($path);
        if ($path === '') {
            throw new ColorprofileException('Profile path cannot be empty.');
        }

        self::$runtimeProfilesDir = self::resolveRuntimeProfilesDir($path);
    }

    public static function hasRuntimeProfilesDir(): bool
    {
        return self::$runtimeProfilesDir !== null;
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $path = self::path();
        $data = self::loadRequired();
        $out = [
            self::KEY_PATH => $data->path,
        ];
        if ($data->defaultRgb !== null) {
            $out[self::KEY_DEFAULT_RGB] = $data->defaultRgb;
        }
        if ($data->defaultCmyk !== null) {
            $out[self::KEY_DEFAULT_CMYK] = $data->defaultCmyk;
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
        if ($value === '' && $key === self::KEY_PATH) {
            throw new ColorprofileException('Config value cannot be empty.');
        }

        $data = self::loadRequired();

        if ($key === self::KEY_PATH) {
            ConfigStore::write(ConfigStore::withPath($data, $value));
            return;
        }
        if ($key === self::KEY_DEFAULT_RGB) {
            ConfigStore::write(ConfigStore::withDefaultRgb($data, $value));
            return;
        }
        if ($key === self::KEY_DEFAULT_CMYK) {
            ConfigStore::write(ConfigStore::withDefaultCmyk($data, $value));
        }
    }

    public static function unset(string $key): void
    {
        self::assertAllowedKey($key);
        $data = self::loadRequired();
        if ($key === self::KEY_DEFAULT_RGB) {
            ConfigStore::write(ConfigStore::withDefaultRgb($data, null));
            return;
        }
        if ($key === self::KEY_DEFAULT_CMYK) {
            ConfigStore::write(ConfigStore::withDefaultCmyk($data, null));
            return;
        }
        throw new ColorprofileException('Cannot unset required key: ' . $key);
    }

    /**
     * @param array<string, string> $all
     */
    private static function writeAll(array $all): void
    {
        unset($all);
        throw new ColorprofileException('writeAll is no longer supported');
    }

    private static function assertAllowedKey(string $key): void
    {
        if (! self::isAllowedKey($key)) {
            throw new ColorprofileException('Unknown config key: ' . $key);
        }
    }

    public static function initialize(bool $force = false): void
    {
        ConfigStore::initialize($force);
    }

    public static function resolvedProfilesDir(): string
    {
        if (self::$runtimeProfilesDir !== null) {
            return self::$runtimeProfilesDir;
        }

        $data = self::loadRequired();

        return ConfigStore::resolvePath($data->configPath, $data->path);
    }

    private static function resolveRuntimeProfilesDir(string $path): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1) {
            return rtrim($path, '/\\');
        }

        return ConfigStore::resolvePath(self::path(), $path);
    }

    private static function loadRequired(): ConfigData
    {
        if (self::$pathOverrideForTesting !== null) {
            if (!is_file(self::$pathOverrideForTesting)) {
                throw new ConfigNotFoundException(
                    'Missing .colorprofile.config.json. Run: vendor/bin/colorprofile init'
                );
            }
            $raw = file_get_contents(self::$pathOverrideForTesting);
            if ($raw === false) {
                throw new ColorprofileException('Cannot read config file: ' . self::$pathOverrideForTesting);
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new ColorprofileException('Invalid JSON in config file: ' . self::$pathOverrideForTesting);
            }
            $path = (string) ($decoded['path'] ?? '');
            $defaults = is_array($decoded['default'] ?? null) ? $decoded['default'] : [];
            $rgb = isset($defaults['rgb']) && is_string($defaults['rgb']) ? $defaults['rgb'] : null;
            $cmyk = isset($defaults['cmyk']) && is_string($defaults['cmyk']) ? $defaults['cmyk'] : null;

            return new ConfigData($path, $rgb, $cmyk, self::$pathOverrideForTesting);
        }

        return ConfigStore::loadRequired();
    }
}
