<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Config;

use wwaz\Colorprofile\Exceptions\ConfigInvalidException;
use wwaz\Colorprofile\Exceptions\ConfigNotFoundException;
use wwaz\Colorprofile\Exceptions\ConfigNotWritableException;

final class ConfigStore
{
    /**
     * @return array{path: string, default: array{rgb: null, cmyk: null}}
     */
    public static function defaultPayload(): array
    {
        return [
            'path' => './storage/profiles',
            'default' => [
                'rgb' => null,
                'cmyk' => null,
            ],
        ];
    }

    public static function loadRequired(): ConfigData
    {
        $path = ConfigLocator::resolveConfigPath();
        if (!is_file($path)) {
            throw new ConfigNotFoundException(
                'Missing .colorprofile.config.json. Run: vendor/bin/colorprofile init'
            );
        }

        return self::readConfig($path);
    }

    public static function initialize(bool $force = false): ConfigData
    {
        $path = ConfigLocator::resolveConfigPath();
        if (is_file($path) && !$force) {
            throw new ConfigNotWritableException(
                'Config already exists: ' . $path . ' (use --force to overwrite)'
            );
        }

        $payload = self::defaultPayload();
        self::writePayload($path, $payload);
        self::ensureProfileDirs(self::resolvePath($path, $payload['path']));

        return self::readConfig($path);
    }

    public static function write(ConfigData $data): void
    {
        self::writePayload($data->configPath, $data->toArray());
    }

    public static function withPath(ConfigData $data, string $path): ConfigData
    {
        return new ConfigData($path, $data->defaultRgb, $data->defaultCmyk, $data->configPath);
    }

    public static function withDefaultRgb(ConfigData $data, ?string $name): ConfigData
    {
        return new ConfigData($data->path, self::normalizeProfileName($name), $data->defaultCmyk, $data->configPath);
    }

    public static function withDefaultCmyk(ConfigData $data, ?string $name): ConfigData
    {
        return new ConfigData($data->path, $data->defaultRgb, self::normalizeProfileName($name), $data->configPath);
    }

    public static function normalizeProfileName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $trimmed = trim($name);
        if ($trimmed === '') {
            return null;
        }

        return pathinfo($trimmed, PATHINFO_FILENAME);
    }

    public static function resolvePath(string $configPath, string $configuredPath): string
    {
        if (str_starts_with($configuredPath, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\/\\\\]/', $configuredPath) === 1) {
            return rtrim($configuredPath, '/\\');
        }

        $base = dirname($configPath);
        $joined = $base . DIRECTORY_SEPARATOR . $configuredPath;
        $normalized = str_replace(DIRECTORY_SEPARATOR . '.' . DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, $joined);
        return rtrim($normalized, '/\\');
    }

    private static function readConfig(string $path): ConfigData
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new ConfigInvalidException('Cannot read config file: ' . $path);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new ConfigInvalidException('Invalid JSON in config file: ' . $path);
        }

        self::assertAllowedKeys($decoded, $path);

        $configuredPath = $decoded['path'] ?? null;
        if (!is_string($configuredPath) || trim($configuredPath) === '') {
            throw new ConfigInvalidException('Config key "path" must be a non-empty string: ' . $path);
        }

        $defaults = $decoded['default'] ?? null;
        if (!is_array($defaults) || !array_key_exists('rgb', $defaults) || !array_key_exists('cmyk', $defaults)) {
            throw new ConfigInvalidException('Config key "default" must contain rgb and cmyk: ' . $path);
        }

        $rgb = $defaults['rgb'];
        $cmyk = $defaults['cmyk'];
        if (!is_string($rgb) && $rgb !== null) {
            throw new ConfigInvalidException('default.rgb must be string|null: ' . $path);
        }
        if (!is_string($cmyk) && $cmyk !== null) {
            throw new ConfigInvalidException('default.cmyk must be string|null: ' . $path);
        }

        return new ConfigData(
            trim($configuredPath),
            self::normalizeProfileName($rgb),
            self::normalizeProfileName($cmyk),
            $path,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function writePayload(string $path, array $payload): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new ConfigNotWritableException('Cannot create config directory: ' . $dir);
        }

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($path, $json) === false) {
            throw new ConfigNotWritableException('Cannot write config file: ' . $path);
        }
    }

    private static function ensureProfileDirs(string $baseDir): void
    {
        foreach ([$baseDir, $baseDir . DIRECTORY_SEPARATOR . 'rgb', $baseDir . DIRECTORY_SEPARATOR . 'cmyk'] as $dir) {
            if (is_dir($dir)) {
                continue;
            }
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new ConfigNotWritableException('Cannot create profile directory: ' . $dir);
            }
        }
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private static function assertAllowedKeys(array $decoded, string $path): void
    {
        $allowed = ['path' => true, 'default' => true];
        foreach ($decoded as $key => $_value) {
            if (!is_string($key) || !isset($allowed[$key])) {
                throw new ConfigInvalidException('Unknown config key "' . (string) $key . '" in ' . $path);
            }
        }
    }
}
