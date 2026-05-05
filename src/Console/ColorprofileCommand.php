<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Console;

use wwaz\Colorprofile\ColorprofileException;
use wwaz\Colorprofile\ProfileDownloader;
use wwaz\Colorprofile\ProfileInstaller;
use wwaz\Colorprofile\ProfileManifest;
use wwaz\Colorprofile\Settings;

final class ColorprofileCommand
{
    /**
     * @param list<string> $argv
     */
    public static function run(array $argv): int
    {
        array_shift($argv);
        $cmd = $argv[0] ?? 'help';
        array_shift($argv);

        try {
            return match ($cmd) {
                'list' => self::cmdList($argv),
                'info' => self::cmdInfo($argv),
                'install' => self::cmdInstall($argv),
                'install-url' => self::cmdInstallUrl($argv),
                'config' => self::cmdConfig($argv),
                'help', '--help', '-h' => self::cmdHelp(),
                default => self::unknown($cmd),
            };
        } catch (ColorprofileException $e) {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);

            return 1;
        }
    }

    private static function unknown(string $cmd): int
    {
        fwrite(STDERR, "Unknown command: {$cmd}\nRun: colorprofile help\n");

        return 1;
    }

    private static function cmdHelp(): int
    {
        $text = <<<TXT
wwaz/colorprofile-php — ICC profile installer (CLI)

Usage:
  colorprofile list registry [--manifest=PATH]
  colorprofile list installed [--space=rgb|cmyk] [--path=PROFILE_BASE_DIR]
  colorprofile list paths [--path=PROFILE_BASE_DIR]
  colorprofile info NAME [--manifest=PATH]
  colorprofile install NAME [--manifest=PATH] [--path=PROFILE_BASE_DIR] [--force]
  colorprofile install --all [--manifest=PATH] [--path=PROFILE_BASE_DIR]
  colorprofile install-url URL --space=rgb|cmyk --name=Basename \\
      [--manifest=PATH] [--path=PROFILE_BASE_DIR] [--license-url=URL] [--sha256=HEX] \\
      [--file-in-archive=PATH_INSIDE_ZIP] [--force]
  colorprofile config set KEY VALUE
  colorprofile config add PATH
  colorprofile config remove PATH
  colorprofile config get KEY
  colorprofile config list
  colorprofile config unset KEY

Environment:
  COLORPROFILE_PROFILES_DIR  Base directory containing rgb/ and cmyk/ subfolders.
  COLORPROFILE_CONFIG_FILE   Optional path to the CLI config JSON file.

Notes:
  Config keys:
    profiles-dir
    default-profile-rgb
    default-profile-cmyk
  install --all only installs profiles marked safeForBatchInstall in the registry manifest.
  install --all shows a single-line progress bar on interactive terminals; set NO_COLOR to disable ANSI colors.
  install --all prints only a short summary on STDERR when done (no per-profile paths on STDOUT).
  install-url is a deliberate user action; legal compliance for third-party URLs is your responsibility.
  --force overwrites existing .icc and .license.json files.

TXT;
        echo $text;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdList(array $argv): int
    {
        $sub = $argv[0] ?? '';
        if ($sub === '') {
            fwrite(STDERR, "Usage: colorprofile list registry|installed|paths ...\n");

            return 1;
        }

        return match ($sub) {
            'registry' => self::cmdListRegistry(array_slice($argv, 1)),
            'installed' => self::cmdListInstalled(array_slice($argv, 1)),
            'paths' => self::cmdListPaths(array_slice($argv, 1)),
            default => self::unknown('list ' . $sub),
        };
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdListRegistry(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $manifest = new ProfileManifest($opts['manifest'] ?? null);
        foreach ($manifest->all() as $p) {
            $batch = ! empty($p['safeForBatchInstall']) ? 'batch' : 'no-batch';
            echo ($p['name'] ?? '') . "\t" . ($p['space'] ?? '') . "\t" . ($p['source'] ?? '') . "\t" . $batch . PHP_EOL;
        }

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdListInstalled(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $base = self::resolvePathOverride($opts);
        if ($base !== null) {
            putenv('COLORPROFILE_PROFILES_DIR=' . $base);
            $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;
        }

        $space = isset($opts['space']) ? (string) $opts['space'] : null;
        if ($space !== null && $space !== '' && $space !== 'rgb' && $space !== 'cmyk') {
            throw new ColorprofileException('Invalid --space value: ' . $space . ' (allowed: rgb|cmyk)');
        }

        $finder = new \wwaz\Colorprofile\Finder();
        $models = ($space !== null && $space !== '')
            ? $finder->space($space)->all()
            : $finder->all();

        foreach ($models as $model) {
            echo $model->name() . "\t" . $model->space() . "\t" . $model->filename() . PHP_EOL;
        }

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdListPaths(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $base = self::resolvePathOverride($opts);
        if ($base !== null) {
            putenv('COLORPROFILE_PROFILES_DIR=' . $base);
            $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;
        }

        foreach (Settings::getPaths() as $path) {
            echo $path . PHP_EOL;
        }

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdInfo(array $argv): int
    {
        $name = $argv[0] ?? '';
        if ($name === '') {
            fwrite(STDERR, "Usage: colorprofile info NAME\n");

            return 1;
        }
        $opts = self::parseOpts(array_slice($argv, 1));
        $manifest = new ProfileManifest($opts['manifest'] ?? null);
        $entry = $manifest->get($name);
        if ($entry === null) {
            throw new ColorprofileException('Unknown profile: ' . $name);
        }
        echo json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdInstall(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $all = ! empty($opts['all']);
        $force = ! empty($opts['force']);
        $base = self::resolvePathOverride($opts);
        if ($base !== null) {
            putenv('COLORPROFILE_PROFILES_DIR=' . $base);
            $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;
        }

        $manifest = new ProfileManifest($opts['manifest'] ?? null);

        if ($all) {
            $total = count($manifest->allSafeForBatch());
            if ($total === 0) {
                fwrite(STDERR, "No profiles marked safeForBatchInstall in the manifest.\n");

                return 0;
            }
            $ttyStderr = function_exists('stream_isatty') && @stream_isatty(STDERR);
            $noColorEnv = getenv('NO_COLOR');
            $useColor = $ttyStderr
                && ! (is_string($noColorEnv) && $noColorEnv !== '')
                && getenv('TERM') !== 'dumb';

            fwrite(STDERR, "Batch install: {$total} profile(s).\n");
            fflush(STDERR);

            $progress = new BatchInstallProgress($ttyStderr, $useColor);
            $progress->setTotal($total);

            $downloader = new ProfileDownloader();
            $downloader->setDownloadProgressHandler(static function (int $dltotal, int $dlnow) use ($progress): void {
                $progress->onDownloadProgress($dltotal, $dlnow);
            });

            $installer = new ProfileInstaller($manifest, $downloader);

            $beforeEach = static function (int $i, int $t, string $name) use ($progress): void {
                unset($t);
                $progress->beginProfile($i, $name);
            };

            $installed = 0;
            $skipped = 0;
            try {
                $index = 0;
                foreach ($installer->installAllSafeForBatch(false, ProfileInstaller::defaultProfileBaseDir(), $beforeEach) as $row) {
                    $index++;
                    $progress->stepFinished($index, $row['profile']);
                    $progress->clearProgressLine();
                    if ($row['status'] === 'skipped') {
                        $skipped++;
                    } else {
                        $installed++;
                    }
                }
            } finally {
                $downloader->setDownloadProgressHandler(null);
            }
            if ($ttyStderr) {
                fwrite(STDERR, PHP_EOL);
            }
            fwrite(STDERR, "Batch install complete: {$installed} installed, {$skipped} skipped.\n");

            return 0;
        }

        $installer = new ProfileInstaller($manifest);

        $name = $opts['_positional'][0] ?? '';
        if ($name === '') {
            fwrite(STDERR, "Usage: colorprofile install NAME   or   colorprofile install --all\n");

            return 1;
        }
        $r = $installer->installRegistryProfile($name, $force, ProfileInstaller::defaultProfileBaseDir());
        echo 'Installed ' . $name . ' -> ' . $r['installed'] . PHP_EOL;
        echo 'License metadata -> ' . $r['license'] . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdInstallUrl(array $argv): int
    {
        $url = $argv[0] ?? '';
        if ($url === '') {
            fwrite(STDERR, "Usage: colorprofile install-url URL --space=... --name=...\n");

            return 1;
        }
        $opts = self::parseOpts(array_slice($argv, 1));
        $space = $opts['space'] ?? '';
        $name = $opts['name'] ?? '';
        if ($space === '' || $name === '') {
            fwrite(STDERR, "install-url requires --space=rgb|cmyk and --name=Basename\n");

            return 1;
        }
        $force = ! empty($opts['force']);
        $base = self::resolvePathOverride($opts);
        if ($base !== null) {
            putenv('COLORPROFILE_PROFILES_DIR=' . $base);
            $_ENV['COLORPROFILE_PROFILES_DIR'] = $base;
        }

        $manifest = new ProfileManifest($opts['manifest'] ?? null);
        $installer = new ProfileInstaller($manifest);
        $r = $installer->installFromUserUrl(
            $url,
            $space,
            $name,
            isset($opts['license-url']) ? (string) $opts['license-url'] : null,
            isset($opts['sha256']) ? (string) $opts['sha256'] : null,
            isset($opts['file-in-archive']) ? (string) $opts['file-in-archive'] : null,
            $force,
            ProfileInstaller::defaultProfileBaseDir(),
        );
        echo 'Installed ' . $name . ' -> ' . $r['installed'] . PHP_EOL;
        echo 'License metadata -> ' . $r['license'] . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfig(array $argv): int
    {
        $action = $argv[0] ?? '';
        if ($action === '' || $action === 'help' || $action === '--help' || $action === '-h') {
            fwrite(STDERR, "Usage: colorprofile config set|add|remove|get|list|unset ...\n");

            return 1;
        }

        return match ($action) {
            'set' => self::cmdConfigSet($argv),
            'add' => self::cmdConfigAdd($argv),
            'remove' => self::cmdConfigRemove($argv),
            'get' => self::cmdConfigGet($argv),
            'list' => self::cmdConfigList(),
            'unset' => self::cmdConfigUnset($argv),
            default => self::unknown('config ' . $action),
        };
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfigSet(array $argv): int
    {
        $key = $argv[1] ?? '';
        $value = $argv[2] ?? '';
        if ($key === '' || $value === '') {
            fwrite(STDERR, "Usage: colorprofile config set KEY VALUE\n");

            return 1;
        }
        self::validateConfigSet($key, $value);
        ColorprofileCliConfig::set($key, $value);
        echo $key . '=' . ColorprofileCliConfig::get($key) . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfigGet(array $argv): int
    {
        $key = $argv[1] ?? '';
        if ($key === '') {
            fwrite(STDERR, "Usage: colorprofile config get KEY\n");

            return 1;
        }
        if (! ColorprofileCliConfig::isAllowedKey($key)) {
            throw new ColorprofileException('Unknown config key: ' . $key);
        }
        $value = ColorprofileCliConfig::get($key);
        if ($value === null) {
            fwrite(STDERR, "Config key not set: {$key}\n");

            return 1;
        }
        echo $value . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfigAdd(array $argv): int
    {
        $path = $argv[1] ?? '';
        if ($path === '') {
            fwrite(STDERR, "Usage: colorprofile config add PATH\n");

            return 1;
        }

        Settings::addPath($path);
        ColorprofileCliConfig::addProfileDir($path);
        echo 'Added ' . rtrim($path, '/\\') . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfigRemove(array $argv): int
    {
        $path = $argv[1] ?? '';
        if ($path === '') {
            fwrite(STDERR, "Usage: colorprofile config remove PATH\n");

            return 1;
        }

        $removed = ColorprofileCliConfig::removeProfileDir($path);
        if (! $removed) {
            fwrite(STDERR, "Path is not registered in config: {$path}\n");

            return 1;
        }
        echo 'Removed ' . rtrim($path, '/\\') . PHP_EOL;

        return 0;
    }

    private static function cmdConfigList(): int
    {
        $all = ColorprofileCliConfig::all();
        if ($all === []) {
            fwrite(STDERR, "Config is empty.\n");

            return 0;
        }
        foreach (ColorprofileCliConfig::allowedKeys() as $key) {
            if (isset($all[$key])) {
                echo $key . '=' . $all[$key] . PHP_EOL;
            }
        }

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfigUnset(array $argv): int
    {
        $key = $argv[1] ?? '';
        if ($key === '') {
            fwrite(STDERR, "Usage: colorprofile config unset KEY\n");

            return 1;
        }
        ColorprofileCliConfig::unset($key);
        echo 'Unset ' . $key . PHP_EOL;

        return 0;
    }

    private static function validateConfigSet(string $key, string $value): void
    {
        if (! ColorprofileCliConfig::isAllowedKey($key)) {
            throw new ColorprofileException('Unknown config key: ' . $key);
        }

        if ($key === 'profiles-dir') {
            Settings::addPath($value);

            return;
        }

        if ($key === 'default-profile-rgb') {
            self::validateProfileNameForSpace($value, 'rgb');

            return;
        }

        if ($key === 'default-profile-cmyk') {
            self::validateProfileNameForSpace($value, 'cmyk');
        }
    }

    private static function validateProfileNameForSpace(string $name, string $space): void
    {
        $manifest = new ProfileManifest();
        $entry = $manifest->get($name);
        if (is_array($entry) && ($entry['space'] ?? '') === $space) {
            return;
        }

        $base = ProfileInstaller::defaultProfileBaseDir();
        $local = $base . DIRECTORY_SEPARATOR . $space . DIRECTORY_SEPARATOR . $name . '.icc';
        if (is_file($local)) {
            return;
        }

        throw new ColorprofileException(
            'Unknown ' . $space . ' profile: ' . $name . '. Run: colorprofile list registry'
        );
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function resolvePathOverride(array $opts): ?string
    {
        if (isset($opts['path']) && is_string($opts['path']) && $opts['path'] !== '') {
            return $opts['path'];
        }
        $env = getenv('COLORPROFILE_PROFILES_DIR');
        if (is_string($env) && $env !== '') {
            return null;
        }
        $configured = ColorprofileCliConfig::get('profiles-dir');
        if ($configured !== null && $configured !== '') {
            return $configured;
        }

        return null;
    }

    /**
     * Supports: --key=value, --key value, --flag
     *
     * @param list<string> $argv
     * @return array<string, mixed>
     */
    private static function parseOpts(array $argv): array
    {
        $out = ['_positional' => []];
        for ($i = 0; $i < count($argv); $i++) {
            $a = $argv[$i];
            if (! str_starts_with($a, '--')) {
                $out['_positional'][] = $a;

                continue;
            }
            $a = substr($a, 2);
            if ($a === '') {
                continue;
            }
            if (str_contains($a, '=')) {
                [$k, $v] = explode('=', $a, 2);
                $out[$k] = $v;

                continue;
            }
            $k = $a;
            $next = $argv[$i + 1] ?? null;
            if ($k === 'all' || $k === 'force') {
                $out[$k] = true;

                continue;
            }
            if ($next !== null && ! str_starts_with((string) $next, '--')) {
                $out[$k] = $next;
                $i++;

                continue;
            }
            $out[$k] = true;
        }

        return $out;
    }
}
