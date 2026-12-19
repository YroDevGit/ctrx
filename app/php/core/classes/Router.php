<?php

namespace Classes;

use Error;
use Exception;

class Router
{

    private static $parent = "";
    private static array $patterns = [];
    private static array $params = [];
    private string $route = "";
    private string $group = "";
    private array $arr = [];

    public function __construct(string|null $var = null, $group = false, array $arr = [], $keys = [])
    {
        if ($group) {
            $this->group = $var;
            $this->arr = $arr;
        } else $this->route = $var;
    }

    public static function post(string $route)
    {
        $pref = self::getGlobalPrefix();
        self::checkRoutes($route);
        $key = 'ctrx_post_' . $route;
        if ($pref) {
            $key = 'ctrx_post_' . $pref . "/" . $route;
        }
        $_REQUEST[$key] = ["route" => $route, "method" => "post", "intro" => 'ctrx_post_'];
        return new self($key);
    }

    public function run(callable $callable)
    {
        $key = $this->arr;
        $current = current_be();
        if ($this->hasRoute($key, $current)) {
            $callable();
        }
    }

    private function hasRoute($routes, $r)
    {
        $exists = false;
        foreach ($routes as $route) {
            if (in_array($r, $route, true)) {
                $exists = true;
                break;
            }
        }
        return $exists;
    }

    public static function get(string $route)
    {
        $pref = self::getGlobalPrefix();
        self::checkRoutes($route);
        $key = 'ctrx_get_' . $route;
        if ($pref) {
            $key = 'ctrx_get_' . $pref . "/" . $route;
        }
        $_REQUEST[$key] = ["route" => $route, "method" => "get", "intro" => 'ctrx_get_'];
        return new self($key);
    }

    public static function put(string $route)
    {
        $pref = self::getGlobalPrefix();
        self::checkRoutes($route);
        $key = 'ctrx_put_' . $route;
        if ($pref) {
            $key = 'ctrx_put_' . $pref . "/" . $route;
        }
        $_REQUEST[$key] = ["route" => $route, "method" => "put", "intro" => 'ctrx_put_'];
        return new self($key);
    }

    public static function delete(string $route)
    {
        $pref = self::getGlobalPrefix();
        self::checkRoutes($route);
        $key = 'ctrx_delete_' . $route;
        if ($pref) {
            $key = 'ctrx_delete_' . $pref . "/" . $route;
        }
        $_REQUEST[$key] = ["route" => $route, "method" => "delete", "intro" => 'ctrx_delete_'];
        return new self($key);
    }

    private static function checkRoutes(string $route): void
    {
        static $checked = [];

        if (isset($checked[$route])) {
            return;
        }

        $file = append_php($route);

        if (! \Classes\Ctrx::file_exists_strict("app/_controller/" . $file)) {
            throw new Exception("Controller file $file not found.!");
        }

        $checked[$route] = true;
    }

    private static function registerPattern(string $url, string $controller, string $key): void
    {
        self::$patterns[$key][] = [
            "url" => $url,
            "segs" => self::compile($url),
            "route" => $controller,
        ];
    }

    private static function compile(string $url): array
    {
        $segs = explode("/", $url);
        $names = [];
        foreach ($segs as $seg) {
            if ($seg === "") {
                throw new Exception("Route pattern '$url': empty segment");
            }
            if (! str_contains($seg, "{")) {
                continue;
            }
            if (! preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $seg, $m)) {
                throw new Exception("Route pattern '$url': segment '$seg' is not a valid {param}. "
                                  . "Braces must fill a whole segment and name a valid variable, "
                                  . "as in 'user/{id}'.");
            }
            if (isset($names[$m[1]])) {
                throw new Exception("Route pattern '$url': duplicate param '{$m[1]}'");
            }
            $names[$m[1]] = true;
        }
        return $segs;
    }

    private static function paramName(string $seg): string
    {
        return substr($seg, 1, -1);
    }

    public static function match(string $method, string $path): ?array
    {
        $key = strtolower($method);
        if (! isset(self::$patterns[$key])) {
            return null;
        }
        $segs = explode("/", $path);
        foreach (self::$patterns[$key] as $p) {
            if (count($p['segs']) !== count($segs)) {
                continue;
            }
            $params = [];
            $ok = true;
            foreach ($p['segs'] as $i => $seg) {
                if (str_starts_with($seg, "{")) {
                    $params[self::paramName($seg)] = rawurldecode($segs[$i]);
                    continue;
                }
                if ($seg !== $segs[$i]) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }
            self::$params = $params;
            return ["route" => $p['route'], "params" => $params];
        }
        return null;
    }

    public static function param(string $key, mixed $default = null): mixed
    {
        return self::$params[$key] ?? $default;
    }

    public function intro(string ...$middleware)
    {
        return $this->middleware(...$middleware);
    }

    public function middleware(string ...$middleware)
    {
        foreach ($middleware as $k => $v) {
            $file = append_php($v);
            if (! \Classes\Ctrx::file_exists_strict("app/middleware/$file")) {
                throw new Error("middleware '$v' not found.!");
            }
        }
        $key = $this->route;
        if ($key) {
            $_REQUEST[$key]["middleware"] = [...$middleware];
            return $this;
        }

        foreach ($this->arr as $kf => $vf) {
            foreach ($vf as $k => $v) {
                $kk = $k;
                $key = "ctrx_" . $kk . "_" . $v;
                $_REQUEST[$key]['middleware'] = [...$middleware];
            }
        }
        return $this;
    }

    public function parent(string $parent)
    {
        $pref = $this->getGlobalPrefix();
        $parent = trim($parent, "/");
        $key = $this->route;
        if ($key) {
            $data = $_REQUEST[$key];
            unset($_REQUEST[$key]);
            //continue
        }
        $newarr = [];
        foreach ($this->arr as $kf => $vf) {
            foreach ($vf as $k => $v) {
                $kk = $k;
                $key = "ctrx_" . $kk . "_" . $v;
                $data = $_REQUEST[$key];
                $route = $data['route'];
                $rename = isset($data['rename']) ? $data['rename'] : $route;
                unset($_REQUEST[$key]);
                if ($pref) {
                    $_REQUEST["ctrx_" . $kk . "_" . $pref . "/" . $parent . "/" . $rename] = $data;
                    $newarr[$kk] = $pref . "/" . $parent . "/" . $rename;
                } else {
                    $_REQUEST["ctrx_" . $kk . "_" . $parent . "/" . $v] = $data;
                    $newarr[$kk] = $parent . "/" . $v;
                }
            }
        }
        $this->arr = $newarr;
        return $this;
    }

    private static function getGlobalPrefix()
    {
        return $_REQUEST["ctrx_global_prefix"] ?? null;
    }

    static function group(array ...$routes)
    {
        if (! $routes) {
            return;
        }
        $arr = [];
        $pref = self::getGlobalPrefix();
        foreach ($routes as $fk => $vk) {
            if (! $vk) continue;
            foreach ($vk as $k => $v) {
                if (is_string($v)) {
                    $newvexpl = explode(">>", $v);
                    $newv = isset($newvexpl[0]) ? trim($newvexpl[0]) : null;
                    $rename = isset($newvexpl[1]) ? trim($newvexpl[1]) : null;
                    $rename = $rename ? $rename : $newv;
                    if (is_string($newv) && str_contains($newv, "{")) {
                        throw new Exception("Route '$v': the {param} belongs after '>>' — "
                                          . "the part before '>>' is the controller file");
                    }
                    self::checkRoutes($newv);
                    $key = strtolower($k);
                    if (is_string($rename) && str_contains($rename, "{")) {
                        self::registerPattern($pref ? $pref . "/" . $rename : $rename, $newv, $key);
                        continue;
                    }
                    $newkey = "ctrx_" . $key . "_" . $rename;
                    if ($pref) {
                        $newkey = "ctrx_" . $key . "_" . $pref . "/" . $rename;
                        $_REQUEST[$newkey] = ["route" => $newv, "method" => $key, "intro" => "ctrx_" . $key . "_", "rename" => $rename];
                        $arr[] = [$key => $pref . "/" . $rename];
                    } else {
                        $_REQUEST[$newkey] = ["route" => $newv, "method" => $key, "intro" => "ctrx_" . $key . "_", "rename" => $rename];
                        $arr[] = [$key => $rename];
                    }
                } else if (is_array($v)) {
                    $first = $v[0] ?? null;
                    $sec = $v[1] ?? $first;
                    if (! $first && ! $sec) {
                        throw new Exception("Route pattern error");
                    }
                    $key = strtolower($k);
                    if (is_string($sec) && str_contains($sec, "{")) {
                        if (str_contains((string) $first, "{")) {
                            throw new Exception("Route pattern '$sec': the {param} belongs in the second position, "
                                              . "the first position is the controller file");
                        }
                        self::checkRoutes($first);
                        self::registerPattern($pref ? $pref . "/" . $sec : $sec, $first, $key);
                        continue;
                    }
                    self::checkRoutes($first);
                    if ($pref) {
                        $newkey = "ctrx_" . $key . "_" . $pref . "/" . $sec;
                        $_REQUEST[$newkey] = ["route" => $first, "method" => $key, "intro" => "ctrx_" . $key . "_"];
                        $arr[] = [$key => $pref . "/" . $sec];
                    } else {
                        $newkey = "ctrx_" . $key . "_" . $sec;
                        $_REQUEST[$newkey] = ["route" => $first, "method" => $key, "intro" => "ctrx_" . $key . "_"];
                        $arr[] = [$key => $sec];
                    }
                }
            }
        }
        $unique = bin2hex(random_bytes(10));
        return new self($unique, true, $arr);
    }
}