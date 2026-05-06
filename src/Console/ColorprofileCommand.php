<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Console;

use wwaz\Colorprofile\ColorprofileException;
use wwaz\Colorprofile\Model;
use wwaz\Colorprofile\ProfileDownloader;
use wwaz\Colorprofile\ProfileInstaller;
use wwaz\Colorprofile\ProfileManifest;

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
                'remove' => self::cmdRemove($argv),
                'config' => self::cmdConfig($argv),
                'init' => self::cmdInit($argv),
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
  colorprofile init [--force]
  colorprofile list registry [--manifest=PATH]
  colorprofile list installed [--rgb|--cmyk]
  colorprofile info NAME [--manifest=PATH]
  colorprofile install NAME [--manifest=PATH] [--force]
  colorprofile install (all|--all) [--manifest=PATH]
  colorprofile install --rgb|--cmyk [--manifest=PATH]
  colorprofile install-url URL --space=rgb|cmyk --name=Basename \\
      [--manifest=PATH] [--license-url=URL] [--sha256=HEX] \\
      [--file-in-archive=PATH_INSIDE_ZIP] [--force]
  colorprofile remove NAME_OR_PATH
  colorprofile config set path VALUE
  colorprofile config set default-rgb NAME_OR_PATH
  colorprofile config set default-cmyk NAME_OR_PATH
  colorprofile config get path|default-rgb|default-cmyk

Notes:
  Config file path: <project-root>/.colorprofile.config.json
  Run `colorprofile init` once after composer require.
  install all / --all only installs profiles marked safeForBatchInstall in the registry manifest.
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
            fwrite(STDERR, "Usage: colorprofile list registry|installed ...\n");

            return 1;
        }

        return match ($sub) {
            'registry' => self::cmdListRegistry(array_slice($argv, 1)),
            'installed' => self::cmdListInstalled(array_slice($argv, 1)),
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
        $space = self::resolveListInstalledSpace($opts);

        $finder = new \wwaz\Colorprofile\Finder();
        $models = ($space !== null && $space !== '')
            ? $finder->space($space)->all()
            : $finder->all();

        foreach ($models as $model) {
            echo $model->filename() . PHP_EOL;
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
        $finder = new \wwaz\Colorprofile\Finder();
        $installed = $finder->find($name);
        if ($entry === null && $installed === null) {
            throw new ColorprofileException('Unknown profile: ' . $name . ' (registry + installed)');
        }
        $payload = [
            'name' => $installed?->name() ?? ($entry['name'] ?? $name),
            'space' => $installed?->space() ?? ($entry['space'] ?? null),
            'filename' => $installed?->filename(),
            'isDefault' => self::isDefaultProfile($installed),
            'source' => $entry['source'] ?? null,
            'registry' => $entry,
        ];

        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdInstall(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $subject = $opts['_positional'][0] ?? '';
        $batchSpace = self::batchInstallSpace($opts);
        $all = $subject === 'all' || !empty($opts['all']) || $batchSpace !== null;
        $force = ! empty($opts['force']);

        if (!$all && $subject === '') {
            fwrite(STDERR, "Usage: colorprofile install NAME   or   colorprofile install (all|--all)|--rgb|--cmyk\n");

            return 1;
        }
        if (!empty($opts['all']) && $subject !== '' && $subject !== 'all') {
            throw new ColorprofileException('Cannot use --all with a profile name; use "install NAME" or "install --all".');
        }
        if ($batchSpace !== null && $subject !== '' && $subject !== 'all') {
            throw new ColorprofileException('Cannot combine --' . $batchSpace . ' with profile name: ' . $subject);
        }

        ColorprofileCliConfig::resolvedProfilesDir();

        $manifest = new ProfileManifest($opts['manifest'] ?? null);

        if ($all) {
            $batchEntries = $manifest->allSafeForBatch($batchSpace);
            $total = count($batchEntries);
            if ($total === 0) {
                $scope = $batchSpace !== null ? ' for ' . $batchSpace : '';
                fwrite(STDERR, "No profiles marked safeForBatchInstall{$scope} in the manifest.\n");

                return 0;
            }
            $scope = $batchSpace !== null ? ' (' . $batchSpace . ')' : '';
            fwrite(STDERR, "Batch install{$scope}: {$total} profile(s).\n");
            fflush(STDERR);

            $progress = self::createInstallProgress($total);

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
                foreach ($installer->installAllSafeForBatch(false, null, $beforeEach, $batchSpace) as $row) {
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
            if (self::stderrIsTty()) {
                fwrite(STDERR, PHP_EOL);
            }
            self::ensureBatchDefaults($batchEntries, $batchSpace);
            fwrite(STDERR, "Batch install complete: {$installed} installed, {$skipped} skipped.\n");

            return 0;
        }

        $name = $subject;
        $progress = self::createInstallProgress(1);
        $downloader = new ProfileDownloader();
        $downloader->setDownloadProgressHandler(static function (int $dltotal, int $dlnow) use ($progress): void {
            $progress->onDownloadProgress($dltotal, $dlnow);
        });
        $installer = new ProfileInstaller($manifest, $downloader);

        $progress->beginProfile(1, $name);
        try {
            $r = $installer->installRegistryProfile($name, $force, null);
            $progress->stepFinished(1, $name);
            $progress->clearProgressLine();
        } finally {
            $downloader->setDownloadProgressHandler(null);
        }
        if (self::stderrIsTty()) {
            fwrite(STDERR, PHP_EOL);
        }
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

        ColorprofileCliConfig::resolvedProfilesDir();

        $manifest = new ProfileManifest($opts['manifest'] ?? null);

        $progress = self::createInstallProgress(1);
        $downloader = new ProfileDownloader();
        $downloader->setDownloadProgressHandler(static function (int $dltotal, int $dlnow) use ($progress): void {
            $progress->onDownloadProgress($dltotal, $dlnow);
        });
        $installer = new ProfileInstaller($manifest, $downloader);

        $progress->beginProfile(1, (string) $name);
        try {
            $r = $installer->installFromUserUrl(
                $url,
                $space,
                $name,
                isset($opts['license-url']) ? (string) $opts['license-url'] : null,
                isset($opts['sha256']) ? (string) $opts['sha256'] : null,
                isset($opts['file-in-archive']) ? (string) $opts['file-in-archive'] : null,
                $force,
                null,
            );
            $progress->stepFinished(1, (string) $name);
            $progress->clearProgressLine();
        } finally {
            $downloader->setDownloadProgressHandler(null);
        }
        if (self::stderrIsTty()) {
            fwrite(STDERR, PHP_EOL);
        }
        echo 'Installed ' . $name . ' -> ' . $r['installed'] . PHP_EOL;
        echo 'License metadata -> ' . $r['license'] . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdRemove(array $argv): int
    {
        $search = $argv[0] ?? '';
        if ($search === '') {
            fwrite(STDERR, "Usage: colorprofile remove NAME_OR_PATH\n");

            return 1;
        }

        $finder = new \wwaz\Colorprofile\Finder();
        $model = $finder->find($search);
        if ($model === null && is_file($search)) {
            $model = $finder->find(pathinfo($search, PATHINFO_BASENAME));
        }
        if ($model === null) {
            throw new ColorprofileException('Installed profile not found: ' . $search);
        }

        $icc = $model->filename();
        $license = dirname($icc) . DIRECTORY_SEPARATOR . $model->name() . '.license.json';
        if (is_file($icc) && !@unlink($icc)) {
            throw new ColorprofileException('Could not remove profile file: ' . $icc);
        }
        if (is_file($license) && !@unlink($license)) {
            throw new ColorprofileException('Could not remove license file: ' . $license);
        }

        $defaultKey = 'default-' . $model->space();
        $currentDefault = ColorprofileCliConfig::get($defaultKey);
        if ($currentDefault !== null && pathinfo($currentDefault, PATHINFO_FILENAME) === $model->name()) {
            ColorprofileCliConfig::unset($defaultKey);
            fwrite(STDERR, 'Warning: removed default ' . $model->space() . " profile. Set a new default with config set.\n");
        }

        echo 'Removed ' . $model->name() . PHP_EOL;

        return 0;
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdConfig(array $argv): int
    {
        $action = $argv[0] ?? '';
        if ($action === '' || $action === 'help' || $action === '--help' || $action === '-h') {
            fwrite(STDERR, "Usage: colorprofile config set|get ...\n");

            return 1;
        }

        return match ($action) {
            'set' => self::cmdConfigSet($argv),
            'get' => self::cmdConfigGet($argv),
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
        if ($key === 'path') {
            self::moveProfilesToNewPath($value, !empty(self::parseOpts(array_slice($argv, 3))['force']));
        }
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
            fwrite(STDERR, "Usage: colorprofile config get path|default-rgb|default-cmyk\n");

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

    private static function validateConfigSet(string $key, string $value): void
    {
        if ($key === 'path') {
            return;
        }

        if ($key === 'default-rgb') {
            self::validateProfileNameForSpace($value, 'rgb');

            return;
        }

        if ($key === 'default-cmyk') {
            self::validateProfileNameForSpace($value, 'cmyk');
            return;
        }

        throw new ColorprofileException('Unknown config key: ' . $key);
    }

    private static function validateProfileNameForSpace(string $name, string $space): void
    {
        $manifest = new ProfileManifest();
        $entry = $manifest->get($name);
        if (is_array($entry) && ($entry['space'] ?? '') === $space) {
            return;
        }

        $finder = new \wwaz\Colorprofile\Finder();
        $local = $finder->find($name);
        if ($local !== null && $local->space() === $space) {
            return;
        }

        throw new ColorprofileException(
            'Unknown ' . $space . ' profile: ' . $name . '. Run: colorprofile list registry'
        );
    }

    private static function moveProfilesToNewPath(string $newPath, bool $force): void
    {
        $oldBase = ColorprofileCliConfig::resolvedProfilesDir();
        $configPath = ColorprofileCliConfig::path();
        $newBase = \wwaz\Colorprofile\Config\ConfigStore::resolvePath($configPath, $newPath);

        foreach ([$newBase, $newBase . DIRECTORY_SEPARATOR . 'rgb', $newBase . DIRECTORY_SEPARATOR . 'cmyk'] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new ColorprofileException('Cannot create target directory: ' . $dir);
            }
            if (!is_writable($dir)) {
                throw new ColorprofileException('Target directory not writable: ' . $dir);
            }
        }

        if (!is_dir($oldBase)) {
            return;
        }

        foreach (['rgb', 'cmyk'] as $space) {
            $sourceDir = $oldBase . DIRECTORY_SEPARATOR . $space;
            if (!is_dir($sourceDir)) {
                continue;
            }
            foreach ((array)scandir($sourceDir) as $filename) {
                if ($filename === '.' || $filename === '..') {
                    continue;
                }
                $source = $sourceDir . DIRECTORY_SEPARATOR . $filename;
                if (!is_file($source)) {
                    continue;
                }
                $target = $newBase . DIRECTORY_SEPARATOR . $space . DIRECTORY_SEPARATOR . $filename;
                if (is_file($target) && !$force) {
                    throw new ColorprofileException('File collision while moving profiles: ' . $target . ' (use --force)');
                }
                if (is_file($target) && $force && !@unlink($target)) {
                    throw new ColorprofileException('Cannot overwrite existing file: ' . $target);
                }
                if (!@rename($source, $target)) {
                    if (!@copy($source, $target) || !@unlink($source)) {
                        throw new ColorprofileException('Failed to move profile file: ' . $source . ' -> ' . $target);
                    }
                }
            }
        }
    }

    /**
     * @param list<string> $argv
     */
    private static function cmdInit(array $argv): int
    {
        $opts = self::parseOpts($argv);
        $force = !empty($opts['force']);
        ColorprofileCliConfig::initialize($force);
        echo "Initialized .colorprofile.config.json\n";

        return 0;
    }

    private static function isDefaultProfile(?Model $model): bool
    {
        if ($model === null) {
            return false;
        }

        $default = ColorprofileCliConfig::get('default-' . $model->space());
        if ($default === null) {
            return false;
        }

        return pathinfo($default, PATHINFO_FILENAME) === $model->name();
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function batchInstallSpace(array $opts): ?string
    {
        $rgb = !empty($opts['rgb']);
        $cmyk = !empty($opts['cmyk']);
        if ($rgb && $cmyk) {
            throw new ColorprofileException('Use only one batch install space: --rgb or --cmyk');
        }

        return $rgb ? 'rgb' : ($cmyk ? 'cmyk' : null);
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function resolveListInstalledSpace(array $opts): ?string
    {
        $rgb = !empty($opts['rgb']);
        $cmyk = !empty($opts['cmyk']);
        if ($rgb && $cmyk) {
            throw new ColorprofileException('Use only one color space: --rgb or --cmyk');
        }
        $fromFlags = $rgb ? 'rgb' : ($cmyk ? 'cmyk' : null);

        $rawSpace = isset($opts['space']) ? (string) $opts['space'] : '';
        $fromSpace = $rawSpace !== '' ? strtolower($rawSpace) : null;
        if ($fromSpace !== null && $fromSpace !== 'rgb' && $fromSpace !== 'cmyk') {
            throw new ColorprofileException('Invalid --space value: ' . $rawSpace . ' (allowed: rgb|cmyk)');
        }
        if ($fromFlags !== null && $fromSpace !== null && $fromFlags !== $fromSpace) {
            throw new ColorprofileException('Conflicting color space: use only --rgb|--cmyk or a matching --space=');
        }

        return $fromFlags ?? $fromSpace;
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private static function ensureBatchDefaults(array $entries, ?string $space): void
    {
        foreach ($entries as $entry) {
            $entrySpace = (string) ($entry['space'] ?? '');
            if ($space !== null && $entrySpace !== $space) {
                continue;
            }
            $key = 'default-' . $entrySpace;
            if (($entrySpace === 'rgb' || $entrySpace === 'cmyk') && ColorprofileCliConfig::get($key) === null) {
                ColorprofileCliConfig::set($key, (string) $entry['name']);
            }
        }
    }

    private static function createInstallProgress(int $total): BatchInstallProgress
    {
        $ttyStderr = self::stderrIsTty();
        $noColorEnv = getenv('NO_COLOR');
        $useColor = $ttyStderr
            && ! (is_string($noColorEnv) && $noColorEnv !== '')
            && getenv('TERM') !== 'dumb';

        $progress = new BatchInstallProgress($ttyStderr, $useColor);
        $progress->setTotal($total);

        return $progress;
    }

    private static function stderrIsTty(): bool
    {
        return function_exists('stream_isatty') && @stream_isatty(STDERR);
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
            if ($k === 'all' || $k === 'force' || $k === 'rgb' || $k === 'cmyk') {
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
