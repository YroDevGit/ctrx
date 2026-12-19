<?php

/**
 * This is CTRX framework
 * Made by Tyrone Limen Malocon
 */
require_once 'vendor/autoload.php';
include_once "app/php/core/partials/envloader.php";
/**
 * Session initialize
 */
session_start();

/**
 * Basix server adopt by codetazer and ctrx
 */
$basixserver = $_SERVER['HTTP_HOST'];
$req = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$req = trim($req, "/");
$rooth = env("rootpath") ?? "http://localhost:9999";
$rooth = trim($rooth, "/");
$b_all = $basixserver . "/" . $req;
$subdomain = env("subdomain") ?? null;
$subdomain = trim($subdomain, "/");
if ($subdomain) {
    if (str_starts_with($req, $subdomain) && $req) {
        $expl = explode($subdomain, $req);
        $void = $expl[0] ?? null;
        $req = $expl[1] ?? null;
        if ($req) {
            $req = trim($req, "/");
        }
    }
}

define('mainpath', $subdomain ? $rooth . "/" . $subdomain : $rooth);
define("ctrx_param", strtolower($req));

$system = glob('app/php/core/partials/bin/*.php');
include_once "app/php/core/partials/be.php";

if (env("global_db_access") == "yes") {
    include_once "app/php/core/partials/backend.php";
}
/**
 * Post request initialize
 */
$_POST = postdata();

foreach ($system as $k => $v) {
    include_once $v;
}

include_once "app/php/core/partials/ctrxc.php";

define("roothpath", env("roothpath"));

if ($req == "api") {
    json_response([
        "code" => env("success_code"),
        "message" => "CTRX framework by CodeYro"
    ]);
}

include "app/php/core/system/loader.php";

/**
 * Ctrx Game for devs
 */
if (str_starts_with($req, "ctrx/game")) {
    \Classes\Ctrx::use_tool("app/php/core/system/ctrxgame.php", "ctrx/game");
    exit;
}

if ($req == "ctrx.yro.ctrstorage.images/getall") {
    $GLOBALS['basixs_current_be_ctrx'] = "ctrx.yro.ctrstorage.images/getall";
    include "app/picker/images_config.php";
    exit;
}

if ($req == "ctrx.yro.ctrstorage.images/uploadHere") {
    $GLOBALS['basixs_current_be_ctrx'] = "ctrx.yro.ctrstorage.images/uploadHere";
    include "app/picker/upload_config.php";
    exit;
}

if ($req == "ctrx.yro.ctrstorage.images/deleteImg") {
    $GLOBALS['basixs_current_be_ctrx'] = "ctrx.yro.ctrstorage.images/deleteImg";
    include "app/picker/remove_config.php";
    exit;
}

/**
 * This is backend endpoint
 */

if (str_starts_with($req, "api/")) {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        header("Access-Control-Allow-Origin: $origin");
    }
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: " . env("allowed_headers"));
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }
    if (env('single_thread') && env('single_thread') == "yes") {
        if (isset($_COOKIE[ctrxc_ccookie_single_thread()])) {
            exit;
        }
    }
    $_COOKIE[ctrxc_ccookie_single_thread()] = ctrxc_ccookie_single_thread();
    include_once "app/php/core/partials/backend.php";

    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        throw new ErrorException($errstr, $errno, 0, $errfile, $errline);
    });
    try {
        $GLOBALS['ctrx_endpoint'] = "BE";
        $tzctrxzone = env('time_zone') ?? $_COOKIE["__ctrx_server_timezone"] ?? \Classes\Request::timezone() ?? null;
        if($tzctrxzone && \Classes\Ctrx::__isValidTzone($tzctrxzone)){
            date_default_timezone_set($tzctrxzone);
        }

        $serve = "";

        $GLOBALS['ctr_unique_request_id_x0015'] = ctr_generate_request_id();

        if (str_starts_with($req, "api/")) $serve = "api";
        $newReq = "";
        if ($serve == "api") $newReq = str_replace("api/", "", $req);
        $reqmeth = strtolower(request_method());

        $GLOBALS['basixs_current_be_ctrx'] = $newReq;
        defined("route") || define("ROUTE", rem_php($newReq));

        header("Cache-Control: private, max-age=0");

        \Classes\Ctrx::include_all_autoFiles();

        if (env("cross_origin_sharing") == "yes") {
            $allowAllOrigin = env("allow_all_origin");
            if ($allowAllOrigin != "yes") {
                $allowed = \Classes\Cors::get_allowed_origin("string");
                if ($allowed) {
                    header("Access-Control-Allow-Origin: " . $allowed);
                } else {
                    header_remove("Access-Control-Allow-Origin");
                }
            }
        } else {
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            $rpath = rootpath;
            if ($origin !== '' && $origin !== $rpath) {
                header('Content-Type: application/json');
                http_response_code(403);
                echo json_encode([
                    "code" => 403,
                    "message" => "Sorry, we are unable to share resources to '$origin'"
                ]);
                exit;
            }
        }
        if ($newReq == "ctrx_x_ctrql_request_authorized_ql") {
            include "app/php/core/system/ctrql.php";
            exit;
        }
        $is_in = isset($_REQUEST["ctrx_" . $reqmeth . "_" . $newReq]) ? $_REQUEST["ctrx_" . $reqmeth . "_" . $newReq] : null;
        if (! $is_in) {
            $autoLive = env("auto_routes") == "yes"
                && \Classes\Ctrx::file_exists_strict("app/_controller/" . append_php($newReq));
            if (! $autoLive) {
                $matched = \Classes\Router::match($reqmeth, $newReq);
                if ($matched) {
                    foreach ($matched['params'] as $pk => $pv) { $_GET[$pk] = $pv; }
                    $is_in = ["route" => $matched['route'], "method" => $reqmeth,
                              "intro" => "ctrx_" . $reqmeth . "_"];
                }
            }
        }
        if (! $is_in) {
            if (env("auto_routes") == "yes") {
                $newReqPHP = append_php($newReq);
                if (! \Classes\Ctrx::file_exists_strict("app/_controller/$newReqPHP")) {
                    ctrx_response(["code" => env('notfound_code'), "message" => "Controller '$newReq' not found.!"], 500);
                }
            } else {
                $upperReqMethod = strtoupper($reqmeth);
                ctrx_response(["code" => env('notfound_code'), "message" => "Route: ($upperReqMethod) '$newReq' not found.!"], 500);
            }
            \Classes\Ctrx::file_exists_strict("app/_controller/$newReqPHP");
            include "app/_controller/$newReqPHP";
            throw new Exception("Controller endpoint not reached");
        }
        $route = append_php($is_in['route']);
        if (isset($is_in['middleware'])) {
            foreach ($is_in['middleware'] as $k => $v) {
                $mw = append_php($v);
                include "app/middleware/$mw";
            }
            if (! \Classes\Ctrx::file_exists_strict("app/_controller/$route")) {
                ctrx_response(["code" => env('notfound_code'), "message" => "Controller '$route' not found.!"], 500);
            }
        } else {
            if (! \Classes\Ctrx::file_exists_strict("app/_controller/$route")) {
                ctrx_response(["code" => env('notfound_code'), "message" => "Controller '$route' not found.!"], 500);
            }
        }
        include "app/_controller/$route";
        throw new Exception("Controller endpoint not reached");
    } catch (Throwable $e) {
        ctrx_response(["code" => error_code, "message" => $e->getMessage(), "trace" => $e->getTrace()], 500, $e);
    } catch (PDOException $e) {
        ctrx_response(["code" => error_code, "message" => $e->getMessage(), "trace" => $e->getTrace()], 500, $e);
    } catch (Exception $e) {
        ctrx_response(["code" => error_code, "message" => $e->getMessage(), "trace" => $e->getTrace()], 500, $e);
    } catch (InvalidArgumentException $e) {
        ctrx_response(["code" => error_code, "message" => $e->getMessage(), "trace" => $e->getTrace()], 500, $e);
    } finally {
        restore_error_handler();
    }
    exit;
} else {
    if(str_contains($req, "_")){
        if(\Classes\Ctrx::_hasUnderscoreDir($req)){
            \Classes\Ctrx::forbidden_page();
        }
    }
    $trnsltn = $_GET['ctrx_translate'] ?? $_COOKIE['__ctrx_translate'] ?? null;
    if (isset($_GET['ctrx_translate'])) {
        $GLOBALS['_CTRX_COOKIES']['__ctrx_translate'] = $trnsltn;
        $_COOKIE['__ctrx_translate'] = $trnsltn;
    }
    $GLOBALS['ctrx_endpoint'] = "FE";
    $GLOBALS['ctr_unique_request_id_x0015'] = ctr_generate_request_id();

    $csrfHashCode = encrypted_csrf_codetazer(25);
    #$GLOBALS['_CTRX_COOKIES'][ctr_secure_key] = $csrfHashCode;

    error_reporting(E_ALL);
    if (env_in_prod()) {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
    } else {
        ini_set('display_errors', '1');
    }

    ob_start();
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        if (!(error_reporting() & $errno)) {
            return false;
        }
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    });

    try {
        include "views/core/partials/system/jsloader.php";
        $view_config = file_get_contents("views/fe_config.json");
        $view_config = json_decode($view_config, true);
        $view_config['build'] = isset($view_config['build']) && $view_config['build'] ? "views/build/" : "views/js/";
        if (json_last_error() === JSON_ERROR_NONE) {
            $GLOBALS['ctrx_views_conf_a_vars'] = $view_config;
        }
        $tzctrxzone = env('time_zone') ?? $_COOKIE["__ctrx_server_timezone"] ?? null;
        if($tzctrxzone && \Classes\Ctrx::__isValidTzone($tzctrxzone)){
            date_default_timezone_set($tzctrxzone);
        }
        $mainpage = $view_config['main_page'] ?? "main";
        $mainpage = append_php($mainpage);
        $mainnophp = rem_php($mainpage);
        $req = $req ? $req : $mainnophp;
        if ($_GET) {
            $phar = array_as_param($_GET);
            $GLOBALS['basixs_current_fe_ctrx'] = $req . $phar;
        } else {
            $GLOBALS['basixs_current_fe_ctrx'] = $req;
        }
        $feconfig = glob('views/app/config/*.php');
        foreach ($feconfig as $k => $v) {
            $vv = append_php($v);
            include $vv;
        }
        $is_in = $_REQUEST["ctrxfe_" . $req] ?? null;
        if ($is_in) {
            $mw = $is_in["middleware"] ?? null;
            $parent = $is_in["parent"] ?? null;
            if ($mw) {
                foreach ($mw as $k => $v) {
                    $phpfile = append_php($v);
                    $mdfile = "views/app/middleware/" . $phpfile;
                    if (! \Classes\Ctrx::file_exists_strict($mdfile)) {
                        throw new Exception("Middleware $v not found.!");
                    }
                    include $mdfile;
                }
            }
        }

        $page = append_php($req);
        $fullpath = "views/pages/" . $page;

        $maintnanc = env("system_maintenance") ?? "no";
        if ($maintnanc != "no") {
            \Classes\Ctrx::systemMaintenance();
        }

        if (! defined("prev_page")) define("prev_page", prev_page());

        if ($req == "ctrx/logout") {
            $lgt = fe_config("default_logout");
            $page = $_GET['page'] ?? \Classes\Ctrx::get_logout_page() ?? $lgt ?? "/";
            \Classes\Ctrx::delete_user_data();
            \Classes\Ccookie::delete("ctrx_user_logout_page");
            ctrx_save_cookies();
            redirect($page);
        }

        if ($req == "ctrx/admin/logout") {
            $lgt = fe_config("default_logout");
            $page = "/";
            \Classes\Ctrx::remove_admin_data();
            ctrx_save_cookies();
            redirect($page);
        }
        /**
         * Ctrx DB tools for database management
         */
        if (str_starts_with($req, "ctrx/database")) {
            $data = \Classes\Ctrx::get_admin_data();
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect("ctrx/logout", "page", 2);
                return;
            }
            Classes\Ctrx::use_database_management();
        }

        /**
         * Ctrx DB tools for database management
         */
        if (str_starts_with($req, "ctrx/logs")) {
            $data = \Classes\Ctrx::get_admin_data();
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect("ctrx/logout", "page", 2);
                return;
            }
            Classes\Ctrx::use_logs_tools();
        }
        /**
         * Ctrx DB tools for import export
         */
        if (str_starts_with($req, "ctrx/data")) {
            $data = \Classes\Ctrx::get_admin_data();
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect("ctrx/logout", "page", 2);
                return;
            }
            \Classes\Ctrx::use_db_tools();
        }
        /**
         * Ctrx Translation tools for import export
         */
        if (str_starts_with($req, "ctrx/roles")) {
            $data = \Classes\Ctrx::get_admin_data();
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect("ctrx/logout", "page", 2);
                return;
            }
            \Classes\Ctrx::use_roles_tools();
        }
        /**
         * Ctrx Translation tools for import export
         */
        if (str_starts_with($req, "ctrx/pagemgt")) {
            $data = \Classes\Ctrx::get_admin_data();
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect("ctrx/logout", "page", 2);
                return;
            }
            include "app/php/core/system/pgmgt.php";
            exit;
        }
        /**
         * Ctrx Translation tools for import export
         */
        if (str_starts_with($req, "ctrx/translations")) {
            $data = \Classes\Ctrx::get_admin_data();
            $logoutPage = \Classes\Ctrx::get_logout_page() ?? "/";
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect($logoutPage, "page", 2);
                return;
            }
            \Classes\Ctrx::use_translate_tools();
        }
        /**
         * Ctrx Constants management
         */
        if (str_starts_with($req, "ctrx/constants")) {
            $data = \Classes\Ctrx::get_admin_data();
            $logoutPage = \Classes\Ctrx::get_logout_page() ?? "/";
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect($logoutPage, "page", 2);
                return;
            }
            include "app/php/core/system/const.php";
            exit;
        }
        /**
         * Ctrx Tools page
         */
        if ($req == "ctrx") {
            \Classes\Ctrx::_dl_SDB();
            $data = \Classes\Ctrx::get_admin_data();
            $logoutPage = \Classes\Ctrx::get_logout_page() ?? "/";
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(10, 60, "ctrx/adm1n100505/l0g1n1y00r5o14");
                include_once "app/php/core/system/toollogin.php";
                return;
            }
            $userTools = \Classes\Ctrx::get_access_tools();
            if (empty($userTools)) {
                \Classes\Ctrx::forbidden_page();
            }
            $GLOBALS['data_admin'] = $data;
            unset($data);
            include_once "app/php/core/system/toolpicker.php";
            \Classes\Ctrx::ctrx_save_previous_pages();
            exit;
        }

        if($req == "ctrx/capi"){
            $data = \Classes\Ctrx::get_admin_data();
            $logoutPage = \Classes\Ctrx::get_logout_page() ?? "/";
            if (! $data) {
                \Classes\Ctrx::page_rate_limit(5, 60, "ctrx/admin1005/unauth1y00r5o14");
                echo "<b style='color:red;'>You are not authorize to accesss this page</b>";
                redirect($logoutPage, "page", 2);
                return;
            }
            include "views/code/src/capi/ctrx-capi-index.php";
            exit;
        }

        if (! \Classes\Ctrx::file_exists_strict($fullpath)) {
            $fullpath = rem_php($fullpath);
            if(str_ends_with($fullpath, ".html")){
                include $fullpath;
                exit;
            }
            if(is_dir($fullpath) && file_exists($fullpath."/index.php")){
                \Classes\Ctrx::_set_current_fe($req."/index");
                $fullpath = $fullpath."/index.php";
            }else{
                $errorpage = $view_config["page_not_found"] ?? "404";
                \Classes\Ctrx::page404($errorpage, false);
                exit;
            }
        }

        \Classes\Ctrx::loadTranslations();
        
        include $fullpath;
        private_loadAllJsFiles();
        if (env('debugger') == "yes") {
            include_once "views/core/partials/system/dev.php";
        }
        \Classes\Ctrx::ctrx_save_previous_pages();
        ctrx_save_cookies();
    } catch (Throwable $e) {
        ob_clean();
        $reqid = ctr_get_current_request_id();
        if (env_in_prod()) {
            $error = $e;
            if ($error) {
                $fulltrace = env("full_trace");
                $e_msg = $error->getMessage();
                $e_file = $error->getFile();
                $e_line = $error->getLine();
                $e_trace = $error->getTrace();

                $fandl = "@";

                if (! str_contains($e_file, "\app\php\core")) {
                    $fandl = "@" . $e_file . " Line " . $e_line . " ";
                }

                $all = [];
                foreach ($e_trace as $k => $v) {
                    $file = $v['file'] ?? null;
                    if (! $file) {
                        continue;
                    }

                    if ($fulltrace == "no" && str_contains($file, "\app\php\core")) {
                        continue;
                    }
                    $all[] = $v;
                }
                $e_error = json_encode($all);
                ctrx_log($e_msg . " " . $fandl . "Trace: " . $e_error, "frontend", $reqid);
            }
            $servererror = $view_config["prod_error_page"] ?? "dev_error";
            $servererror = append_php($servererror);
            $file =  "views/core/errors/$servererror";
            include $file;
            exit;
        } else {
            $trace = $e->getTrace();
            $fulltrace = env("full_trace");

            $all = [];
            foreach ($trace as $k => $v) {
                $file = $v['file'] ?? null;
                if (! $file) {
                    continue;
                }

                if ($fulltrace == "no" && (str_contains($file, "app\php\core\\") || str_contains($file, "app/php/core/"))) {
                    continue;
                }
                $all[] = $v;
            }

            $getFile = $e->getFile();
            $getLine = $e->getLine();
            if (str_contains($getFile, "app\php\core\\") || str_contains($getFile, "app/php/core/")) {
                $getFile = $all[0]["file"] ?? $getFile;
                $getLine = $all[0]["line"] ?? $getFile;
            }

            $error = [
                'message' => $e->getMessage(),
                'file'    => $getFile,
                'line'    => $getLine,
                'trace'   => $all
            ];

            $servererror = $view_config["dev_error_page"] ?? "dev_error";
            $servererror = append_php($servererror);
            include "views/core/errors/$servererror";
        }
    } finally {
        restore_error_handler();
        ob_end_flush();
    }
}