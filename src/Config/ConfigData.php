<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Config;

final class ConfigData
{
    public function __construct(
        public readonly string $path,
        public readonly ?string $defaultRgb,
        public readonly ?string $defaultCmyk,
        public readonly string $configPath,
    ) {
    }

    /**
     * @return array{path: string, default: array{rgb: ?string, cmyk: ?string}}
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'default' => [
                'rgb' => $this->defaultRgb,
                'cmyk' => $this->defaultCmyk,
            ],
        ];
    }
}
