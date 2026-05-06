# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed
- Hard-cut redesign to a single central config file: `.colorprofile.config.json`.
- Removed multi-path profile handling; only one configured profile root is supported.
- Reworked CLI config keys to `path`, `default-rgb`, and `default-cmyk`.
- Replaced `install --all` with `install all`.

### Added
- `colorprofile init` command to explicitly create config and profile directories.
- `colorprofile remove` command to remove installed profiles by name or path.
- Automatic default assignment after successful installs when defaults are unset.

### Removed
- CLI commands: `config add`, `config remove`, `config list`, `config unset`, and `list paths`.
- Runtime environment/path override flow (`--path`, `COLORPROFILE_PROFILES_DIR`).

## [0.1.0] - 2026-05-05

### Added
- Initial public release of `wwaz/colorprofile-php`.
- CLI for listing, inspecting, and installing curated ICC profiles.
- Runtime profile resolver and configurable defaults for RGB/CMYK workflows.
