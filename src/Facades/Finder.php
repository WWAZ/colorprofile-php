<?php

namespace wwaz\Colorprofile\Facades;

use wwaz\Colorprofile\Finder as FinderModel;

class Finder
{
    protected static $instance;

    protected static function getInstance()
    {
        if (!self::$instance) {
            self::$instance = new FinderModel();
        }
        return self::$instance;
    }

    public static function __callStatic($name, $arguments)
    {
        return self::getInstance()->$name(...$arguments);
    }
}
