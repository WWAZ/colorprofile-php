<?php

class MethodContainer
{
    public function __call($method, $arguments)
    {
        return \wwaz\Colorprofile\Facades\Finder::$method(...$arguments);
    }
}

function colorprofile(){
    return new MethodContainer();
}