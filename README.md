# colorprofile-php

A PHP library for **managing installation and resolving ICC color profiles** in a web-to-print workflow.

## Usage

### Install color profiles

Once the package is set up, installing a curated set of ICC profiles is a single command:

```bash
vendor/bin/colorprofile install --all
```

> **Note:** This package does not bundle any ICC profile binaries. Use the CLI to install curated profiles, or place profiles you're licensed to use into your profiles directory manually.

### Set default profile

Switching the default CMYK or RGB profile is a single CLI command:

```bash
vendor/bin/colorprofile config set default-profile-cmyk ISOuncoatedyellowish
```

> **Note:** Default profiles are pre-configured out of the box — `ISOcoated_v2_eci` for CMYK and `sRGB_v4_ICC_preference` for RGB.

### Resolve profile

Resolving a profile in PHP is equally straightforward:

```php
$profile = colorprofile()->cmyk();
$profile->filename(); // absolute path to the resolved .icc file
```

---

## Installation

**1. Require via Composer**
```bash
composer require wwaz/colorprofile-php
composer install
```

**2. Set your profiles root directory**

Persist a profiles root via the CLI config (the `rgb/` and `cmyk/` subfolders are created automatically when needed):

```bash
vendor/bin/colorprofile config set profiles-dir /absolute/path/to/profiles_root
```

Alternatively, set the `COLORPROFILE_PROFILES_DIR` environment variable, or override the path per-command with `--path=/absolute/path/to/profiles_root`. If neither is configured, profiles are installed into `<package>/storage/profiles` by default.

**3. Install profiles**

Profile binaries are stored locally under `./rgb` and `./cmyk` subdirectories inside your profiles root. You can either place `.icc` files there manually, or use the CLI to download them:

```bash
# List curated registry profiles (see resources/profiles.json)
vendor/bin/colorprofile list

# Show registry metadata for one profile
vendor/bin/colorprofile info ISOcoated_v2_eci

# Install one curated profile into <profiles_root>/{rgb|cmyk}
vendor/bin/colorprofile install ISOcoated_v2_eci

# Install all profiles marked safeForBatchInstall in the registry
vendor/bin/colorprofile install --all

# Persist CLI config
vendor/bin/colorprofile config set default-profile-cmyk ISOcoated_v2_eci
vendor/bin/colorprofile config set default-profile-rgb sRGB_v4_ICC_preference
vendor/bin/colorprofile config list

# Install from a URL you trust (your legal responsibility)
vendor/bin/colorprofile install-url https://example.com/foo.icc --space=cmyk --name=Foo \
  --license-url=https://example.com/terms --sha256=... # sha256 optional but recommended
```

---

## PHP usage

```php
$profile = wwaz\Colorprofile\Facades\Finder::cmyk();
// or
$profile = colorprofile()->cmyk();

$profile->name();       // e.g. ISOcoated_v2_eci
$profile->filename();   // absolute path to the .icc file
$profile->space();      // rgb|cmyk
```

---

## Settings

```php
// Sets the profiles root; rgb/ and cmyk/ subfolders are created automatically if missing.
wwaz\Colorprofile\Settings::path('/your/path/to/profiles');

wwaz\Colorprofile\Settings::defaultProfile('cmyk', 'ISOcoated_v2_eci');
wwaz\Colorprofile\Settings::defaultProfile('rgb', 'sRGB_v4_ICC_preference');
```

---

## Licensing

- **PHP source code** — MIT License (see `LICENSE`)
- **ICC profiles** — third-party assets with their own terms; see `THIRD_PARTY_PROFILES.md` and each profile's `*.license.json` sidecar after installation