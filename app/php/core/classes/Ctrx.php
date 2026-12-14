<?php

namespace Classes;

use Error;
use ErrorException;
use Exception;
use Throwable;

class Ctrx
{
    private static string|null $xrateMessage = null;
    private static $lastDuration = 60;

    public static function generate_token(string|int $text, string|null $key = null, int $length = 22): string
    {
        if (! $key) {
            return substr(md5(date("ymdHisA") . $text . env("hash_secret")), 0, $length);
        }
        return substr(md5(date("ymdHisA") . $text . $key), 0, $length);
    }

    private static function headers(string|null $key = null, $ucwords = false)
    {
        if (is_null($key)) {
            return server_headers($key);
        } else {
            $key = strtolower($key);
            if ($ucwords) {
                return server_headers($key);
            }
            return server_headers($key);
        }
    }

    static function validate_csrf()
    {
        $post = self::headers("X_CSRF_CTR_Token") ?? null;
        if (! $post) {
            Response::code(unauthorized_code)->message("csrf not found")->data(self::headers())->send(unauthorized_code);
        }
        if ($post !== csrf_token()) {
            Response::code(unauthorized_code)->message("Unauthorize request (csrf)")->send(unauthorized_code);
        }
    }

    /**
     * Limit the request to backend
     * @param int $limit : max request
     * @param int $seconds: max request per seconds
     * @param string $route: unique route/name for this limit
     */
    public static function x_rate_limit(int $limit = 100, int $seconds = 60, string|null $route = "")
    {
        return self::ctrratelimit($limit, $seconds, $route);
    }

    public static function x_rate_limit_message(string|null $message)
    {
        if ($message) {
            self::$xrateMessage = $message;
        }
    }

    public static function throttle_limit_message(string|null $message)
    {
        if ($message) {
            self::$xrateMessage = $message;
        }
    }

    public static function setMessage(string $message)
    {
        if ($message) {
            self::$xrateMessage = $message;
        }
        return new self;
    }

    public static function x_rate_limit_global(int $limit = 100, int $seconds = 60)
    {
        return self::x_rate_limit($limit, $seconds, "all");
    }

    public static function x_rate_limit_route(int $limit = 100, int $seconds = 60)
    {
        return self::x_rate_limit($limit, $seconds);
    }

    public static function throttle(int $limit, int $seconds = 60, $route = "")
    {
        return self::x_rate_limit($limit, $seconds, $route);
    }

    public static function throttle_route(int $limit, int $seconds = 60)
    {
        return self::x_rate_limit($limit, $seconds, "");
    }

    public static function _dl_SDB()
    {
        $dbpath = "app/php/db/ctrx.db";
        if (! file_exists($dbpath)) {
            self::_downloadMyConfig();
            return true;
        }
        return false;
    }

    static function _hasUnderscoreDir(string $path): bool
    {
        $segments = explode('/', trim($path, '/'));

        foreach ($segments as $segment) {
            if ($segment !== '' && $segment[0] === '_') {
                return true;
            }
        }
        return false;
    }

    public static function throttle_this(string|int $name, int $limit, int $seconds = 60)
    {
        $name = current_be() . "_" . strval($name);
        return self::x_rate_limit($limit, $seconds, $name);
    }

    public static function x_rate_details(string|null $route = "")
    {
        return self::ctrratedetails($route);
    }

    public static function x_rate_details_global()
    {
        return self::x_rate_details("all");
    }

    private static function ctrratelimit($limit = 100, $seconds = 60, $route = "")
    {
        return self::save_temp_file_limit("dir", $limit, $seconds, $route);
    }

    public static function logsLimit($limit = 100, $seconds = 60, $route = "")
    {
        include_once "app/php/core/partials/cbe.php";
        if (cbe_ctrx_endpoint() == "FE") {
            return self::save_temp_file_limit("fe_limit", $limit, $seconds, $route);
        } else {
            return self::save_temp_file_limit("be_limit", $limit, $seconds, $route);
        }
    }

    public static function page_rate_limit(int $limit, $seconds = 60, $route = null)
    {
        $newRoute = $route ?? current_page();
        self::save_temp_file_limit("page_limit", $limit, $seconds, $route = $newRoute);
    }

    private static function save_temp_file_limit($directory = "dir", $limit = 100, $seconds = 60, $route = "")
    {
        try {
            $signal = implode('_', [
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? '',
                $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '',
            ]);

            $window = (int) $seconds;
            $org = $route;
            $route = empty($route) ? current_be() : "ctzr_" . $route;

            $redis = self::getRedisConnection();
            $redisAvailable = ($redis !== null);

            if ($redisAvailable) {
                return self::saveRedisRateLimit($redis, $route, $signal, $limit, $window, $org);
            } else {
                return self::saveFileRateLimit($directory, $route, $signal, $limit, $window, $org);
            }
        } catch (Throwable $e) {
            throw $e;
        }
    }

    /**
     * Get Redis connection if available
     */
    private static function getRedisConnection()
    {
        include_once "app/php/core/partials/envloader.php";
        try {
            $redisHost = env('REDIS_HOST');
            if (!$redisHost) {
                return null;
            }

            if (!class_exists('Redis')) {
                return null;
            }

            $redisPort = env('REDIS_PORT') ?? 6379;
            $redisPassword = env('REDIS_PASSWORD') ?? null;
            $redisDatabase = env('REDIS_DATABASE') ?? 0;
            $redisTimeout = env('REDIS_TIMEOUT') ?? 0.2;

            $redis = new \Redis();

            $connected = $redis->connect($redisHost, $redisPort, $redisTimeout);

            if (!$connected) {
                throw new Exception("Redis connection failed to {$redisHost}:{$redisPort} (timeout: {$redisTimeout}s)");
            }

            if ($redisPassword) {
                if (!$redis->auth($redisPassword)) {
                    throw new Exception("Redis authentication failed - invalid password");
                }
            }

            if ($redisDatabase > 0) {
                if (!$redis->select($redisDatabase)) {
                    throw new Exception("Redis failed to select database {$redisDatabase}");
                }
            }

            if (!$redis->ping()) {
                throw new Exception("Redis ping failed - connection is not responsive");
            }

            return $redis;
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Save rate limit using Redis
     */
    private static function saveRedisRateLimit($redis, $route, $signal, $limit, $window, $org)
    {
        $key = "ratelimit_{$route}_{$signal}";
        $key = "ratelimit_" . md5($key);

        $current = $redis->get($key);

        if ($current === false) {
            $data = [
                'count' => 1,
                'start' => time(),
                'route' => $org,
                'ctr' => $route,
                'limit' => $limit,
                'seconds' => $window,
                'left' => $limit - 1
            ];

            $redis->setex($key, $window, json_encode($data));

            return true;
        }

        $data = json_decode($current, true);

        if (!is_array($data)) {
            $data = [
                'count' => 0,
                'start' => time()
            ];
        }

        if ((time() - $data['start']) > $window) {
            $data = [
                'count' => 0,
                'start' => time()
            ];
        }

        $data['route'] = $org;
        $data['ctr'] = $route;
        $data['count']++;
        $data['left'] = max(0, $limit - $data['count']);
        $data['limit'] = $limit;
        $data['seconds'] = $window;

        $remaining = max(0, $limit - $data['count']);
        $reset = $data['start'] + $window;

        if ($data['count'] > $limit) {
            header("X-RateLimit-Limit: {$limit}");
            header("X-RateLimit-Remaining: {$remaining}");
            header("X-RateLimit-Reset: {$reset}");

            include_once "app/php/core/partials/cbe.php";
            if (cbe_ctrx_endpoint() == "FE") {
                die(self::$xrateMessage ?: "Too many attempts, please try again later.");
                return;
            }

            header('Content-Type: application/json');
            http_response_code(429);
            header('Retry-After: ' . max(0, $window - (time() - $data['start'])));

            $msg = self::$xrateMessage ?: 'Request limit exceeded. Please try again later.';

            $retry = max(0, $window - (time() - $data['start']));
            echo json_encode([
                'code'        => 429,
                'message'     => $msg,
                'error'       => 'Request limit exceeded',
                'limit'       => $limit,
                'window'      => $window,
                'success'     => false,
                'retry_after' => $retry,
                'retry_format' => \Classes\Date::seconds_converter($retry)
            ]);
            exit;
        }

        $redis->setex($key, $window, json_encode($data));

        return true;
    }

    /**
     * Save rate limit using file (original method)
     */
    private static function saveFileRateLimit($directory, $route, $signal, $limit, $window, $org)
    {
        $dir = "app/php/core/partials/$directory";

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $file = $dir . '/ratelimit_' . md5($route . '_' . $signal);

        $ran = mt_rand(1, 60);
        if ($ran == 5 || $ran == 7 || $ran == 14) {
            foreach (glob($dir . '/ratelimit_*') as $f) {
                if (@filemtime($f) + $window < time()) {
                    @unlink($f);
                }
            }
        }

        $fp = fopen($file, 'c+');

        if (!$fp) {
            return false;
        }

        flock($fp, LOCK_EX);

        rewind($fp);
        $contents = stream_get_contents($fp);

        $data = json_decode($contents, true);

        if (!is_array($data)) {
            $data = [
                'count' => 0,
                'start' => time()
            ];
        }

        if ((time() - $data['start']) > $window) {
            $data = [
                'count' => 0,
                'start' => time()
            ];
        }

        $data['route'] = $org;
        $data['ctr'] = $route;
        $data['count']++;
        $data['left'] = max(0, $limit - $data['count']);
        $data['limit'] = $limit;
        $data['seconds'] = $window;

        $remaining = max(0, $limit - $data['count']);
        $reset = $data['start'] + $window;

        if ($data['count'] > $limit) {
            header("X-RateLimit-Limit: {$limit}");
            header("X-RateLimit-Remaining: {$remaining}");
            header("X-RateLimit-Reset: {$reset}");
            flock($fp, LOCK_UN);
            fclose($fp);
            include_once "app/php/core/partials/cbe.php";
            if (cbe_ctrx_endpoint() == "FE") {
                die(self::$xrateMessage ?: "Too many attempts, please try again later.");
                return;
            }

            header('Content-Type: application/json');
            http_response_code(429);
            header('Retry-After: ' . max(0, $window - (time() - $data['start'])));

            $msg = self::$xrateMessage ?: 'Request limit exceeded. Please try again later.';
            $retry = max(0, $window - (time() - $data['start']));
            echo json_encode([
                'code'        => 429,
                'message'     => $msg,
                'error'       => 'Request limit exceeded',
                'limit'       => $limit,
                'window'      => $window,
                'success'     => false,
                'retry_after' => $retry,
                "retry_format" => \Classes\Date::seconds_converter($retry)
            ]);
            exit;
        }

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data));
        fflush($fp);

        flock($fp, LOCK_UN);
        fclose($fp);

        return true;
    }

    public static function file_exists_strict(string $path): bool
    {
        static $scannedDir = [];

        if (!file_exists($path)) {
            return false;
        }

        $dir  = dirname($path);
        $file = basename($path);

        if (!array_key_exists($dir, $scannedDir)) {
            $list = @scandir($dir);
            $scannedDir[$dir] = $list === false ? [] : array_flip($list);
        }

        if ($scannedDir[$dir] === []) {
            return true;
        }

        return isset($scannedDir[$dir][$file]);
    }

    public static function CachedHeader(int $age, $privacy = "private")
    {
        $allowed = ['private' => 1, 'public' => 1];
        if (!isset($allowed[$privacy])) {
            $privacy = 'private';
        }
        header_remove('Cache-Control');
        header_remove('Expires');
        header_remove('Pragma');
        header("Cache-Control: $privacy, max-age=$age");
    }

    private static function ctrratedetails($route = "", $dir = "dir")
    {
        $dir = "app/php/core/partials/$dir";
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $signal = implode('_', [
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '',
        ]);
        $window = 60;
        $limit = 100;
        $route = ! $route ? current_be() : "ctzr_" . $route;
        $file = $dir . '/ratelimit_' . md5($route . '_' . $signal);
        if (\Classes\Ctrx::file_exists_strict($file)) {
            $data = json_decode(file_get_contents($file), true);
            $window = $data['seconds'] ?? $window;
            $limit = $data['limit'] ?? $limit;
            if (time() - $data['start'] > $window) {
                $data = ['count' => 0, 'start' => time()];
            }
        } else {
            $data = ['count' => 0, 'start' => time()];
        }
        $remaining = max(0, $limit - $data['count']);
        $reset = $data['start'] + $window;
        $data['reset'] = $reset;
        return $data;
    }

    public static function set_logged_in(bool $logged_in, int $duration = 60): void
    {
        if (! $logged_in) {
            \Classes\Ccookie::delete("ctrx_logged_in");
        } else {
            \Classes\Ccookie::add("ctrx_logged_in", $logged_in ? "Y" : "N", $duration);
        }
    }

    public static function is_logged_in(): bool
    {
        $logged_in = \Classes\Ccookie::get("ctrx_logged_in");
        if (! $logged_in) {
            return false;
        }
        return true;
    }

    public static function set_user_role(string|int $role, $autoAdmin = true): void
    {
        $ctrxdata = \Classes\Ccookie::get("ctrx_user_data");
        if (! $ctrxdata) {
            throw new Exception("Access tools: invalid call without user data");
        }

        if (env('database') && $role != "admin") {
            if (\Classes\DB::tableExists("ctrx_roles") && \Classes\DB::tableExists("ctrx_roles_access")) {
                $find = \Classes\DB::findOne("ctrx_roles", ["role_name" => $role]);
                if (! $find) {
                    throw new Exception("set_user_role: Invalid role '$role'");
                }
            }
        }

        $ctrxdata = [...$ctrxdata, "ctrx_user_role" => $role];

        \Classes\Ccookie::add("ctrx_user_data", $ctrxdata, self::$lastDuration);

        if ($role == "admin" && $autoAdmin) {
            self::access_tools();
        }
    }

    public static function logout($page = null)
    {
        $path = "/ctrx/logout";
        if ($page && is_string($path)) {
            $path = $page + "?page=" + $page;
        }
        return $path;
    }

    public static function redirect_logout($page = null)
    {
        redirect_logout($page);
    }

    public static function set_logout_page(string $logoutPage): void
    {
        \Classes\Ccookie::addImmortalCookie("ctrx_user_logout_page", $logoutPage);
    }

    public static function get_logout_page(): null|int|string
    {
        try {
            $ctrxdata = \Classes\Ccookie::get("ctrx_user_logout_page") ?? null;
            return $ctrxdata;
        } catch (Throwable $e) {
            add_sql_log("User data decryption error", "server_errors", "DECRYPTION ERROR");
            return null;
        }
    }

    public static function get_user_role(): null|int|string
    {
        try {
            $ctrxdata = \Classes\Ccookie::get("ctrx_user_data");
            if (! $ctrxdata) {
                return null;
            } else {
                if (isset($ctrxdata['ctrx_user_role'])) {
                    return $ctrxdata['ctrx_user_role'] ?? null;
                }
            }
            return null;
        } catch (Throwable $e) {
            add_sql_log("User data decryption error", "server_errors", "DECRYPTION ERROR");
            return null;
        }
    }

    public static function has_user_roles(string ...$roles)
    {
        $curRole = self::get_user_role();
        if (! $curRole) return false;
        if (in_array($curRole, $roles)) {
            return true;
        }
        return false;
    }

    public static function delete_user_data(): void
    {
        \Classes\Ccookie::delete("ctrx_user_data");
    }

    public static function reset_all_user_data(): void
    {
        self::delete_user_data();
        self::set_logged_in(false);
    }

    public static function validate_user_role(int|string|null $role)
    {
        $ctrxrole = \Classes\Ccookie::get("ctrx_user_role");
        if (! $ctrxrole) {
            return false;
        }

        if ($ctrxrole === $role) {
            return true;
        }
        return false;
    }

    public static function set_user_data(array $data, int $duration = 1440): void
    {
        $ctrxdata = \Classes\Ccookie::get("ctrx_user_data");
        if ($ctrxdata) {
            $ctrxdata = [...$ctrxdata, ...$data];
        } else {
            $ctrxdata = $data;
        }
        self::$lastDuration = $duration;
        \Classes\Ccookie::add("ctrx_user_data", $ctrxdata, $duration);
    }

    /**
     * requirements: set_user_data
     * Access ctrx admin tools
     */
    public static function access_tools(string ...$tools)
    {
        $ctrxdata = \Classes\Ccookie::get("ctrx_user_data_admin");
        if (! $ctrxdata) {
            $ctrxdata = [];
        }
        if (! $tools) {
            $extraData = ["data", "translations", "database", "roles", "logs"];
            $ctrxdata = [...$ctrxdata, "access_ctrx_tools" => $extraData];
        } else {
            $ctrxdata = [...$ctrxdata, "access_ctrx_tools" => $tools];
        }
        \Classes\Ccookie::add("ctrx_user_data_admin", $ctrxdata, self::$lastDuration);
        return true;
    }

    public static function _importConfigs(string|null $filename)
    {
        if ($filename == "--ctrx") {
            return self::_downloadMyConfig();
        }

        if (! file_exists($filename)) {
            return 404;
        }

        @unlink("app/php/db/ctrx.db");
        @copy($filename, "app/php/db/ctrx.db");
        return 1;
    }

    private static function _exportConfig()
    {
        @copy("app/php/db/ctrx.db", "ctrx.db");
        return true;
    }

    static function ctrx_version()
    {
        $data = self::ctrx_details();
        if ($data) {
            return $data['version'];
        } else {
            return NULL;
        }
    }

    static function ctrx_details()
    {
        $view_config = file_get_contents("views/core/partials/info.json");
        $view_config = json_decode($view_config, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $view_config;
        }
        return null;
    }

    public static function _importStorage()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['archive'])) {
            die('No file uploaded.');
        }

        $file = $_FILES['archive'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            die('Upload failed, error code: ' . $file['error']);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            die('Only .zip files are allowed.');
        }

        $extractDir = 'views/core/partials/storage';

        if (!is_dir($extractDir) && !mkdir($extractDir, 0755, true) && !is_dir($extractDir)) {
            die('Could not create: ' . $extractDir);
        }

        if (!is_writable($extractDir)) {
            die('Not writable: ' . $extractDir);
        }

        $zip = new ZipArchive();
        if ($zip->open($file['tmp_name']) !== true) {
            die('Could not open ZIP archive.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                $zip->close();
                die('Unsafe path in archive: ' . htmlspecialchars($name));
            }
        }

        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            die('Extraction failed.');
        }

        $count = $zip->numFiles;
        $zip->close();
    }

    private static function _downloadMyConfig()
    {
        $url = 'https://raw.githubusercontent.com/YroDevGit/ctrx/main/app/php/db/ctrx.db';
        $destPath  = 'app/php/db/ctrx.db';

        if (!is_dir(dirname($destPath))) {
            @mkdir(dirname($destPath), 0755, true);
        }

        $data = @file_get_contents($url);

        if ($data === false) {
            die("Download failed.\n");
        }

        @unlink("app/php/db/ctrx.db");
        @file_put_contents($destPath, $data);
        return 2;
    }

    public static function setCurrentVersion(string $newVersion): bool
    {
        $path = "views/core/partials/info.json";

        $dir = dirname($path);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return false;
            }
        }

        $data = ['version' => $newVersion];

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return @file_put_contents($path, $json . PHP_EOL) !== false;
    }


    public static function set_admin_data(array $data)
    {
        $ctrxdata = \Classes\Ccookie::add("ctrx_user_data_admin", $data, 60);
    }

    public static function get_admin_data(string|int $key = "*")
    {
        try {
            $ctrxdata = \Classes\Ccookie::get("ctrx_user_data_admin");
            if (! $ctrxdata) return null;
            if ($key == "*") {
                $data = $ctrxdata[0];
                $username = $data['username'] ?? null;
                $password = $data['password'] ?? null;
                if (! $username || ! $password) {
                    return null;
                }
                $select = \Classes\SQLite::get("select * from users where username = ? and password = ?", [$username, $password]);
                if (! $select || ! isset($select[0])) {
                    return null;
                }
                return $ctrxdata;
            }
            return isset($ctrxdata[$key]) ? $ctrxdata[$key] : null;
        } catch (Throwable $e) {
            add_sql_log("User data decryption error", "server_errors", "DECRYPTION ERROR");
            return null;
        }
    }

    public static function remove_admin_data()
    {
        \Classes\Ccookie::delete("ctrx_user_data_admin");
    }

    /**
     * requirements: access_tools
     * Get tool that can be accessed by current user
     */
    public static function get_access_tools()
    {
        $ctrxdata = \Classes\Ccookie::get("ctrx_user_data_admin");
        if (! $ctrxdata) {
            return [];
        } else {
            if (isset($ctrxdata['access_ctrx_tools'])) {
                return $ctrxdata['access_ctrx_tools'];
            }
        }
        return [];
    }

    public static function extend_user_data($duration)
    {
        $ctrxdata = \Classes\Ccookie::get("ctrx_user_data");
        if ($ctrxdata) {
            \Classes\Ccookie::add("ctrx_user_data", $ctrxdata, $duration);
            return true;
        }
        return false;
    }

    public static function get_user_data(string|int $key = "*")
    {
        try {
            $ctrxdata = \Classes\Ccookie::get("ctrx_user_data");
            if (! $ctrxdata) return null;
            if ($key == "*") {
                return $ctrxdata;
            }
            return isset($ctrxdata[$key]) ? $ctrxdata[$key] : null;
        } catch (Throwable $e) {
            add_sql_log("User data decryption error", "server_errors", "DECRYPTION ERROR");
            return null;
        }
    }

    public static function role_filtering(callable|null $execute = null)
    {
        $role = null;
        $currPage = current_page();
        $roleFilt = fe_config("role_filtering");
        if ($roleFilt != true || $roleFilt == null) {
            return;
        }
        $UserRole = self::get_user_role();
        if (! env('database')) {
            return;
        }
        if ($currPage == "ctrx/logout") {
            return;
        }
        if (str_starts_with($currPage, "ctrx")) {
            return;
        }
        if (! \Classes\SQLite::tableExists("ctrx_roles")) {
            return;
        }
        if (! $role) {
            $role = $UserRole ?? "public";
        }

        if (! str_contains($currPage, "/")) {
            $query = "SELECT r.role_name, r.description, r.created_at, r.updated_at, a.route, a.role_id FROM ctrx_roles r, ctrx_roles_access a WHERE r.id = a.role_id AND r.role_name = ? and a.route = ? and a.has_access = 0";
            $param = [$role, $currPage];
            $stmt = \Classes\SQLite::query($query, $param);
            $result = $stmt->fetchAll();
            if ($result) {
                if (is_null($execute)) {
                    if (self::has_user_data()) {
                        self::forbidden_page();
                    } else {
                        self::unauthorize_page();
                    }
                } else if (is_callable($execute)) {
                    $execute($result);
                }
            }
        } else {
            $query = "SELECT r.role_name, r.description, r.created_at, r.updated_at, a.route, a.role_id FROM ctrx_roles r, ctrx_roles_access a WHERE r.id = a.role_id AND r.role_name = ? and a.route = ? and a.has_access = 0";
            $param = [$role, $currPage];
            $stmt = \Classes\SQLite::query($query, $param);
            $result = $stmt->fetchAll();
            if ($result) {
                if (is_null($execute)) {
                    if (self::has_user_data()) {
                        self::forbidden_page();
                    } else {
                        self::unauthorize_page();
                    }
                } else if (is_callable($execute)) {
                    $execute($result);
                }
            }
        }
        return true;
    }

    public static function role_has_access(string $route, $role = null)
    {
        $role = $role ?? self::get_user_role() ?? "public";
        $route = str_replace("\\", "/", $route);
        $route = cleanPath($route);
        if (! \Classes\SQLite::tableExists("ctrx_roles")) {
            return true;
        }
        if (! env('database')) {
            return true;
        }
        if ($role == "admin") {
            return true;
        }
        if ($route == "ctrx/logout") {
            return true;
        }
        if (str_starts_with($route, "ctrx")) {
            return true;
        }
        $roleFilt = fe_config("role_filtering");
        if ($roleFilt != "yes" || $roleFilt == null) {
            return true;
        }

        if (! str_contains($route, "/")) {
            $query = "SELECT r.role_name, r.description, r.created_at, r.updated_at, a.route, a.role_id FROM ctrx_roles r, ctrx_roles_access a WHERE r.id = a.role_id AND r.role_name = ? and a.route = ? and a.has_access = 0";
            $param = [$role, $route];
            $stmt = \Classes\SQLite::query($query, $param);
            $result = $stmt->fetchAll();
            if ($result) {
                return false;
            } else {
                return true;
            }
        } else {
            $query = "SELECT r.role_name, r.description, r.created_at, r.updated_at, a.route, a.role_id FROM ctrx_roles r, ctrx_roles_access a WHERE r.id = a.role_id AND r.role_name = ? and a.route = ? and a.has_access = 1";
            $param = [$role, $route];
            $stmt = \Classes\SQLite::query($query, $param);
            $result = $stmt->fetchAll();
            if ($result) {
                return true;
            } else {
                return false;
            }
        }
        return false;
    }

    public static function hasAdminUser()
    {
        $data = \Classes\SQLite::get("select * from users");
        if (! $data) return false;
        return true;
    }

    public static function has_user_data(): bool
    {
        try {
            if (\Classes\Ccookie::get("ctrx_user_data")) {
                return true;
            }
            return false;
        } catch (Throwable $e) {
            add_sql_log("User data decryption error", "server_errors", "DECRYPTION ERROR");
            return false;
        }
    }

    public static function deleteDirectory(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getRealPath());
            } else {
                unlink($item->getRealPath());
            }
        }

        return rmdir($directory);
    }

    public static function remove_xrates()
    {
        try {
            $arr = [
                "app/php/core/partials/dir",
                "app/php/core/partials/fe_limit",
                "app/php/core/partials/be_limit",
                "app/php/core/partials/page_limit",
            ];

            foreach ($arr as $v) {
                self::deleteDirectory($v);
            }

            try {
                $redis = self::getRedisConnection();
                if ($redis !== null) {
                    $keys = $redis->keys('ratelimit_*');

                    if (!empty($keys)) {
                        $redis->del($keys);
                        error_log("Cleared " . count($keys) . " rate limiting keys from Redis");
                    } else {
                        error_log("No rate limiting keys found in Redis");
                    }
                }
            } catch (Exception $e) {
                error_log("\n❌ Redis clear failed: " . $e->getMessage());
            }

            return true;
        } catch (Throwable $e) {
            throw new Exception($e->getMessage());
        }
    }

    public static function use_db_tools(string|null $backpage = null, $exit = true)
    {
        $backRoute = $backpage ?? previous_page();
        if ($backRoute) {
            include "app/php/core/system/tools.php";
        } else {
            include "app/php/core/system/tools.php";
        }
        if ($exit) exit;
    }

    public static function use_tool(string $file, $path)
    {
        self::resetBackend();
        self::include_all_autoFiles();
        $GLOBALS['basixs_current_fe_ctrx'] = $path;
        $prev = self::get_prev_path_toSave();
        if (! defined("prev_page")) define("prev_page", prev_page());
        include $file;
        self::ctrx_save_previous_pages($prev);
        return true;
    }

    public static function removeCharacter(string $character, int $index)
    {
        return substr($character, $index);
    }

    public static function ctrx_save_previous_pages(string|null $previous_page = null)
    {
        $curr = current_page(true);
        if ($curr == self::box1()) {
            //Tyrone Lee Emz
        } else {
            self::box2(self::box1());
            self::box1($curr);
        }
    }

    public static function ctrx_getPreviousPage()
    {
        $curr = current_page(true);
        if ($curr == self::box1()) {
            return self::box2();
        } else {
            return self::box1();
        }
    }

    private static function box1($data = null)
    {
        if ($data) {
            $GLOBALS['_CTRX_COOKIES']['__cTrx_pReviOus_paGe3'] = $data;
            return $data;
        } else {
            return $GLOBALS['_CTRX_COOKIES']['__cTrx_pReviOus_paGe3'] ?? "/";
        }
    }

    private static function box2($data = null)
    {
        if ($data) {
            $GLOBALS['_CTRX_COOKIES']['__cTrx_pRevpaGe_bx05'] = $data;
            return $data;
        } else {
            return $GLOBALS['_CTRX_COOKIES']['__cTrx_pRevpaGe_bx05'] ?? "/";
        }
    }

    public static function use_translate_tools(string|null $backpage = null, $exit = true)
    {
        self::resetBackend();
        $backRoute = $backpage ?? prev_page();
        if ($backRoute) {;
            include "app/php/core/system/trnsltn.php";
        } else {
            include "app/php/core/system/trnsltn.php";
        }
        if ($exit) exit;
    }

    public static function use_logs_tools(string|null $backpage = null, $exit = true)
    {
        self::resetBackend();
        $backRoute = $backpage ?? prev_page();
        extract([
            "backpage" => $backRoute
        ]);
        if ($backRoute) {;
            include "app/php/core/system/logsmngmt.php";
        } else {
            include "app/php/core/system/logsmngmt.php";
        }
        if ($exit) exit;
    }

    public static function use_roles_tools(string|null $backpage = null, $exit = true)
    {
        self::resetBackend();
        $backRoute = $backpage ?? prev_page();
        if ($backRoute) {;
            include "app/php/core/system/ctrxroles.php";
        } else {
            include "app/php/core/system/ctrxroles.php";
        }
        if ($exit) exit;
    }

    public static function use_database_management(string|null $backpage = null, $exit = true)
    {
        //self::resetBackend();
        $backRoute = $backpage ?? prev_page();
        if ($backRoute) {
            include_once "app/php/core/system/dtbs.php";
        } else {
            include_once "app/php/core/system/dtbs.php";
        }
        if ($exit) exit;
    }

    public static function forbidden_page(string|null $backpage = null, $exit = true)
    {
        \Classes\Ctrx::page_rate_limit(7, 60, "ctrx/admin1005/forbidden1y00r5o14");
        if (! defined("prev_page")) define("prev_page", prev_page());
        $backRoute = $backpage ?? prev_page ?? "/";
        if ($backRoute) {
            $backRoute = str_starts_with($backRoute, "/") ? $backRoute : "/" . $backRoute;
            extract([
                "backpage" => $backRoute
            ]);
        }
        $conf = fe_config("forbidden_page") ?? null;
        if ($conf) {
            $conf = trim($conf);
            $conf = trim($conf, "/");
            $conf = append_php($conf);
        }
        if (! $conf) {
            include "views/core/errors/forbidden.php";
        } else if (str_starts_with($conf, "views/")) {
            include $conf;
        } else {
            include "views/core/errors/$conf";
        }

        if ($exit) exit;
    }

    public static function unauthorize_page(string|null $exitPage = null, $exit = true)
    {
        if (! defined("prev_page")) define("prev_page", prev_page());
        $backRoute = $exitPage ?? "ctrx/logout";
        if ($backRoute) {
            $backRoute = str_starts_with($backRoute, "/") ? $backRoute : "/" . $backRoute;
            extract([
                "backpage" => $backRoute
            ]);
        }
        $conf = fe_config("unauthorize") ?? null;
        if ($conf) {
            $conf = trim($conf);
            $conf = trim($conf, "/");
            $conf = append_php($conf);
        }
        if (! $conf) {
            include "views/core/errors/unauthorize.php";
        } else if (str_starts_with($conf, "views/")) {
            include $conf;
        } else {
            include "views/core/errors/$conf";
        }

        if ($exit) exit;
    }

    public static function blocking_page($exit = true)
    {
        include "views/core/errors/blocked.php";
        if ($exit) exit;
    }

    public static function resetBackend()
    {
        unset($GLOBALS['basixs_current_be_ctrx']);
    }

    public static function ctrx_prvPage($withParam = false)
    {
        $url = $_COOKIE['__cTrx_pReviOus_paGe3'];
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        if ($query) {
            if ($withParam) {
                return $path . "?" . $query;
            } else {
                return $path;
            }
        } else {
            return $path;
        }
    }

    static function _set_current_fe($newFe)
    {
        $GLOBALS['basixs_current_fe_ctrx'] = $newFe;
    }

    static function _current_page(bool $withParam = false, $startsWithSlash = false, bool $php_exention = false): string
    {
        $filename =  $GLOBALS['basixs_current_fe_ctrx'] ?? null;
        if (! $filename) $filename = fe_config('main_page');
        if (! str_starts_with($filename, "/") && $startsWithSlash) {
            $filename = "/" . $filename;
        }
        if (! $startsWithSlash && str_starts_with($filename, "/")) {
            $filename = substr($filename, 1);
        }
        if (! $withParam) {
            $expl = explode("?", $filename);
            $filename = $expl[0] ?? "";
        }
        if (! $php_exention) {
            $filename = substr($filename, -4) === '.php' ? substr($filename, 0, -4) : $filename;
            return $filename;
        }

        return $filename;
    }

    public static function remoteFileExists($url)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 200;
    }

    public static function page404($errorpage, $exit = true)
    {
        $errorpage = append_php($errorpage);
        if (! defined("prev_page")) define("prev_page", prev_page());
        include "views/core/errors/" . $errorpage;
        if ($exit) {
            exit;
        }
    }

    public static function updateFile(string $filePath, $new = "m")
    {
        include_once "app/php/core/partials/envloader.php";

        $filePath = trim($filePath, " /\\");
        $filePath = str_replace("\\", "/", $filePath);

        $repo = "https://raw.githubusercontent.com/YroDevGit/ctrx";
        if (! $repo) {
            return ["success" => false, "message" => "Raw repository not set @env"];
        }
        $repo = trim($repo, " /\\");
        $repo = str_replace("\\", "/", $repo);

        $rawUrl        = "$repo/main/" . $filePath;
        $localFilePath = $filePath;

        if ($new == "m") {
            $dir = dirname($localFilePath);
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    return ["success" => false, "message" => "Failed to create directory {$dir}."];
                }
            }
            $localFilePath = $dir . "/;" . basename($localFilePath);
        } else if ($new == "n") {
            $dir = dirname($localFilePath);
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    return ["success" => false, "message" => "Failed to create directory {$dir}."];
                }
            }
        }

        if (!self::remoteFileExists($rawUrl)) {
            return ["success" => false, "message" => "File not found in repository.!"];
        }

        $newContent = @file_get_contents($rawUrl);

        if ($newContent === false) {
            return ["success" => false, "message" => "Failed to fetch the file from GitHub. Check the URL or your internet connection."];
        }

        if ($new == "m") {
            $annotated = self::annotateForBackup($filePath, $newContent);
            if ($annotated !== null) {
                $newContent = $annotated;
            }
        }

        $bytes = @file_put_contents($localFilePath, $newContent);

        if ($bytes === false) {
            $err = error_get_last();
            return ["success" => false, "message" => "Failed to write to {$localFilePath}. " . ($err['message'] ?? "Check file permissions.")];
        }

        return ["success" => true, "message" => "Successfully updated {$filePath} from CTRX."];
    }

    private static function annotateForBackup(string $filePath, string $newContent): ?string
    {
        try {
            $markers = self::markersFor($filePath);
            if ($markers === null) return null;
            if (!self::isTextual($newContent)) return null;

            $original = is_file($filePath) ? @file_get_contents($filePath) : false;
            if ($original === false || $original === '') {
                [$open, $close] = $markers;
                return "{$open} upstream version — no local copy to diff {$close}\n"
                    . $newContent
                    . "\n{$open} end upstream version {$close}\n";
            }

            return self::annotateChanges($original, $newContent, $filePath, $markers);
        } catch (\Throwable $e) {
            error_log("annotateForBackup failed for {$filePath}: " . $e->getMessage());
            return null;
        }
    }

    private static function markersFor(string $path): ?array
    {
        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $name = strtolower(basename($path));

        $noAnnotate = [
            'json',
            'db',
            'sqlite',
            'sqlite3',
            'otf',
            'ttf',
            'woff',
            'woff2',
            'eot',
            'png',
            'jpg',
            'jpeg',
            'gif',
            'webp',
            'ico',
            'bmp',
            'zip',
            'gz',
            'tar',
            'phar',
            'pdf',
            'exe',
            'dll',
            'so',
            'dylib',
        ];
        if (in_array($ext, $noAnnotate, true)) return null;

        if (
            $name === '.env' || $name === '.htaccess' || $name === '.gitignore'
            || $name === '.gitkeep' || $name === 'dockerfile'
        ) {
            return ['#>>', '#<<', '# '];
        }

        $hash  = ['php', 'env', 'htaccess', 'gitignore', 'gitkeep', 'yml', 'yaml', 'txt', 'md', 'ini', 'conf', 'sh'];
        $slash = ['js', 'mjs', 'cjs', 'ts'];
        $css   = ['css', 'scss', 'less'];
        $html  = ['html', 'htm', 'xml', 'svg'];
        $sql   = ['sql'];

        if (in_array($ext, $hash,  true)) return ['#>>',  '#<<',  '# '];
        if (in_array($ext, $slash, true)) return ['//>>', '//<<', '//'];
        if (in_array($ext, $css,   true)) return ['/*>>', '>>*/', '/* '];
        if (in_array($ext, $html,  true)) return ['<!-->>', '<<-->', '<!-- '];
        if (in_array($ext, $sql,   true)) return ['-->>', '<<--', '-- '];

        return ['#>>', '#<<', '# '];
    }

    private static function isTextual(string $s): bool
    {
        if ($s === '') return true;
        if (str_contains($s, "\0")) return false;
        return preg_match('//u', substr($s, 0, 8192)) === 1;
    }

    private static function annotateChanges(string $original, string $new, string $path, array $markers): string
    {
        [$open, $close, $lineComment] = $markers;

        $a = preg_split("/\r\n|\n|\r/", $original);
        $b = preg_split("/\r\n|\n|\r/", $new);
        $n = count($a);
        $m = count($b);

        if ($n * $m > 4_000_000) {
            $body = [];
            foreach ($b as $line) {
                $body[] = $lineComment . $line;
            }
            return "{$open} file too large to diff — full upstream content commented below {$close}\n"
                . implode("\n", $body) . "\n"
                . "{$open} end {$close}\n";
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $out = [];

        $oldBuf = [];
        $newBuf = [];

        $flushSuggestion = function () use (&$out, &$oldBuf, &$newBuf, $open, $close, $lineComment) {
            if (empty($oldBuf) && empty($newBuf)) return;

            if (!empty($oldBuf)) {
                $out[] = "{$open} Old {$close}";
                foreach ($oldBuf as $l) $out[] = $l;
            }
            if (!empty($newBuf)) {
                $out[] = "{$open} New code {$close}";
                foreach ($newBuf as $l) $out[] = $lineComment . $l;
            }
            if (!empty($oldBuf) || !empty($newBuf)) {
                $out[] = "{$open} end {$close}";
            }
            $oldBuf = [];
            $newBuf = [];
        };

        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $flushSuggestion();
                $out[] = $a[$i];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $oldBuf[] = $a[$i];
                $i++;
            } else {
                $newBuf[] = $b[$j];
                $j++;
            }
        }
        while ($i < $n) {
            $oldBuf[] = $a[$i++];
        }
        while ($j < $m) {
            $newBuf[] = $b[$j++];
        }
        $flushSuggestion();

        $header = "{$open} annotated backup — original preserved at {$path} {$close}\n"
            . "{$open} Uncomment the 'New code' block, then delete the 'Old' block to apply. {$close}\n";

        return $header . implode("\n", $out) . "\n";
    }

    static function __isValidTzone(string $timezone)
    {
        static $zones = null;

        if ($zones === null) {
            $zones = array_flip(\DateTimeZone::listIdentifiers());
        }

        if (!isset($zones[$timezone])) {
            return false;
        }
        return true;
    }

    static function encrypt($data, string|null $key = null)
    {
        if ($data == null || $data == "") {
            return null;
        }
        $cipher = "AES-256-CBC";
        $iv_length = openssl_cipher_iv_length($cipher);
        $iv = openssl_random_pseudo_bytes($iv_length);
        $encrypted_data = null;
        if ($key == null || $key == "") {
            $enc = env("encrypt_key") ?? "ctrx_yro";
            $ky = "yro_" . $enc;
            $encrypted_data = openssl_encrypt($data, $cipher, $ky, 0, $iv);
        } else {
            $ky = "yro_" . $key;
            $encrypted_data = openssl_encrypt($data, $cipher, $ky, 0, $iv);
        }

        $combined_data = $iv . $encrypted_data;

        $encrypted_data = base64_encode($combined_data);

        $encrypted_data = strtr($encrypted_data, [
            '+' => '-',
            '/' => '_',
            '=' => '',
            '&' => '%26',
            '#' => '%23',
        ]);
        return $encrypted_data;
    }

    static function decrypt($encrypted_data, string|null $key = null)
    {
        if ($encrypted_data == null || $encrypted_data == "") {
            return null;
        }
        $cipher = "AES-256-CBC";
        $iv_length = openssl_cipher_iv_length($cipher);

        $encrypted_data = strtr($encrypted_data, [
            '-' => '+',
            '_' => '/',
            '%26' => '&',
            '%23' => '#',
        ]);

        $padding_needed = 4 - (strlen($encrypted_data) % 4);
        if ($padding_needed !== 4) {
            $encrypted_data .= str_repeat('=', $padding_needed);
        }

        $decoded_data = base64_decode($encrypted_data, true);
        if ($decoded_data === false) {
            \Classes\Hash::error_save_decryption_error();
        }

        if (strlen($decoded_data) < $iv_length) {
            \Classes\Hash::error_save_decryption_error();
        }
        $iv = substr($decoded_data, 0, $iv_length);
        $encrypted_data = substr($decoded_data, $iv_length);

        $decryption_key = $key ?: env("encrypt_key");
        $newDec = "yro_" . $decryption_key;
        $decrypted_data = openssl_decrypt($encrypted_data, $cipher, $newDec, 0, $iv);

        if ($decrypted_data === false || !mb_check_encoding($decrypted_data, 'UTF-8')) {
            \Classes\Hash::error_save_decryption_error();
        }

        return $decrypted_data;
    }

    public static function systemMaintenance($variables = [], $page = "maintenance", $exit = true)
    {
        $errorpage = append_php($page);
        if (! defined("prev_page")) define("prev_page", prev_page());
        if ($variables) {
            extract($variables);
        }
        include "views/core/main/" . $errorpage;
        if ($exit) {
            exit;
        }
    }

    public static function get_prev_path_toSave()
    {
        $prevPath = "/";

        if ($_GET) {
            $arr = [];
            foreach ($_GET as $kk => $vv) {
                $arr[] = $kk . "=" . $vv;
            }
            $prevPath = current_page() . "?" . implode("&", $arr);
        } else {
            $prevPath = current_page();
        }
        $prevPath = str_starts_with($prevPath, "/") ? $prevPath : "/" . $prevPath;
        return $prevPath;
    }

    public static function include_all_autoFiles()
    {
        $beconfig = glob('app/config/*.php');
        foreach ($beconfig as $k => $v) {
            if ($v == "app/config/ql.php" || $v == "app\config\ql.php") continue;
            if ($v == "app/config/file_reader.php" || $v == "app\config\\file_reader.php") continue;
            if ($v == "app/config/migration.php" || $v == "app\config\migration.php") continue;
            include_once $v;
        }
    }

    static function _isKabab()
    {
        $kabab = $GLOBALS['ctrx_views_conf_a_vars']['kebab_case'] ?? false;
        return $kabab;
    }

    static function _makeKebab($string)
    {
        $string = str_replace("/", "-", $string);
        return $string;
    }

    static function _checkKebab($string)
    {
        $kebab = $GLOBALS['ctrx_views_conf_a_vars']['kebab_case'] ?? false;
        if ($kebab) {
            $string = str_replace("/", "-", $string);
            return $string;
        } else {
            $string = str_replace("-", "/", $string);
            return $string;
        }
    }

    static function _convertStructure(string $path, string $separator, bool $dryRun = false, string $extension = ".php"): array
    {
        $path = rtrim($path, '/\\');
        if (!is_dir($path)) {
            throw new RuntimeException("Directory not found: $path");
        }
        if (!isset(['-' => 1, '/' => 1][$separator])) {
            throw new InvalidArgumentException("Separator must be '-' or '/'");
        }

        $ext = ltrim($extension, '.');
        if ($ext === '') {
            throw new InvalidArgumentException("Extension cannot be empty");
        }
        $extDot = '.' . $ext;

        $result = ['moved' => [], 'removed' => [], 'skipped' => [], 'errors' => []];

        if ($separator === '/') {
            foreach (glob("$path/*-*$extDot") as $file) {
                $basename = basename($file);
                $parts    = explode('-', pathinfo($basename, PATHINFO_FILENAME));

                if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
                    $result['skipped'][] = $basename;
                    continue;
                }

                [$section, $page] = array_map('trim', $parts);
                $dir    = "$path/$section";
                $target = "$dir/$page$extDot";

                if (file_exists($target)) {
                    $result['errors'][] = "$basename -> $section/$page$extDot (target exists)";
                    continue;
                }
                if ($dryRun) {
                    $result['moved'][] = "$basename -> $section/$page$extDot (dry run)";
                    continue;
                }
                echo $file;
                try {
                    if (str_contains($file, "/_")) continue;
                    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                        throw new RuntimeException("cannot create $dir");
                    }
                    if (!rename($file, $target)) {
                        throw new RuntimeException("rename failed");
                    }
                    $result['moved'][] = "$basename -> $section/$page$extDot";
                } catch (Throwable $e) {
                    $result['errors'][] = "$basename: {$e->getMessage()}";
                }
            }
        } else {
            foreach (glob("$path/*", GLOB_ONLYDIR) as $dir) {
                $section = basename($dir);

                foreach (glob("$dir/*$extDot") as $file) {
                    $page   = basename($file);
                    $target = "$path/{$section}-{$page}";

                    if (file_exists($target)) {
                        $result['errors'][] = "$section/$page -> {$section}-{$page} (target exists)";
                        continue;
                    }
                    if ($dryRun) {
                        $result['moved'][] = "$section/$page -> {$section}-{$page} (dry run)";
                        continue;
                    }
                    try {
                        if (str_contains($file, "/_")) continue;
                        if (!rename($file, $target)) {
                            throw new RuntimeException("rename failed");
                        }
                        $result['moved'][] = "$section/$page -> {$section}-{$page}";
                    } catch (Throwable $e) {
                        $result['errors'][] = "$section/$page: {$e->getMessage()}";
                    }
                }

                if (is_dir($dir)) {
                    $remaining = array_diff(scandir($dir), ['.', '..']);
                    if (empty($remaining)) {
                        if ($dryRun) {
                            $result['removed'][] = "$section/ (dry run)";
                        } elseif (rmdir($dir)) {
                            $result['removed'][] = "$section/";
                        }
                    }
                }
            }
        }

        return $result;
    }

    public static function getPastDueCronJobs()
    {
        $tbl = 'ctrx_cron';
        $now = date('Y-m-d H:i:s');
        $sql = "SELECT * FROM `" . $tbl . "` 
                WHERE status = 'active' 
                AND next_run IS NOT NULL 
                AND next_run <= ? 
                ORDER BY next_run ASC";

        return \Classes\DB::query($sql, [$now]);
    }

    public static function selfCurl($url, $headers = [], $data = [])
    {
        $head = [
            'Content-Type: application/json',
            ...$headers
        ];

        $root = env('rootpath');
        $ch = curl_init("$root/$url");

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $head,
            CURLOPT_POSTFIELDS => json_encode($data ?? []),
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            die(curl_error($ch));
        }

        curl_close($ch);

        return $response;
    }

    public static function getCronResponse(string $controller, $data = [])
    {
        $controller = trim($controller, "/");
        if (! str_ends_with($controller, ".php")) {
            $controller = $controller . ".php";
        }
        $file = "app/_controller/" . $controller;
        if (! is_file($file)) {
            throw new Error("$file not found");
        }

        if ($data) {
            extract($data);
        }
        include $file;
        $content = file_get_contents($file);

        return $content;
    }

    public static function loadTranslations()
    {
        if (! isset($_COOKIE['__ctrx_translate'])) {
            return;
        }

        $lang = $_COOKIE['__ctrx_translate'];

        if ($lang == "") {
            return;
        }

        if (isset($GLOBALS['ctrx_translations'][$lang])) {
            return;
        }

        $cacheDir = 'views/core/partials/cache/';
        $jsonFile = $cacheDir . "translations_{$lang}.json";

        if (file_exists($jsonFile)) {
            $translations = json_decode(file_get_contents($jsonFile), true);
            if (is_array($translations)) {
                $GLOBALS['ctrx_translations'][$lang] = $translations;
                $GLOBALS['ctrx_translations_loaded'] = true;
                return;
            }
        }

        $GLOBALS['ctrx_translations'][$lang] = [];
        $GLOBALS['ctrx_translations_loaded'] = true;
    }
}