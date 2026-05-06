<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Config;

use wwaz\Colorprofile\Exceptions\ConfigRootNotFoundException;

final class ConfigLocator
{
    public const CONFIG_FILE = '.colorprofile.config.json';

    private static ?string $rootOverrideForTesting = null;

    public static function setRootOverrideForTesting(?string $root): void
    {
        self::$rootOverrideForTesting = $root;
    }

    public static function resolveRootDir(): string
    {
        if (self::$rootOverrideForTesting !== null) {
            return self::$rootOverrideForTesting;
        }

        if (class_exists(\Composer\InstalledVersions::class)) {
            $root = \Composer\InstalledVersions::getRootPackage();
            if (isset($root['install_path']) && is_string($root['install_path']) && $root['install_path'] !== '') {
                $resolved = realpath($root['install_path']);
                if (is_string($resolved) && $resolved !== '') {
                    return $resolved;
                }
            }
        }

        $candidates = [];
        $cwd = getcwd();
        if (is_string($cwd) && $cwd !== '') {
            $candidates[] = $cwd;
        }
        $candidates[] = dirname(__DIR__, 2);

        foreach ($candidates as $candidate) {
            $resolved = self::walkUpForRoot($candidate);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        throw new ConfigRootNotFoundException(
            'Could not determine project root for .colorprofile.config.json'
        );
    }

    public static function configPathFromRoot(string $rootDir): string
    {
        return rtrim($rootDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . self::CONFIG_FILE;
    }

    public static function resolveConfigPath(): string
    {
        return self::configPathFromRoot(self::resolveRootDir());
    }

    private static function walkUpForRoot(string $start): ?string
    {
        $cursor = $start;
        while ($cursor !== '' && $cursor !== DIRECTORY_SEPARATOR && $cursor !== '.') {
            $config = $cursor . DIRECTORY_SEPARATOR . self::CONFIG_FILE;
            if (is_file($config)) {
                return $cursor;
            }

            $composer = $cursor . DIRECTORY_SEPARATOR . 'composer.json';
            $autoload = $cursor . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
            if (is_file($composer) && is_file($autoload)) {
                return $cursor;
            }

            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }

        return null;
    }
}
