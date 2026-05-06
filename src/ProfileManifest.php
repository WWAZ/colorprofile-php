<?php

declare(strict_types=1);

namespace wwaz\Colorprofile;

/**
 * Loads and validates resources/profiles.json (curated registry).
 */
final class ProfileManifest
{
    /** @var array<string, array<string, mixed>> */
    private array $byName = [];

    /**
     * @param string|null $jsonPath Absolute path to profiles.json; null = default package path.
     */
    public function __construct(private ?string $jsonPath = null)
    {
        $path = $jsonPath ?? (self::defaultJsonPath());
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new ColorprofileException('Cannot read manifest: ' . $path);
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! isset($data['profiles']) || ! is_array($data['profiles'])) {
            throw new ColorprofileException('Invalid manifest: missing profiles array');
        }
        foreach ($data['profiles'] as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = $entry['name'] ?? null;
            if (! is_string($name) || $name === '') {
                throw new ColorprofileException('Invalid manifest: profile without name');
            }
            $this->validateEntry($name, $entry);
            $this->byName[$name] = $entry;
        }
    }

    public static function defaultJsonPath(): string
    {
        return dirname(__DIR__) . '/resources/profiles.json';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values($this->byName);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $name): ?array
    {
        return $this->byName[$name] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allSafeForBatch(?string $space = null): array
    {
        $out = [];
        foreach ($this->byName as $entry) {
            if ($space !== null && ($entry['space'] ?? null) !== $space) {
                continue;
            }
            if (! empty($entry['safeForBatchInstall']) && ! empty($entry['redistributable'])) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function validateEntry(string $name, array $entry): void
    {
        $space = $entry['space'] ?? null;
        if ($space !== 'rgb' && $space !== 'cmyk') {
            throw new ColorprofileException('Invalid manifest for ' . $name . ': space must be rgb or cmyk');
        }
        $kind = $entry['kind'] ?? null;
        if ($kind !== 'zip' && $kind !== 'file') {
            throw new ColorprofileException('Invalid manifest for ' . $name . ': kind must be zip or file');
        }
        if ($kind === 'zip') {
            foreach (['archiveUrl', 'fileInArchive', 'sha256'] as $key) {
                if (empty($entry[$key]) || ! is_string($entry[$key])) {
                    throw new ColorprofileException('Invalid manifest for ' . $name . ': missing ' . $key);
                }
            }
            $this->assertNoPathTraversal($entry['fileInArchive']);
        } else {
            foreach (['downloadUrl', 'sha256'] as $key) {
                if (empty($entry[$key]) || ! is_string($entry[$key])) {
                    throw new ColorprofileException('Invalid manifest for ' . $name . ': missing ' . $key);
                }
            }
        }
        if (empty($entry['licenseUrl']) || ! is_string($entry['licenseUrl'])) {
            throw new ColorprofileException('Invalid manifest for ' . $name . ': missing licenseUrl');
        }
    }

    private function assertNoPathTraversal(string $pathInsideArchive): void
    {
        if (str_contains($pathInsideArchive, '..') || str_starts_with($pathInsideArchive, '/')) {
            throw new ColorprofileException('Invalid fileInArchive path: ' . $pathInsideArchive);
        }
    }
}
