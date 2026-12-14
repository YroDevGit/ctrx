<?php

class Throttle
{

    private string|null $message = null;
    private int|null $limit = null;
    private $route = null;
    private string|null $name = null;
    private int $seconds = 60;
    private $endpoint = "";

    public function __construct(int|null $var = null)
    {
        if ($var) {
            $this->limit = $var;
        }
    }

    public static function limit(int $count)
    {
        return new self($count);
    }

    public function time(int|null $seconds = null, int|null $minutes = null, int|null $hour = null)
    {
        if($hour){
            $min = $hour * 60;
            $sec = $min * 60;
            $this->seconds = $sec;
            return $this;
        }
        if($minutes){
            $sec = $minutes * 60;
            $this->seconds = $sec;
            return $this;
        }
        $this->seconds = $seconds;
        return $this;
    }

    public function message(string $message)
    {
        $this->message = $message;
        return $this;
    }

    public function route(string|bool $routename)
    {
        $this->route = $routename;
        return $this;
    }

    public function name(string|bool $routename){
        return $this->route($routename);
    }

    public function this(string $name)
    {
        $this->name = $name;
        return $this->route(true);
    }

    public function exec()
    {
        $endpoint = ctrx_endpoint();
        if ($this->message) {
            \Classes\Ctrx::x_rate_limit_message($this->message);
        }
        if ($endpoint == "BE") {
            if ($this->route) {
                if (is_bool($this->route)) {
                    \Classes\Ctrx::throttle_this($this->name, $this->limit, $this->time);
                } else {
                    \Classes\Ctrx::throttle($this->limit, $this->seconds, $this->route);
                }
            } else {
                \Classes\Ctrx::throttle($this->limit, $this->seconds);
            }
        } else {
            \Classes\Ctrx::page_rate_limit($this->limit, $this->seconds, is_string($this->route) ? $this->route : null);
        }
    }
}