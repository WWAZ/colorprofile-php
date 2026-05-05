# Third-party ICC profiles

This package **does not ship ICC profile binaries**. Profiles are installed at runtime using the `colorprofile` CLI and a curated registry manifest (`resources/profiles.json`).

## Registry sources

- **ECI (European Color Initiative)** — offset and exchange profiles downloaded from `https://eci.org/` (see each entry’s `licenseUrl` in the manifest). Terms and documentation are provided inside the official ECI ZIP packages.
- **ICC (International Color Consortium)** — sRGB profiles downloaded from `https://registry.color.org/`. Licensing language is published on the ICC registry pages referenced in the manifest.

## User-provided URLs (`install-url`)

Installing from an arbitrary URL is a **deliberate user action**. The package records `legalStatus: user-responsibility` in the generated `*.license.json` sidecar. You must ensure you have the right to download, use, and redistribute those files.

## Not included

Adobe CMYK/RGB ICC profiles and similar vendor bundles are **not** offered through the curated registry, because their redistribution is governed by separate license agreements.
