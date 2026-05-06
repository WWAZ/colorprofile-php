<?php

declare(strict_types=1);

namespace wwaz\Colorprofile;

use wwaz\Colorprofile\Config\ConfigStore;
use wwaz\Colorprofile\Console\ColorprofileCliConfig;

/**
 * Installs ICC profiles into storage/profiles/{rgb|cmyk} and writes a .license.json sidecar.
 */
final class ProfileInstaller
{
    public function __construct(
        private ProfileManifest $manifest,
        private ProfileDownloader $downloader = new ProfileDownloader(),
        private ProfileArchive $archive = new ProfileArchive(),
    ) {
    }

    public static function defaultProfileBaseDir(): string
    {
        return ColorprofileCliConfig::resolvedProfilesDir();
    }

    /**
     * @return array{installed: string, license: string}
     */
    public function installRegistryProfile(string $name, bool $force = false, ?string $profileBaseDir = null): array
    {
        $entry = $this->manifest->get($name);
        if ($entry === null) {
            throw new ColorprofileException('Unknown registry profile: ' . $name);
        }
        if (empty($entry['redistributable'])) {
            throw new ColorprofileException('Profile is not marked redistributable: ' . $name);
        }

        $space = (string) $entry['space'];
        $icc = $this->resolveIccBinaryFromRegistryEntry($entry);
        $targetDir = $this->spaceDir($space, $profileBaseDir);
        $this->ensureDir($targetDir);

        $iccPath = $targetDir . DIRECTORY_SEPARATOR . $name . '.icc';
        $licensePath = $targetDir . DIRECTORY_SEPARATOR . $name . '.license.json';

        $this->writeIccFile($iccPath, $icc, $force);
        $this->writeLicenseSidecar($licensePath, [
            'profileName' => $name,
            'space' => $space,
            'installedAt' => gmdate('c'),
            'sourceType' => 'registry',
            'legalStatus' => 'curated',
            'source' => $entry['source'] ?? null,
            'kind' => $entry['kind'] ?? null,
            'sourceUrl' => $entry['kind'] === 'zip' ? ($entry['archiveUrl'] ?? null) : ($entry['downloadUrl'] ?? null),
            'fileInArchive' => $entry['fileInArchive'] ?? null,
            'verifiedSha256' => $entry['sha256'] ?? null,
            'licenseUrl' => $entry['licenseUrl'] ?? null,
            'licenseSummary' => $entry['licenseSummary'] ?? null,
        ], $force);
        $this->ensureDefaultAfterInstall($space, $name);

        return ['installed' => $iccPath, 'license' => $licensePath];
    }

    /**
     * Yields after each profile so callers can show progress while downloads run.
     *
     * @param (callable(int, int, string): void)|null $beforeEach Invoked as (1-based index, total, profileName) before each profile (including before download).
     *
     * @return \Generator<int, array{profile: string, status: 'installed'|'skipped', installed: string, license: string}>
     */
    public function installAllSafeForBatch(
        bool $force = false,
        ?string $profileBaseDir = null,
        ?callable $beforeEach = null,
        ?string $space = null,
    ): \Generator {
        if ($force) {
            throw new ColorprofileException('--force is not allowed with install --all');
        }
        if ($space !== null && $space !== 'rgb' && $space !== 'cmyk') {
            throw new ColorprofileException('Invalid batch install space: ' . $space . ' (allowed: rgb|cmyk)');
        }

        return $this->installAllSafeForBatchGenerator($profileBaseDir, $beforeEach, $space);
    }

    /**
     * @param (callable(int, int, string): void)|null $beforeEach
     *
     * @return \Generator<int, array{profile: string, status: 'installed'|'skipped', installed: string, license: string}>
     */
    private function installAllSafeForBatchGenerator(
        ?string $profileBaseDir,
        ?callable $beforeEach,
        ?string $space,
    ): \Generator {
        $entries = $this->manifest->allSafeForBatch($space);
        $total = count($entries);
        foreach ($entries as $idx => $entry) {
            $i = $idx + 1;
            $name = (string) $entry['name'];
            $beforeEach?->__invoke($i, $total, $name);

            $space = (string) $entry['space'];
            $targetDir = $this->spaceDir($space, $profileBaseDir);
            $iccPath = $targetDir . DIRECTORY_SEPARATOR . $name . '.icc';
            $licensePath = $targetDir . DIRECTORY_SEPARATOR . $name . '.license.json';

            if (file_exists($iccPath) && file_exists($licensePath)) {
                yield [
                    'profile' => $name,
                    'status' => 'skipped',
                    'installed' => $iccPath,
                    'license' => $licensePath,
                ];

                continue;
            }

            $r = $this->installRegistryProfile($name, false, $profileBaseDir);
            yield [
                'profile' => $name,
                'status' => 'installed',
                'installed' => $r['installed'],
                'license' => $r['license'],
            ];
        }
    }

    /**
     * @return array{installed: string, license: string}
     */
    public function installFromUserUrl(
        string $url,
        string $space,
        string $name,
        ?string $licenseUrl,
        ?string $expectedSha256,
        ?string $fileInArchive,
        bool $force = false,
        ?string $profileBaseDir = null,
    ): array {
        $space = strtolower($space);
        if ($space !== 'rgb' && $space !== 'cmyk') {
            throw new ColorprofileException('--space must be rgb or cmyk');
        }
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            throw new ColorprofileException('Invalid --name');
        }

        $parsedPath = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $lower = strtolower($parsedPath);
        $isZip = str_ends_with($lower, '.zip');
        $isIcc = str_ends_with($lower, '.icc');

        if ($isZip) {
            if ($fileInArchive === null || $fileInArchive === '') {
                throw new ColorprofileException('ZIP URLs require --file-in-archive=path/inside.zip');
            }
            if (str_contains($fileInArchive, '..') || str_starts_with($fileInArchive, '/')) {
                throw new ColorprofileException('Invalid --file-in-archive');
            }
            $zipBinary = $this->downloader->fetch($url);
            if ($expectedSha256 !== null && $expectedSha256 !== '') {
                $this->assertSha256($zipBinary, $expectedSha256, 'downloaded ZIP');
            }
            $icc = $this->archive->extractOne($zipBinary, $fileInArchive);
        } elseif ($isIcc) {
            $icc = $this->downloader->fetch($url);
            if ($expectedSha256 !== null && $expectedSha256 !== '') {
                $this->assertSha256($icc, $expectedSha256, 'downloaded ICC');
            }
        } else {
            throw new ColorprofileException('URL must end with .icc or .zip (or use a path that ends with these extensions).');
        }

        $targetDir = $this->spaceDir($space, $profileBaseDir);
        $this->ensureDir($targetDir);
        $iccPath = $targetDir . DIRECTORY_SEPARATOR . $name . '.icc';
        $licensePath = $targetDir . DIRECTORY_SEPARATOR . $name . '.license.json';

        $this->writeIccFile($iccPath, $icc, $force);
        $this->writeLicenseSidecar($licensePath, [
            'profileName' => $name,
            'space' => $space,
            'installedAt' => gmdate('c'),
            'sourceType' => 'user-provided-url',
            'legalStatus' => 'user-responsibility',
            'sourceUrl' => $url,
            'fileInArchive' => $fileInArchive,
            'verifiedSha256' => $expectedSha256,
            'licenseUrl' => $licenseUrl,
            'licenseSummary' => 'User-provided URL; compliance with license terms is the responsibility of the user.',
        ], $force);
        $this->ensureDefaultAfterInstall($space, $name);

        return ['installed' => $iccPath, 'license' => $licensePath];
    }

    private function ensureDefaultAfterInstall(string $space, string $profileName): void
    {
        $key = 'default-' . $space;
        $current = ColorprofileCliConfig::get($key);
        if ($current === null || trim($current) === '') {
            ColorprofileCliConfig::set($key, ConfigStore::normalizeProfileName($profileName) ?? $profileName);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeLicenseSidecar(string $licensePath, array $payload, bool $force): void
    {
        if (file_exists($licensePath) && ! $force) {
            throw new ColorprofileException('License file already exists (use --force): ' . $licensePath);
        }
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($licensePath, $json . "\n") === false) {
            throw new ColorprofileException('Cannot write license file: ' . $licensePath);
        }
    }

    private function writeIccFile(string $iccPath, string $iccBinary, bool $force): void
    {
        if (file_exists($iccPath) && ! $force) {
            throw new ColorprofileException('Profile already exists (use --force): ' . $iccPath);
        }
        if (file_put_contents($iccPath, $iccBinary) === false) {
            throw new ColorprofileException('Cannot write profile: ' . $iccPath);
        }
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function resolveIccBinaryFromRegistryEntry(array $entry): string
    {
        $kind = $entry['kind'] ?? '';
        if ($kind === 'file') {
            $url = (string) $entry['downloadUrl'];
            $data = $this->downloader->fetch($url);
            $this->assertSha256($data, (string) $entry['sha256'], 'registry file payload');

            return $data;
        }
        if ($kind === 'zip') {
            $url = (string) $entry['archiveUrl'];
            $zip = $this->downloader->fetch($url);
            $this->assertSha256($zip, (string) $entry['sha256'], 'registry ZIP archive');
            $inside = (string) $entry['fileInArchive'];

            return $this->archive->extractOne($zip, $inside);
        }

        throw new ColorprofileException('Unsupported registry kind');
    }

    private function assertSha256(string $data, string $expectedHex, string $label): void
    {
        $expectedHex = strtolower(trim($expectedHex));
        if (! preg_match('/^[a-f0-9]{64}$/', $expectedHex)) {
            throw new ColorprofileException('Invalid sha256 format');
        }
        $actual = hash('sha256', $data);
        if ($actual !== $expectedHex) {
            throw new ColorprofileException('SHA-256 mismatch for ' . $label . ': expected ' . $expectedHex . ' got ' . $actual);
        }
    }

    private function spaceDir(string $space, ?string $profileBaseDir): string
    {
        $base = $profileBaseDir ?? self::defaultProfileBaseDir();

        return $base . DIRECTORY_SEPARATOR . $space;
    }

    private function ensureDir(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }
        if (! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new ColorprofileException('Cannot create directory: ' . $dir);
        }
    }
}
