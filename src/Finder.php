<?php
namespace wwaz\Colorprofile;

use wwaz\Colorprofile\Model;

class Finder
{
    /**
     * Color space.
     *
     * @var string rgb|cmyk
     */
    protected $space;

    /**
     * Returns default rgb color profile.
     *
     * @return wwaz\Colorprofile\Model
     */
    public function rgb()
    {
        return $this->default('rgb');
    }

    /**
     * Returns default cmyk color profile.
     *
     * @return wwaz\Colorprofile\Model
     */
    public function cmyk()
    {
        return $this->default('cmyk');
    }

    /**
     * Sets color space.
     *
     * @param string $val
     */
    public function space(string $val)
    {
        if (! \wwaz\Colorprofile\Settings::spaceExists($val)) {
            throw new ColorprofileException('Colorspace "' . $val . '" does not exist');
        }
        $this->space = $val;
        return $this;
    }

    /**
     * Legacy alias for configuring the profile path through the Finder facade.
     */
    public function addPath(string $path): self
    {
        Settings::useRuntimePath($path);

        return $this;
    }

    /**
     * Returns all colorspace models.
     *
     * @return array
     */
    public function all()
    {
        $models = [];

        if (! $this->space || $this->space === 'rgb') {
            $models = $this->scanprofiles('rgb', $models);
        }

        if (! $this->space || $this->space === 'cmyk') {
            $models = $this->scanprofiles('cmyk', $models);
        }

        usort($models, function (Model $a, Model $b): int {
            $byName = strcasecmp($a->name(), $b->name());
            if ($byName !== 0) {
                return $byName;
            }

            return strcmp($a->space(), $b->space());
        });

        return $models;
    }

    /**
     * Finds color profile model by filename or name.
     *
     * @param string $searchname
     * @return wwaz\Colorprofile\Model|null
     */
    public function find($searchname)
    {
        // `all()` respects `space()`; for lookup by name we always search both spaces.
        $previousSpace = $this->space ?? null;
        $this->space = null;
        try {
            foreach ($this->all() as $model) {
                if ($model->name() === $searchname || pathinfo($model->filename(), PATHINFO_BASENAME) === $searchname) {
                    return $model;
                }
            }
        } finally {
            $this->space = $previousSpace;
        }

        return null;
    }

    /**
     * Scans all profiles directories by color space
     * and creates color profile models from filenames.
     *
     * @param string $space
     * @param array $models
     * @return array
     */
    protected function scanprofiles(string $space, array $models = [])
    {
        $exists = [];
        foreach ($models as $model) {
            $exists[$this->modelHash($model->space(), $model->name())] = true;
        }

        $path = Settings::path();
        foreach ($this->doScanprofiles($path, $space) as $model) {
            $hash = $this->modelHash($space, $model->name());
            if (! isset($exists[$hash])) {
                $models[] = $model;
                $exists[$hash] = true;
            }
        }
        return $models;
    }

    /**
     * Does scan profile dir.
     * @see scanprofiles()
     */
    protected function doScanprofiles(string $path, string $space)
    {
        $models = [];
        $directory = $path . '/' . $space;
        if( !file_exists($directory) ){
            return [];
        }
        foreach (array_slice(scandir($directory), 2) as $index => $filename) {
            if (pathinfo($filename, PATHINFO_EXTENSION) !== 'icc') {
                continue;
            }
            if (pathinfo($filename, PATHINFO_FILENAME) !== '') {
                $models[] = new Model([
                    'filename' => $directory . '/' . $filename,
                    'name'     => pathinfo($filename, PATHINFO_FILENAME),
                    'space'    => $space,
                ]);
            }
        }
        return $models;
    }

    protected function modelHash(string $space, string $name): string
    {
        return md5($space . ':' . $name);
    }

    /**
     * Returns the default color profile model.
     * If no color space has been specified or previously set using the space() method,
     * the default color space from the application settings will be taken.
     *
     * @param string $space – optional
     * @return wwaz\Colorprofile\Model|null
     */
    public function default($space = null)
    {
        if (! $space) {
            if ($this->space) {
                $space = $this->space;
            } else {
                $space = \wwaz\Colorprofile\Settings::defaultSpace();
            }
        }
        $default = Settings::defaultProfile($space);
        if ($default === null || $default === '') {
            throw new \wwaz\Colorprofile\Exceptions\ProfileNotInstalledException(
                'No default ' . $space . ' profile configured. Run: vendor/bin/colorprofile config set default-' . $space . ' <name>'
            );
        }
        foreach ($this->scanprofiles($space) as $index => $profile) {
            if ($profile->name() === $default) {
                return $profile;
            }
        }
        return null;
    }

    /**
     * Alias for default – Returns default profile.
     */
    public function getDefaultProfile(?string $space = null)
    {
        return $this->default($space);
    }

    /**
     * Sets default profile.
     * 
     * @param string $space – ex: 'cmyk'
     * @param string $profile – ex: 'CoatedFOGRA27'
     * @return self
     */
    public function setDefault(string $space, string $profile)
    {
        return Settings::defaultProfile($space, $profile);
    }

    /**
     * Alias for setDefault – Sets defult profile.
     */
    public function setDefaultProfile(string $space, string $profile)
    {
        $this->setDefault($space, $profile);
    }
}
