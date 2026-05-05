<?php

namespace wwaz\Colorprofile;

use wwaz\Colorprofile\Console\ColorprofileCliConfig;
use wwaz\Colorprofile\Exceptions\DirectoryNotExistsException;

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
}

class SettingsClass
{
    /**
     * Path/to/profiles.
     * 
     * @var string
     */
    // protected $path;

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
        'rgb' => 'sRGB_v4_ICC_preference',
        'cmyk' => 'ISOcoated_v2_eci'
    ];

    protected $profilePaths = [];

    /**
     * Constructor.
     *
     */
    public function __construct()
    {
        $configuredDir = ColorprofileCliConfig::get('profiles-dir');
        if (is_string($configuredDir) && $configuredDir !== '') {
            $this->profilePaths[] = $configuredDir;
        } else {
            $this->profilePaths[] = dirname(__DIR__) . '/storage/profiles';
        }

        $configuredRgb = ColorprofileCliConfig::get('default-profile-rgb');
        if (is_string($configuredRgb) && $configuredRgb !== '') {
            $this->defaultProfile['rgb'] = $configuredRgb;
        }
        $configuredCmyk = ColorprofileCliConfig::get('default-profile-cmyk');
        if (is_string($configuredCmyk) && $configuredCmyk !== '') {
            $this->defaultProfile['cmyk'] = $configuredCmyk;
        }
    }
    
    /**
     * Returns registered profile paths.
     * 
     * @return array
     */
    public function getPaths()
    {
        return $this->profilePaths;
    }

    /**
     * Sets profile path (and removes all existing paths from registry).
     * 
     * @param string $path
     * @return bool
     */
    public function setPath(string $path): bool
    {
        $this->profilePaths = [];
        return $this->addPath($path);
    }

    /**
     * Adds new profile path.
     * 
     * @param string $path
     * @return bool
     */
    public function addPath(string $path): bool
    {
        $path = rtrim($path, '/\\');
        if (!$this->ensureProfileRootReady($path)) {
            throw new DirectoryNotExistsException('Directory does not exist or could not be created: ' . $path);
        }
        if (!in_array($path, $this->profilePaths, true)) {
            $this->profilePaths[] = $path;
        }
        return true;
    }

    /**
     * Ensures base path exists and contains rgb/ and cmyk/ subfolders.
     */
    private function ensureProfileRootReady(string $path): bool
    {
        if (file_exists($path) && !is_dir($path)) {
            return false;
        }
        if (!is_dir($path) && !$this->createDirectory($path)) {
            return false;
        }
        if (!is_dir($path . '/rgb') && !$this->createDirectory($path . '/rgb')) {
            return false;
        }
        if (!is_dir($path . '/cmyk') && !$this->createDirectory($path . '/cmyk')) {
            return false;
        }
        return true;
    }

    /**
     * Removes profile path.
     * 
     * @param string $path
     * @return bool
     */
    public function removePath($path)
    {
        $this->profilePaths = array_values(array_filter(
            $this->profilePaths,
            static fn ($p) => $p !== $path
        ));

        return true;
    }

    /**
     * Sets or returns path/to/profiles
     * and resets already set paths.
     *
     * @param string $path
     * @return string|self
     */
    public function path(?string $path = null)
    {
        if( $path ){
            $this->profilePaths = [];
            return $this->addPath($path);
        }
        return $this->profilePaths[0];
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
        if ($name) {
            $name = pathinfo($name)['filename'];  // remove ex .icc
            if( !isset($this->defaultProfile[$space]) ){
                $this->defaultProfile[$space] = null;
            }
            $this->defaultProfile[$space] = $name;
            return $this;
        }
        return $this->defaultProfile[$space];
    }

    /**
     * Creates directory.
     * 
     * @param $path
     * @param $permissions
     * @return bool
     */
    private function createDirectory(string $path, $permissions = 0755): bool 
    {
        if (file_exists($path)) {
            return true;
        }

        if (mkdir($path, $permissions, true)) {
            return true;
        } 

        return false;
    }
}