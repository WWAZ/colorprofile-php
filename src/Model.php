<?php

namespace wwaz\Colorprofile;

use wwaz\Colorprofile\ColorprofileException;

class Model
{
    /**
     * Filename: path/to/colorprofile.icc
     * 
     * @var string
     */
    protected $filename;
    
    /**
     * Name.
     *
     * @var string
     */
    protected $name;

    /**
     * Space: rgb|cmyk.
     *
     * @var string
     */
    protected $space;

    /**
     * Constructor.
     * 
     * @param array data – optional
     */
    public function __construct($data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key($value);
            }
        }
    }

    /**
     * Returns properties as array.
     * 
     * @return array
     */
    public function toArray()
    {
        return [
            'filename' => $this->filename,
            'name' => $this->name,
            'space' => $this->space,
        ];
    }

    /**
     * Gets or sets filename.
     * 
     * @param string null|$val
     * @return self|string
     */
    public function filename(?string $val = null)
    {
        if ($val) {
            if (!file_exists($val)) {
                throw new ColorprofileException('File "' . $val . '" does not exist');
            }
            $this->filename = $val;
            return $this;
        }
        return $this->filename;
    }

    /**
     * Gets or sets name.
     *
     * @param string null|$val
     * @return self|string
     */
    public function name(?string $val = null)
    {
        if ($val) {
            $this->name = $val;
            return $this;
        }
        return $this->name;
    }

    /**
     * Gets or sets colorspace.
     *
     * @param string null|$val
     * @return self|string
     */
    public function space(?string $val = null)
    {
        if ($val) {
            $this->space = $val;
            return $this;
        }
        return $this->space;
    }

}
