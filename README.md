# colorprofile-php

[![CI](https://github.com/wwaz/colorprofile-php/actions/workflows/ci.yml/badge.svg)](https://github.com/wwaz/colorprofile-php/actions/workflows/ci.yml)
[![Static Analysis](https://github.com/wwaz/colorprofile-php/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/wwaz/colorprofile-php/actions/workflows/static-analysis.yml)
[![Lint](https://github.com/wwaz/colorprofile-php/actions/workflows/lint.yml/badge.svg)](https://github.com/wwaz/colorprofile-php/actions/workflows/lint.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A PHP library and CLI for **installing, managing, and resolving ICC color profiles** in web-to-print workflows.

## Requirements

- PHP `^8.1`
- PHP extensions: `ext-json`, `ext-zip`
- Optional but recommended: `ext-curl` for robust HTTP downloads

## Installation

```bash
composer require wwaz/colorprofile-php
```

## Quickstart

```bash
# Configure profiles root (contains rgb/ and cmyk/)
vendor/bin/colorprofile config set profiles-dir /absolute/path/to/profiles_root

# Add/remove additional profile roots
vendor/bin/colorprofile config add /absolute/path/to/another_profiles_root
vendor/bin/colorprofile config remove /absolute/path/to/another_profiles_root

# Install a curated profile
vendor/bin/colorprofile install ISOcoated_v2_eci
```

```php
<?php

$profile = colorprofile()->cmyk();
echo $profile->filename();
```

## CLI usage

### List and inspect curated profiles

```bash
vendor/bin/colorprofile list registry
vendor/bin/colorprofile info ISOcoated_v2_eci
```

### List installed profiles and profile paths

```bash
# Installed profiles from registered paths
vendor/bin/colorprofile list installed

# Installed profiles limited to one color space
vendor/bin/colorprofile list installed --space=cmyk

# Registered profile base directories
vendor/bin/colorprofile list paths
```

### Install profiles

```bash
# Single curated profile
vendor/bin/colorprofile install ISOcoated_v2_eci

# All profiles marked safeForBatchInstall in the registry
vendor/bin/colorprofile install --all

# Install from a URL you trust
vendor/bin/colorprofile install-url https://example.com/foo.icc --space=cmyk --name=Foo \
  --license-url=https://example.com/terms --sha256=...
```

### Configure defaults

```bash
vendor/bin/colorprofile config set default-profile-cmyk ISOcoated_v2_eci
vendor/bin/colorprofile config set default-profile-rgb sRGB_v4_ICC_preference
vendor/bin/colorprofile config list
```

### Configuration precedence

1. CLI `--path=/absolute/path`
2. Environment variable `COLORPROFILE_PROFILES_DIR`
3. Persisted CLI config (`profiles-dir`)
4. Package default: `<package>/storage/profiles`

Optional env var:
- `COLORPROFILE_CONFIG_FILE` to point to a custom CLI config JSON file.

### Manage profile roots in config

```bash
# Replace configured paths with one root
vendor/bin/colorprofile config set profiles-dir /absolute/path/to/profiles_root

# Append another root (keeps existing roots)
vendor/bin/colorprofile config add /absolute/path/to/another_profiles_root

# Remove one root
vendor/bin/colorprofile config remove /absolute/path/to/another_profiles_root
```

## PHP usage

```php
<?php

$profile = wwaz\Colorprofile\Facades\Finder::cmyk();
// or
$profile = colorprofile()->cmyk();

echo $profile->name();
// ISOcoated_v2_eci

echo $profile->filename();
// absolute path to the .icc file

echo $profile->space();
// rgb|cmyk
```

## Settings API

```php
<?php

wwaz\Colorprofile\Settings::path('/your/path/to/profiles');
wwaz\Colorprofile\Settings::defaultProfile('cmyk', 'ISOcoated_v2_eci');
wwaz\Colorprofile\Settings::defaultProfile('rgb', 'sRGB_v4_ICC_preference');
```

## Quality checks

```bash
composer lint
composer analyse
composer test
```

## Versioning and stability

This project follows Semantic Versioning.

## Security and licensing

- Source code is licensed under MIT (`LICENSE`).
- ICC profiles are third-party assets with separate terms (`THIRD_PARTY_PROFILES.md`).
- For private vulnerability disclosure, see `SECURITY.md`.
