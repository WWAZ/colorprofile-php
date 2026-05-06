<?php

namespace wwaz\Colorprofile;

use wwaz\Colorprofile\Config\ConfigStore;
use wwaz\Colorprofile\Console\ColorprofileCliConfig;

class Settings
{
    /**
     * Instance.
     *
     * @var SettingsClass
     */
    protected static $instance;

    /**
     * Returns instance.
     *
     * @return SettingsClass
     */
    protected static function getInstance()
    {
        if (!self::$instance) {
            self::$instance = new SettingsClass();
        }
        return self::$instance;
    }

    /**
     * Calls static methods on instance.
     *
     * @param string $name
     * @param array $arguments
     * @return mixed
     */
    public static function __callStatic($name, $arguments)
    {
        return self::getInstance()->$name(...$arguments);
    }

    public static function useRuntimePath(?string $path): void
    {
        ColorprofileCliConfig::useRuntimeProfilesDir($path);
        self::$instance = null;
    }
}

class SettingsClass
{
    /**
     * Default color space.
     *
     * @var string – rgb|cmyk
     */
    protected $defaultSpace = 'rgb';

    /**
     * Default color profiles
     * for rgb and cmyk color space.
     *
     * @var array
     */
    protected $defaultProfile = [
        'rgb' => null,
        'cmyk' => null
    ];

    protected string $profilePath;

    /**
     * Constructor.
     *
     */
    public function __construct()
    {
        $this->reloadFromConfig();
    }

    /**
     * Sets or returns path/to/profiles
     * and resets already set paths.
     *
     * @param string $path
     * @return string|self
     */
    public function path(?string $path = null): string|self
    {
        if ($path !== null) {
            ColorprofileCliConfig::set('path', $path);
            $this->reloadFromConfig();

            return $this;
        }

        return $this->profilePath;
    }

    /**
     * Sets or returns default color space.
     *
     * @param string $val
     * @return string|self
     */
    public function defaultSpace(?string $val = null)
    {
        if( $val ){
            $this->defaultSpace = $val;
            return $this;
        }
        return $this->defaultSpace;
    }

    /**
     * Returns true when given color space exists.
     *
     * @param string $space
     * @return bool
     */
    public function spaceExists(string $space)
    {
        return isset($this->defaultProfile[strtolower($space)]);
    }

    /**
     * Sets or returns default color profile name
     * for given colorspace.
     *
     * @param string $space
     * @param string $name
     * @return string|self
     */
    public function defaultProfile(string $space, $name = null)
    {
        $space = strtolower($space);
        if (!isset($this->defaultProfile[$space])) {
            $this->defaultProfile[$space] = null;
        }
        if ($name !== null) {
            $normalized = ConfigStore::normalizeProfileName((string) $name);
            ColorprofileCliConfig::set('default-' . $space, $normalized ?? '');
            $this->defaultProfile[$space] = $normalized;

            return $this;
        }

        return $this->defaultProfile[$space];
    }

    private function reloadFromConfig(): void
    {
        $this->profilePath = ColorprofileCliConfig::resolvedProfilesDir();
        if (ColorprofileCliConfig::hasRuntimeProfilesDir() && ! ColorprofileCliConfig::configFileExists()) {
            $this->defaultProfile['rgb'] = null;
            $this->defaultProfile['cmyk'] = null;
            return;
        }

        $configuredRgb = ColorprofileCliConfig::get('default-rgb');
        $configuredCmyk = ColorprofileCliConfig::get('default-cmyk');

        $this->defaultProfile['rgb'] = $configuredRgb !== null ? ConfigStore::normalizeProfileName($configuredRgb) : null;
        $this->defaultProfile['cmyk'] = $configuredCmyk !== null ? ConfigStore::normalizeProfileName($configuredCmyk) : null;
    }
}