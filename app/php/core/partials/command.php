<?php
require_once 'vendor/autoload.php';

use Classes\Ctrx;

if (PHP_SAPI !== 'cli') {
    echo "This script should only be run from the command line.";
    exit(1);
}

function display_result(string $message, $end = false)
{
    echo $message;
    echo "\n";
    if ($end) {
        exit;
    }
}

function deleteFolderCommand($dir)
{
    if (!\Classes\Ctrx::file_exists_strict($dir)) return true;
    if (!is_dir($dir)) return unlink($dir);

    foreach (scandir($dir) as $item) {
        if ($item == '.' || $item == '..') continue;
        if (!deleteFolderCommand($dir . DIRECTORY_SEPARATOR . $item)) return false;
    }
    return rmdir($dir);
}

function AddAllBaseTable($dbname)
{
    $pdo = pdo($dbname);
    $driver = strtolower(env('dbdriver') ?? 'mysql');
    if (in_array($driver, ['pgsql', 'postgres', 'postgresql'])) {
        $stmnt = $pdo->prepare("
            SELECT table_name
            FROM information_schema.tables
            WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
            ORDER BY table_name
        ");
    } else {
        $stmnt = $pdo->prepare("SHOW TABLES");
    }
    $stmnt->execute();
    $tables = $stmnt->fetchAll(PDO::FETCH_COLUMN);

    $internalTable = ["ctrx_roles", "ctrx_roles_access", "translations"];
    foreach ($tables as $filename) {
        $newname  = ucfirst($filename);
        $smallName = strtolower($filename);
        if (in_array($smallName, $internalTable)) {
            continue;
        }
        if ($filename)
            $phpFile = "app/base/" . ucfirst($newname) . ".php";

        $phpContent = <<<EOT
    <?php 
    namespace Tables;
    use Classes\BaseTable;

    class $newname extends BaseTable {
        
        protected \$table = "$filename";

        protected \$primaryKey = "id";

        protected \$fillable = [];

        protected \$guarded = [];

        protected \$hidden = [];

        protected \$timestamps = false;
    }
    ?>
    EOT;

        if (file_exists($phpFile)) {
            echo "✔️ Base file already created: $phpFile\n\n";
            continue;
        } else {
            if (file_put_contents($phpFile, $phpContent) !== false) {
                echo "✔️ Base file created successfully: $phpFile\n\n";
            } else {
                continue;
            }
        }
    }
}

$arguments = $argv;
$route = isset($arguments[1]) ? strtolower($arguments[1]) : '';
$filename = isset($arguments[2]) ? $arguments[2] : '';
$extra = isset($arguments[3]) ? $arguments[3] : '';
$exxr = isset($arguments[4]) ? $arguments[4] : '';

if ($route == "run" || $route == "server") {
    include_once "app/php/core/partials/envloader.php";
    if($filename == "--docker"){
        $res = exec("docker compose start", $output);
        foreach ($output as $kk => $vv) {
            if (! $vv || $vv == "" || $vv == null) echo "\n";
            echo $vv . "\n";
        }
    exit;
    }
    $host = env("rootpath");
    $exp = explode("//", $host);
    $runner = $exp[1];

    $portExp = explode(":", $runner);
    $h = $portExp[0];
    $p = $portExp[1];
    if (\Classes\Ctrx::file_exists_strict("exec.php")) {
        include "exec.php";
    }

    if ($host == null) {
        echo "❌ ERROR: 'rootpath' has no value (.env file)\n";
        echo "💡 You can use: http://localhost:9999 as rootpath\n\n";
        exit;
    }

    if ($filename == "mobile" || $filename == "public") {
        $host = env("rootpath");
        $root = realpath(__DIR__ . '/../../');
        $cmd = "php -S 0.0.0.0:$p -t $root";
        echo "\n⚡⚡ CodeTazer Framework by CodeYRO⚡⚡\n\n";
        echo "🌐 public ip @ " . "\033[41m$host\033[0m\n" . "\n";
        echo "--You can stop server by CTRL+C on your console\n\n";
        passthru($cmd);
        exit;
    }

    $dir = env("main_dir");
    $dir_msg = "";
    $dir_comm = "";
    if ($dir != null) {
        $dir = realpath(__DIR__ . '/../../');

        if (!is_dir($dir)) {
            echo "❌ Directory $dir does not exist.\n";
            exit(1);
        }
        $dir_comm = " -t \"$dir\"";
        $dir_msg = "📁 Document root: $dir\n";
    }

    $fwork = "CodeTazer Framework by CodeYRO";
    echo "\n⚡⚡ \033[1m$fwork\033[0m⚡⚡\n\n";
    echo "🔄 Serving at " . "\033[1;33m$host\033[0m\n" . "\n";
    echo "🔗 Front-End:  " . "\033[32m$host\033[0m\n";
    echo "🔗 Back-End:  " . "\033[32m$host/api/\033[0m\n";
    echo $dir_msg;
    echo "--You can stop server by CTRL+C on your console\n\n";


    $phpPath = PHP_BINARY;

    $cmd = "php -S $runner index.php" . $dir_comm;
    passthru($cmd);
    exit;
}else if($route == "stop" && $filename == "--docker"){
    $res = exec("docker compose stop", $output);
        foreach ($output as $kk => $vv) {
            if (! $vv || $vv == "" || $vv == null) echo "\n";
            echo $vv . "\n";
        }
}else if($route == "build" && $filename == "--docker"){
    $res = exec("docker compose up --build", $output);
        foreach ($output as $kk => $vv) {
            if (! $vv || $vv == "" || $vv == null) echo "\n";
            echo $vv . "\n";
        }
}else if(($route == "remove" || $route == "delete" || $route == "down") && $filename == "--docker"){
    $res = exec("docker compose down", $output);
        foreach ($output as $kk => $vv) {
            if (! $vv || $vv == "" || $vv == null) echo "\n";
            echo $vv . "\n";
        }
}else if($route == "stop" && $filename == "--docker"){
    $res = exec("docker compose stop", $output);
        foreach ($output as $kk => $vv) {
            if (! $vv || $vv == "" || $vv == null) echo "\n";
            echo $vv . "\n";
        }
} else if ($route == "tables") {
    if (! $filename) {
        echo "❌ Invalid tables command.!";
        exit;
    }
    if ($filename == "sync") {
        include "app/php/core/partials/envloader.php";
        include "app/php/core/partials/be.php";
        $db = env("database");
        if (! $db) {
            echo "❌ Database not set @env.!";
            exit;
        }
        AddAllBaseTable($db);
    }
} else if ($route == "+class") {
    if ($filename == "") {
        echo "❌ Please provide a filename for the class.\n";
        exit(1);
    }
    $newname = ucfirst($filename);
    $phpFile = "app/php/core/classes/" . ucfirst($newname) . ".php";

    $phpContent = <<<EOT
    <?php
    namespace Classes;

    class $newname{

        //create a function here...

    }
    ?>
    EOT;

    if (\Classes\Ctrx::file_exists_strict($phpFile)) {
        echo "❌ File already exists. Please choose a different name.\n";
        exit(1);
    } else {
        if (file_put_contents($phpFile, $phpContent) !== false) {
            echo "✔️ Class file created successfully: $phpFile\n\n";
            exit(0);
        } else {
            echo "❌ Failed to create Class file.\n";
            exit(1);
        }
    }
} else if ($route == "generate:testdb" || $route == "generate:test:db") {
    if (! dir("views/pages/test/")) {
        @mkdir("views/pages/test/");
    }
    copy(
        'app/php/core/system/dtbs.php',
        'views/pages/test/db.php'
    );

    include_once "app/php/core/partials/envloader.php";
    $root = env('rootpath');

    echo "\n✅ Test db has been created @views/pages/test/db.php.\n";
    echo "⚠️  Please do not expose this in public.\n\n";
    echo "Test-DB url @: $root/test/db\n\n";

    exit;
} else if ($route == "generate:docker") {
    echo "\n";
    if (! file_exists(".htaccess")) {
        copy(
            'app/php/core/support/.htaccess',
            '.htaccess'
        );
    }
    echo "✅ Generated .htaccess\n";

    if (! file_exists("Dockerfile")) {
        copy(
            'app/php/core/support/Dockerfile',
            'Dockerfile'
        );
    }
    echo "✅ Generated Dockerfile\n";

    if (! file_exists("compose.yml")) {
        copy(
            'app/php/core/support/compose.yml',
            'compose.yml'
        );
        echo "✅ Generated compose.yml\n";
    }

    if (! file_exists(".gitignore")) {
        copy(
            'app/php/core/support/.gitignore',
            '.gitignore'
        );
        echo "✅ Generated .gitignore\n";
    }
    echo "\n";
    exit;
} else if ($route == "generate:htaccess") {
    if (! file_exists(".htaccess")) {
        copy(
            'app/php/core/support/.htaccess',
            '.htaccess'
        );
    }
    echo "\n✅ Generated .htaccess\n\n";
    exit;
} else if ($route == "generate:required" || $route == "ctrx:required") {
    echo "\n";
    if (! file_exists(".htaccess")) {
        copy(
            'app/php/core/support/.htaccess',
            '.htaccess'
        );
    }
    echo "✅ Generated .htaccess\n";
    if (! file_exists(".gitignore")) {
        copy(
            'app/php/core/support/.gitignore',
            '.gitignore'
        );
        echo "✅ Generated .gitignore\n";
    }
    echo "\n";
    exit;
} else if ($route == "reset:dev") {
    if (file_exists(".gitignore")) {
        unlink(".gitignore");
    }
    if (file_exists(".htaccess")) {
        unlink(".htaccess");
    }
    if (file_exists("compose.yml")) {
        unlink("compose.yml");
    }
    if (file_exists("Dockerfile")) {
        unlink("Dockerfile");
    }
    echo "\n✅ Done\n\n";
    exit;
} else if ($route == "js:build") {
    $sourceDir = 'views/js';
    $destDir   = 'views/build';
    if(is_dir($destDir)){
        deleteFolderCommand($destDir);
    }

    if (!is_dir($sourceDir)) {
        fwrite(STDERR, "Error: Source directory '$sourceDir' does not exist.\n");
        exit(1);
    }

    $sourceDir = rtrim($sourceDir, '/\\');
    $destDir   = rtrim($destDir, '/\\');

    exec('npx terser --version 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "Error: 'npx terser' is not available. Install it with: npm install -g terser\n");
        exit(1);
    }
    echo "Using terser: " . trim(implode(' ', $out)) . "\n\n";

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS)
    );

    $files = [];
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'js') {
            if (preg_match('/\.min\.js$/i', $file->getFilename())) {
                continue;
            }
            $files[] = $file->getPathname();
        }
    }

    if (empty($files)) {
        echo "No .js files found in '$sourceDir'.\n";
        exit(0);
    }

    echo "Found " . count($files) . " JavaScript file(s).\n\n";

    $successCount = 0;
    $failCount    = 0;

    foreach ($files as $srcFile) {
        $relativePath = ltrim(substr($srcFile, strlen($sourceDir)), '/\\');

        $destFile = $destDir . DIRECTORY_SEPARATOR . $relativePath;
        $destDirPath = dirname($destFile);

        if (!is_dir($destDirPath)) {
            if (!mkdir($destDirPath, 0755, true)) {
                fwrite(STDERR, "Failed to create directory: $destDirPath\n");
                $failCount++;
                continue;
            }
        }

        $cmd = sprintf(
            'npx terser %s -o %s -c -m --module 2>&1',
            escapeshellarg($srcFile),
            escapeshellarg($destFile)
        );

        exec($cmd, $output, $returnCode);

        if ($returnCode === 0) {
            echo "✓ $srcFile -> $destFile\n";
            $successCount++;
        } else {
            fwrite(STDERR, "✗ Failed: $srcFile\n");
            fwrite(STDERR, "  " . implode("\n  ", $output) . "\n");
            $failCount++;
        }
        $output = [];
    }

    echo "\n";
    echo "Done. Success: $successCount, Failed: $failCount\n";

    exit($failCount > 0 ? 1 : 0);
} else if ($route == "generate:clean" || $route == "ctrx:clean") {
    $dir = ".vscode/";
    if (! is_dir($dir)) {
        @mkdir($dir);
    }
    $file = "settings.json";
    $fullpath = $dir . $file;
    if(file_exists($fullpath)){
        unlink($fullpath);
    }
    if (! file_exists($fullpath)) {
        file_put_contents($fullpath, <<<EOT
        {
            "files.exclude": {
        
                "app": false, // Backend
                "views": false, // Frontend
        

                "compose.yml": false,
                "Dockerfile": false,
                "favicon.ico": false,
                ".gitignore": true,
                "vendor": true,
                "composer.json": true,
                "composer.lock": true,
                "cli": true,
                ".htaccess": true,
                "index.php": true,
                "jsconfig.json": true,
            }
        }
        EOT);

        copy(
            'app/php/core/support/.gitignore',
            '.gitignore'
        );

        echo "✅ Folder structure cleaner generated";
        exit;
    }
} else if ($route == "reset:docker") {
    if (file_exists("compose.yml")) {
        unlink("compose.yml");
    }
    if (file_exists("Dockerfile")) {
        unlink("Dockerfile");
    }
    echo "\n\n✅ Done\n\n";
    exit;
} else if ($route == "+controller" || $route == "+ctrl" || $route == "+c") {
    if ($filename == "") {
        echo "❌ Please provide a filename for the controller.\n";
        exit(1);
    }
    if (! str_contains($filename, "/")) {
        echo "❌ Please provide a valid route name, Example: admin/add.\n";
        exit(1);
    }

    $apipath = "";
    if ($extra && str_starts_with($extra, "--")) {
        $extra = substr($extra, 2);
        //$extra = $explode[1] ?? null;
        if (! $extra) {
            echo "❌ unable add route format.\n";
            exit(1);
        }
        $apipath = "$extra/";
    }
    $newname = ucfirst($filename);
    $exp = explode("/", $filename);
    $fdr = $exp[0];
    $fls = $exp[sizeof($exp) - 1];
    unset($exp[sizeof($exp) - 1]);
    if (!$fdr || !$fls) {
        echo "❌ Invalid file format";
        exit;
    }

    $fpath = implode("/", $exp);
    $exp1 = explode(",", $fls);
    $filename = "";
    $counter = 0;
    echo "\n";
    foreach ($exp1 as $ee) {
        $filename = $apipath . $fpath . "/" . $ee;
        $phpFile = "app/_controller/" . $filename . ".php";

        $phpContent = <<<EOT
    <?php //route: $filename

    //Add codes here...
    
    
    EOT;

        if (\Classes\Ctrx::file_exists_strict($phpFile)) {
            echo "✔️ Controller file [$filename] already created @ $phpFile.\n\n";
        } else {
            $directory = dirname($phpFile);

            if (!is_dir($directory)) {
                if (!mkdir($directory, 0777, true)) {
                    echo "Failed to create directories: $directory";
                    exit;
                }
            }

            if (file_put_contents($phpFile, $phpContent) !== false) {
                echo "✔️ Controller file [$filename] created successfully @ $phpFile.\n\n";
            } else {
                echo "❌ Failed to create Route file.\n";
            }
        }
        $counter += 1;
    }
    echo "\n";
    exit;
} else if ($route == "+js") {
    if ($filename == "") {
        echo "\n❌ Please provide a view path for the js\n\n";
        exit(1);
    }
    include "app/php/core/partials/ctrxc.php";
    $path = str_replace("\\", "/", $filename);

    if (! str_starts_with($path, "views/pages/")) {
        if (str_starts_with($path, "/")) {
            $path = "views/pages" . $path;
        } else {
            $path = "views/pages/" . $path;
        }
    }

    $result = preg_replace('#^views[/\\\\]pages[/\\\\]#', '', $path);
    $file = trim($result);
    $file = trim($result, "/");
    $file = trim($result, "\\");
    $file = rem_php($file);

    $js = $file . ".js";
    $dir = dirname($js);
    $jsFolder = "views/js/";
    $dirName = $jsFolder . $dir;
    if (!is_dir($dirName)) {
        @mkdir($dirName, 0777, true);
    }
    $newFile = $jsFolder . $js;
    if (\Classes\Ctrx::file_exists_strict($newFile)) {
        echo "\n❌ File already exist: $newFile\n\n";
        exit;
    }

    $phpContent = <<<EOT
    //Js file for $file
    EOT;

    if (file_put_contents($newFile, $phpContent) !== false) {
        echo "\n✅ JS File created: $newFile\n\n";
    } else {
        echo "\n❌ Failed to create file: $newFile\n\n";
    }

    exit;
} else if ($route == "+model") {
    if ($filename == "") {
        echo "❌ Please provide a filename for the model.\n";
        exit(1);
    }

    if (!is_dir("app/model/")) {
        if (!mkdir("app/model/", 0777, true)) {
            echo "Failed to create model directory";
            exit;
        }
    }
    $newname = ucfirst($filename);
    $phpFile = "app/model/" . ucfirst($newname) . ".php";

    $phpContent = <<<EOT
    <?php 
    namespace Models;
    
    class $newname{
        
        public function __construct() {
            // Constructor code here
            // You can initialize properties or perform setup tasks
        }

        static function test(){
            return "Hello CodeTazer user. This is model file";
        }

    

    }
    EOT;

    if (\Classes\Ctrx::file_exists_strict($phpFile)) {
        echo "❌ File already exists. Please choose a different name.\n";
        exit(1);
    } else {
        if (file_put_contents($phpFile, $phpContent) !== false) {
            echo "\n✔️ Model file created successfully: $phpFile\n\n";
            exit(0);
        } else {
            echo "❌ Failed to create model file.\n\n";
            exit(1);
        }
    }
} else if ($route == "routes" || $route == "get_routes") {
    echo "\n";
    $projectRoot = realpath(__DIR__ . "/../..");
    $path = $projectRoot . "/app/controller";
    if (!is_dir($path)) {
        die("❌ Directory not found: " . $path);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path)
    );

    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $bee = str_replace($path . DIRECTORY_SEPARATOR, '', $file->getPathname());
            $bee = str_replace('\\', "/", $bee);
            if (substr($bee, -4) == '.php') {
                $bax = substr($bee, 0, -4);
                echo $bax . "\n";
                continue;
            }
            echo $bee . "\n";
        }
    }
    echo "\n";
    exit;
}else if($route == "account:add"){
    if($filename == ""){
        echo "❌ Please enter username:password";
        exit;
    }
    $exp = explode(":", $filename);
    $username = $exp[0] ?? null;
    $password = $exp[1] ?? null;

    if(! $username || ! $password){
        echo "❌ Invalid username:password format";
        exit;
    }

    $find = \Classes\SQLite::get("select * from users where username = '$username'");
    if($find){
        echo "❌ Username already exist";
        exit;
    }

    $res = \Classes\SQLite::insert("users",[
        "name" => strtoupper($username),
        "username" => $username,
        "password" => $password,
        "active" => 1
    ]);

    if($res){
        echo "✅ Account created";
    }else{
        echo "❌ Failed";
    }
    exit;
}else if($route == "export:configs"){
    $res = \Classes\Ctrx::_exportConfig();
    if($res){
        echo "✅ ctrx.db exported";
    }else{
        echo "❌ Failed to export";
    }
    exit;
}else if($route == "import:configs"){
    if ($filename == "") {
        $filename = "ctrx.db";
    }
    $import = \Classes\Ctrx::_importConfigs($filename);
    if($import == 1 || $import == 2){
        echo "✅ Config import successful\n";
    }else if($import == 404){
        echo "❌ $filename not found";
    }else{
        echo "❌ Failed to import configs";
    }
    exit;
}else if($route == "account:update"){
    if($filename == ""){
        echo "❌ Please enter username:password";
        exit;
    }
    $exp = explode(":", $filename);
    $username = $exp[0] ?? null;
    $password = $exp[1] ?? null;

    if(! $username || ! $password){
        echo "❌ Invalid username:password format";
        exit;
    }

    $find = \Classes\SQLite::get("select * from users where username = '$username'");
    if(!$find){
        echo "❌ Username not found";
        exit;
    }

    $res = \Classes\SQLite::update("users", [
        "password" => $password
    ], "username = '$username'");

    if($res){
        echo "✅ Account password updated";
    }else{
        echo "❌ Failed";
    }
    exit;
}else if($route == "account:delete"){
    if($filename == ""){
        echo "❌ Please enter username:password";
        exit;
    }

    $username = trim($filename);
    $del = \Classes\SQLite::delete("users", "username = '$username'");
    if($del){
        echo "✅ Account '$username' deleted";
    }else{
        echo "❌ Failed";
    }
    exit;
}else if ($route == "generate:file" || $route == "generate:classes") {
    $ghHeaders =
        "User-Agent: PHP-CTRX-Updater\r\n" .
        "Accept: application/vnd.github+json\r\n";

    if ($route == "generate:classes") {

        function downloadFolder($apiUrl, $targetDir, $headers)
        {
            $opts = [
                "http" => [
                    "method"          => "GET",
                    "header"          => $headers,
                    "ignore_errors"   => true,
                    "timeout"         => 30,
                ]
            ];
            $context  = stream_context_create($opts);
            $response = @file_get_contents($apiUrl, false, $context);

            $http__header = http_get_last_response_headers();
            $status = $http__header[0] ?? 'no response';

            if ($response === false) {
                echo "❌ Error fetching $apiUrl ($status)\n";
                return;
            }

            $decoded = json_decode($response, true);
            if ($decoded === null) {
                echo "❌ Invalid JSON from $apiUrl ($status)\n";
                return;
            }

            if (isset($decoded['type'])) {
                $items = [$decoded];
            } elseif (is_array($decoded)) {
                $items = $decoded;
            } else {
                echo "❌ Unexpected API shape from $apiUrl\n";
                return;
            }

            @mkdir($targetDir, 0777, true);

            foreach ($items as $item) {
                if (!isset($item['name'], $item['type'])) {
                    continue;
                }

                $localPath = $targetDir . DIRECTORY_SEPARATOR . $item['name'];

                if ($item['type'] === 'file') {
                    $raw = $item['download_url'] ?? null;
                    if (!$raw) {
                        echo "❌ No download_url for {$item['path']}\n";
                        continue;
                    }
                    $content = @file_get_contents($raw, false, stream_context_create([
                        "http" => ["header" => "User-Agent: PHP-CTRX-Updater\r\n", "timeout" => 30]
                    ]));
                    if ($content === false) {
                        echo "❌ Failed to download {$item['path']}\n";
                        continue;
                    }
                    if (@file_put_contents($localPath, $content) === false) {
                        echo "❌ Failed to write $localPath\n";
                        continue;
                    }
                    echo "⬇️  {$item['path']}\n";

                } elseif ($item['type'] === 'dir') {
                    downloadFolder($item['url'], $localPath, $headers);
                }
            }
        }

        $root      = realpath(__DIR__ . '/../../');
        $targetDir = "app/php/core/classes";
        $apiUrl    = "https://api.github.com/repos/YroDevGit/ctrx/contents/app/php/core/classes?ref=main";

        echo "\nCTRX\n\n";
        echo "Updating classes....\n\n";

        deleteFolderCommand($targetDir);
        downloadFolder($apiUrl, $targetDir, $ghHeaders);

        echo "\n🎉 CodeTazer App Classes updated!\n\n";
        exit;

    } else if ($route == "generate:file") {

        $extra = $filename;
        $updt = "";
        if ($extra == "") {
            echo "❌ Please enter the file relative path to update\n";
            exit;
        }

        $root       = realpath(__DIR__ . '/../../');
        $targetFile = str_replace('\\', '/', $extra);
        $rawUrl     = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/" . str_replace('\\', '/', $extra);

        if ($extra == "index.php" || $extra == "index") {
            $targetFile = $root . DIRECTORY_SEPARATOR . "index.php";
            $rawUrl     = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/index.php";
        }
        if ($extra == "command") {
            $targetFile = $root . DIRECTORY_SEPARATOR . "_backend\core\command";
            $rawUrl     = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/app/php/core/partials/command.php";
        }
        if ($extra == "--main") {
            $targetFile = $root . DIRECTORY_SEPARATOR . "_backend\core\command";
            $rawUrl     = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/views/pages/main.php";
        }

        if (!file_exists($targetFile)) {
            if(! is_dir(dirname($targetFile))){
                @mkdir(dirname($targetFile), 0777, true);
            }

            if (file_put_contents($targetFile, "...") === false) {
                echo "❌ Failed to create $targetFile\n";
                exit;
            }
            echo "✅ File updated: $targetFile";
        } else {
            if (!is_file($targetFile)) {
                echo "❌ $targetFile is a directory, not a file\n";
                exit;
            }
            echo "🔃 Updating $targetFile.....\n";
        }

        echo "🔃 Fetching new content from CodeTazer.....\n";

        $content = @file_get_contents($rawUrl, false, stream_context_create([
            "http" => ["header" => "User-Agent: PHP-CTRX-Updater\r\n", "timeout" => 30]
        ]));
        if ($content === false) {
            echo "❌ Failed to fetch content from $rawUrl\n";
            exit;
        }

        echo "🔃 Almost done.....\n";
        @mkdir(dirname($targetFile), 0777, true);

        if (file_put_contents($targetFile, $content) === false) {
            echo "❌ Failed to write $targetFile\n";
            exit;
        }

        if ($updt) {
            echo $updt;
            exit;
        }
        echo "✅ $targetFile is now updated!\n\n";
        exit;

    } else if ($filename == "new") {

        echo "\nCTRX\n\n";
        echo "🔃 Fetching composer.json...\n";

        $composerUrl = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/composer.json";
        $composerRaw = @file_get_contents($composerUrl, false, stream_context_create([
            "http" => [
                "header"  => "User-Agent: PHP-CTRX-Updater\r\n",
                "timeout" => 30,
            ]
        ]));

        if ($composerRaw === false) {
            echo "❌ Failed to fetch composer.json from $composerUrl\n";
            echo "   (verify the file exists on the 'main' branch)\n";
            exit;
        }

        $composerData = json_decode($composerRaw, true);
        if (!is_array($composerData)) {
            echo "❌ composer.json is not valid JSON\n";
            exit;
        }

        if (!isset($composerData['changes']) || !is_array($composerData['changes'])) {
            echo "❌ composer.json is missing a 'changes' array\n";
            exit;
        }

        $changes = array_values(array_filter($composerData['changes'], 'is_string'));
        $total   = count($changes);

        if ($total === 0) {
            echo "ℹ️  No files listed in composer.json 'changes'.\n";
            exit;
        }

        echo "📦 Found $total file(s) to update.\n\n";

        $root    = realpath(__DIR__ . '/../../');
        $success = 0;
        $failed  = [];

        $ct = 1;
        foreach ($changes as $relativePath) {
            $p = intval(($ct / $total) * 100);

            // Normalize slashes for both URL and local path
            $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
            $targetFile   = $relativePath;
            $rawUrl       = "https://raw.githubusercontent.com/YroDevGit/ctrx/main/" . $relativePath;

            echo "⬇️  $p%  Updating: $relativePath\n";

            $content = @file_get_contents($rawUrl, false, stream_context_create([
                "http" => [
                    "header"  => "User-Agent: PHP-CTRX-Updater\r\n",
                    "timeout" => 30,
                ]
            ]));

            if ($content === false) {
                echo "   ❌ Failed to fetch $rawUrl\n";
                $failed[] = $relativePath;
                $ct++;
                continue;
            }

            @mkdir(dirname($targetFile), 0777, true);

            if (@file_put_contents($targetFile, $content) === false) {
                echo "   ❌ Failed to write $targetFile\n";
                $failed[] = $relativePath;
                $ct++;
                continue;
            }

            $success++;
            $ct++;
        }

        echo "\n";
        if ($success > 0) {
            echo "✅ $success of $total file(s) updated successfully.\n";
        }
        if (!empty($failed)) {
            echo "⚠️  Failed to update the following file(s):\n";
            foreach ($failed as $f) {
                echo "   - $f\n";
            }
        }

        echo "\n🎉 CodeTazer App files updated!\n\n";
        exit;

    } else {
        echo "❌ Invalid update parameter.";
        exit;
    }
} else if ($route == "--secret") {
    $realpath = realpath(__DIR__ . "/../..");
    $dir = $realpath . "/views/code/src/mods/";
    if (! is_dir($dir)) {
        $creating = @mkdir($dir, 0777, true);
    }
    $secret = ! $filename ? "codetazer_yroez" : $filename;
    try {
        $fl = "env.json";
        $fullpath = $dir . $fl;
        if (\Classes\Ctrx::file_exists_strict($fullpath)) {
            unlink($fullpath);
        }
        $content = <<<EOT
            {  
                "appname": "codetazer",
                "author": "tyronemalocon",
                "secret": "$secret",
                "key": "codetazerapp",
                "fe": "frontend",
                "be": "backend"
            }
            EOT;

        if (file_put_contents($fullpath, $content)) {
            echo "✔️ Secret has been generated\n\n";
            exit;
        } else {
            echo "❌ Error generating secret\n\n";
            exit;
        }
    } catch (Exception $e) {
        $a = 1;
    }
} else if ($route == "+test") {
    if ($filename == "") {
        echo "❌ Please provide a filename for the test script.\n";
        exit(1);
    }
    $phpFile = $filename;

    if (!is_dir("test/")) {
        if (!mkdir("test/", 0777, true)) {
            echo "Failed to create test directory";
            exit;
        }
    }
    $bname = ucfirst($phpFile);

    $phpContent = <<<EOT
    <?php
    use Classes\CtrTest as Test;
    require_once 'vendor/autoload.php';

    class Arg{
        public function __construct() {
            //
        }

        //create a function here...
        function main(){
            Test::write("Test1", function(){
                //Write test here
                
            });
        }

    }
    EOT;

    $phpFile = "test/" . $phpFile;

    if (\Classes\Ctrx::file_exists_strict($phpFile)) {
        echo "❌ File already exists. Please choose a different name.\n\n";
        exit(1);
    } else {
        if (file_put_contents($phpFile, $phpContent) !== false) {
            echo "✔️ Library file created successfully: $phpFile\n\n";
            exit(0);
        } else {
            echo "❌ Failed to create Library file.\n\n";
            exit(1);
        }
    }
} else if ($route == "+helper") {
    if ($filename == "") {
        echo "\n❌ Please provide a filename for the helper.\n\n";
        exit(1);
    }
    if (!is_dir("app/helper/")) {
        if (!mkdir("app/helper/", 0777, true)) {
            echo "\n❌ Failed to create helper directory\n\n";
            exit;
        }
    }
    $newname = $filename;
    $phpFile = "app/helper/" . $newname . ".php";
    $phpContent = <<<EOT
    <?php
    // Add $newname helper functions here


    EOT;
} else if ($route == "+middleware") {
    if ($filename == "") {
        echo "\n❌ Please provide a filename for the middleware.\n\n";
        exit(1);
    }
    if (!is_dir("app/middleware/")) {
        if (!mkdir("app/middleware/", 0777, true)) {
            echo "\nFailed to create middleware directory\n\n";
            exit;
        }
    }
    $newname = $filename;
    $phpFile = "app/middleware/" . $newname . ".php";

    $phpContent = <<<EOT
    <?php
    
    //Middleware: $newname



    EOT;

    if (\Classes\Ctrx::file_exists_strict($phpFile)) {
        echo "\n❌ File already exists. Please choose a different name.\n\n";
        exit(1);
    } else {
        if (file_put_contents($phpFile, $phpContent) !== false) {
            echo "\n✔️ Middleware file created successfully: $phpFile\n\n";
            exit(0);
        } else {
            echo "\n❌ Failed to create Middleware file.\n\n";
            exit(1);
        }
    }
} else if ($route == "author") {
    echo "\n";
    $tyronename = "CTRX by CodeYRO";
    echo "\033[1;33m$tyronename\033[0m\n";
    echo "Light, Fast, Easy and Full of features\n";
    echo "Made by Filipino brilliance\n\n";
    $tyroneEmzname = "Tyrone Limen Malocon 2025";
    echo "\033[32m$tyroneEmzname\033[0m\n";
    exit;
}else if($route == "generate:hash"){
    $hash = \Classes\hash::hash(\Classes\Random::string("10"));
    echo $hash;exit;
} else if ($route == "run:cron") {
    require_once 'vendor/autoload.php';
    include_once "app/php/core/partials/envloader.php";
    $dbname = env("database");
    if (!$dbname) {
        echo "❌ No Database found @ .env\n\n";
    }
    include_once "app/php/core/partials/be.php";
    include_once "app/php/core/partials/backend.php";
    date_default_timezone_set(env('time_zone'));
    $Past = \Classes\Ctrx::getPastDueCronJobs();
    foreach ($Past as $k => $v) {
        $api = $v['file_path'] ?? null;
        $id = $v['id'] ?? null;
        $pass = $v['cron_pass'] ?? null;

        if (! $api | ! $id | ! $pass) continue;

        $result = $result = \Classes\Ctrx::selfCurl("api/" . $api, ['apikey' => $pass]);
        if (isset($result['code']) && $result['code'] == success_code) {
            $res = \Classes\Ctrx::selfCurl("cron?runNow=true&runId=$id");
            echo $result;
        } else {
            echo $result;
        }
    }
} else if ($route == "download:table") {
    include "app/php/core/partials/envloader.php";
    $dbname = env("database");
    if (!$dbname) {
        echo "❌ No Database found @ .env\n\n";
        exit;
    }

    if ($filename == "") {
        echo "❌ Please input table name.\n\n";
        exit(1);
    }

    $table = $filename;

    include_once "app/php/core/partials/be.php";
    include "app/php/core/partials/backend.php";
    $pdo = pdo($dbname);

    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $pdo->query("SELECT * FROM `$table`");
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $json = [
        "table"   => $table,
        "columns" => $columns,
        "data"    => $data,
    ];

    $filename = $table . "_ctrx.json";

    if (\Classes\Ctrx::file_exists_strict($filename)) {
        if (!unlink($filename)) {
            echo "❌ Failed to delete existing file: {$filename}\n";
            exit(1);
        }
    }

    if (file_put_contents(
        $filename,
        json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    ) === false) {
        echo "❌ Failed to export table.\n";
        exit(1);
    }

    echo "✅ Exported to {$filename}\n";
} else if ($route == "db:import" || $route == "db:migrate") {
    include "app/php/core/partials/envloader.php";
    $dbname = env("database");
    if (! $dbname) {
        echo "❌ No Database found @ .env\n\n";
        exit;
    }

    $filename = "migration";

    if (! \Classes\Ctrx::file_exists_strict("app/config/" . $filename . ".php")) {
        echo "❌ Invalid migration name\n";
        exit;
    }

    include_once "app/php/core/partials/be.php";
    include "app/php/core/partials/backend.php";
    $pdo = pdo($dbname, true);
    if(isPostgresDriver()){
        $stmnt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = '$dbname'");
    }
    if(isMysqlDriver() || isMariaDBDriver()){
        $stmnt = $pdo->prepare("SHOW DATABASES LIKE '" . $dbname . "'");
    }
    $stmnt->execute();
    $rowcount = $stmnt->rowCount();
    if (! $rowcount) {
        $stmnt = $pdo->prepare("Create database `$dbname`;");
        $stmnt->execute();
        $rowcount = $stmnt->rowCount();
        echo "✔️ Database $dbname created\n\n";
    }

    include "app/php/core/classes/Migration.php";

    $jsonfile = "app/config/" . $filename . ".php";

    $jsonfile = str_ends_with($jsonfile, ".php") ? $jsonfile : $jsonfile . ".php";

    include $jsonfile;

    echo "Auto sync base table, please wait....";
    echo "\n";
    AddAllBaseTable($dbname);
    echo "-------\n";
    echo "✔️ Done\n";

    exit;
} elseif ($route == "dbload" || $route == "db:load") {
    include "app/php/core/partials/envloader.php";
    $dbname = env("database");
    if ($dbname == null || $dbname == "") {
        echo "❌ database not found @ .env file\n";
        exit;
    }
    include "app/php/core/partials/be.php";
    include "app/php/core/partials/backend.php";
    try {
        $pdo = pdo($dbname, true);
        $stmnt = $pdo->prepare("Create database $dbname;");
        $stmnt->execute();
        $rowcount = $stmnt->rowCount();
        echo "\n✔️ Database $dbname created\n\n";
        exit;
    } catch (PDOException $e) {
        echo "❌ " . $e->getMessage();
        exit;
    }
} else if ($route == "-" || $route == "@d" || $route == "@docker") {
    $newArr = [];
    if (! $arguments) {
        echo "No args found.!";
        exit;
    }
    foreach ($arguments as $k => $v) {
        if ($k == 0 || $k == 1) continue;
        $newArr[] = $v;
    }

    if (! $newArr) {
        echo "No commands found.!";
        exit;
    }

    $comm = implode(" ", $newArr);

    $res = exec("docker compose exec app php cli $comm", $output);
    foreach ($output as $kk => $vv) {
        if (! $vv || $vv == "" || $vv == null) echo "\n";
        echo $vv . "\n";
    }
    exit;
}else if($route == "stop:winnat"){
    $output = null;
    $res = @exec("net stop winnat", $output);
    echo $output;exit;
}else if($route == "start:winnat"){
    $output = null;
    $res = @exec("net start winnat", $output);
    echo $output;exit;
} else if ($route == "sync:tables" || $route == "db:sync") {
    include "app/php/core/partials/envloader.php";
    $dbname = env("database");
    if (! $dbname) {
        echo "❌ No Database found @ .env\n\n";
        exit;
    }

    include "app/php/core/partials/be.php";
    include "app/php/core/classes/Migration.php";

    echo "Auto sync base table, please wait....";
    echo "\n";
    AddAllBaseTable($dbname);
    echo "-------\n";
    echo "✔️ Done\n";
} else if ($route == "update:file") {
    echo "\n";
    if ($filename == "") {
        echo "❌ Please provide a file path.\n\n";
        exit(1);
    }

    $ret = \Classes\Ctrx::updateFile($filename);

    if (isset($ret['success']) && $ret['success'] == true) {
        echo "✅ " . $ret['message'] . "\n\n";
        exit;
    }
    $err = $ret['message'] ?? "Error";
    echo "❌ " . $err . "\n\n";
    exit;
}else if($route == "ctrx:version"){
    $localTag = \Classes\Ctrx::ctrx_version();
    echo "\n⭐ CTRX ".$localTag."\n\n";
}else if ($route == "ctrx:update") {
    echo "\n";
    $owner = 'YroDevGit';
    $repo  = 'ctrx';

    $localTag = \Classes\Ctrx::ctrx_version();

    if (empty($localTag)) {
        echo "❌ Could not determine local version.\n\n";
        exit(1);
    }

    include "app/php/core/system/updator.php";
    $remt = CtrxUpdater::getLatestAndPreviousTags("YroDevGit", "ctrx");

    if ($remt['latest'] === null) {
        die("Could not fetch tags for {$owner}/{$repo}.\n");
    }

    $remoteTag = $remt['latest'];

    if (empty($remoteTag)) {
        echo "❌ Could not determine the latest remote tag.\n\n";
        exit(1);
    }

    if ($remoteTag === $localTag) {
        echo "✅ Already on the latest version ({$localTag}). Nothing to do.\n\n";
        exit(0);
    }

    echo "🔄 Syncing {$localTag} → {$remoteTag} ...\n\n";
    $changedFiles = CtrxUpdater::getChangedFiles($owner, $repo, $localTag, $remoteTag);

    if (empty($changedFiles)) {
        echo "ℹ️  No file changes detected between {$localTag} and {$remoteTag}.\n\n";
        exit(0);
    }

    $summary = CtrxUpdater::summarizeByStatus($changedFiles);
    echo "Total files changed: " . count($changedFiles) . "\n";
    foreach ($summary as $status => $count) {
        echo sprintf("  %-10s %d\n", $status . ':', $count);
    }
    echo "\n";

    $failed = [];

    $bak = [
        "app/config/*",
        "app/picker/*",
        "views/code/src/style/*",
        "views/code/tyrax/config.js",
        "app/php/db/ctrx.db",
        "app/_controller/*",
        ".env",
        "favicon.ico",
        "composer.json",
        "app/php/db/*",
        "app/_routes/*",
        "views/fe_config.json"
    ];

    $isBak = function ($path) use ($bak) {
        foreach ($bak as $pattern) {
            if (str_ends_with($pattern, '/*')) {
                $prefix = substr($pattern, 0, -1);
                if (str_starts_with($path, $prefix)) {
                    return true;
                }
            } else {
                if ($path === $pattern) {
                    return true;
                }
            }
        }
        return false;
    };

    $detailed = ($filename === "--detailed");

    $total   = count($changedFiles);
    $current = 0;

    $renderBar = function (int $done, int $total, string $label = '') use (&$renderBar) {
        static $lastLen = 0;
        $width   = 30;
        $percent = $total > 0 ? (int) floor(($done / $total) * 100) : 100;
        $filled  = (int) floor(($percent / 100) * $width);
        $empty   = $width - $filled;

        $bar = "[" . str_repeat("█", $filled) . str_repeat("░", $empty) . "]";
        $line = sprintf("  %s %3d%%  %s", $bar, $percent, $label);

        $pad = max(0, $lastLen - strlen($line));
        $lastLen = strlen($line);

        echo "\r" . $line . str_repeat(" ", $pad);
        if (function_exists('flush')) {
            @flush();
        }
    };
    
    foreach ($changedFiles as $file) {
        $status   = $file['status']   ?? 'unknown';
        $filename = $file['filename'] ?? '';

        if ($filename === '') {
            $current++;
            continue;
        }

        $label = "";
        if ($detailed) {
            $label = $filename;
        } else {
            $label = match ($status) {
                'added'    => "adding",
                'modified' => "updating",
                'removed'  => "removing",
                'renamed'  => "renaming",
                default    => "applying",
            } . " files…";
        }

        if ($detailed) {
            if ($status === 'renamed' && !empty($file['previous_filename'])) {
                $old = $file['previous_filename'];
                if (!$isBak($old) && file_exists($old)) {
                    @unlink($old);
                    echo "➖ Removed (renamed from): {$old}\n";
                }
            }

            if ($status === 'removed') {
                if ($isBak($filename)) {
                    echo "ℹ️  Skipped (protected, not removed): {$filename}\n";
                    $current++;
                    continue;
                }
                if (file_exists($filename)) {
                    if (@unlink($filename)) {
                        echo "➖ Removed: {$filename}\n";
                    } else {
                        echo "❌ Failed to remove: {$filename}\n";
                        $failed[] = $filename;
                    }
                } else {
                    echo "ℹ️  Skipped (already absent): {$filename}\n";
                }
                $current++;
                continue;
            }

            if ($status === 'modified' && $isBak($filename)) {
                $ret = \Classes\Ctrx::updateFile($filename, "m");
                if (isset($ret['success']) && $ret['success'] === true) {
                    $dirname = dirname($filename);
                    $base = basename($filename);
                    if(! $dirname || $dirname == "."){
                        echo "📄 Copied (protected): $filename → ;$base\n";
                    }else{
                        echo "📄 Copied (protected): $filename → $dirname/;$base\n";
                    } 
                } else {
                    $err = $ret['message'] ?? "Error";
                    echo "❌ ;$filename: $err\n";
                    $failed[] = ";".$filename;
                }
                $current++;
                continue;
            }

            $ret = \Classes\Ctrx::updateFile($filename, "n");

            if (isset($ret['success']) && $ret['success'] === true) {
                $icon = match ($status) {
                    'added'   => "➕ Added",
                    'modified'=> "🔄 Updated",
                    'renamed' => "🔀 Renamed",
                    default   => "✔️  Applied",
                };
                echo "{$icon}: {$filename}\n";
            } else {
                $err = $ret['message'] ?? "Error";
                echo "❌ {$filename}: {$err}\n";
                $failed[] = $filename;
            }
        } else {
            if ($status === 'renamed' && !empty($file['previous_filename'])) {
                $old = $file['previous_filename'];
                if (!$isBak($old) && file_exists($old)) {
                    @unlink($old);
                }
            }

            if ($status === 'removed') {
                if ($isBak($filename)) {
                    $current++;
                    $renderBar($current, $total, $label);
                    continue;
                }
                if (file_exists($filename)) {
                    if (!@unlink($filename)) {
                        $failed[] = $filename;
                    }
                }
                $current++;
                $renderBar($current, $total, $label);
                continue;
            }

            if ($status === 'modified' && $isBak($filename)) {
                $ret = \Classes\Ctrx::updateFile($filename, "m");
                if (!isset($ret['success']) || $ret['success'] !== true) {
                    $failed[] = ";".$filename;
                }
                $current++;
                $renderBar($current, $total, $label);
                continue;
            }

            $ret = \Classes\Ctrx::updateFile($filename, "n");
            if (!isset($ret['success']) || $ret['success'] !== true) {
                $failed[] = $filename;
            }
        }

        $current++;
        if (!$detailed) {
            $renderBar($current, $total, $label);
        }
    }

    if (!$detailed) {
        echo "\n";
    }

    echo "\n";

    if($detailed){
        echo "Changes @: https://github.com/YroDevGit/ctrx/compare/$localTag...$remoteTag?diff=split&w#files_bucket\n\n";
    }

    if (empty($failed)) {
        \Classes\Ctrx::setCurrentVersion($remoteTag);

        echo "✅ Synced " . count($changedFiles) . " file(s) from {$localTag} → {$remoteTag}.\n\n";
        exit(0);
    }

    echo "⚠️  Completed with " . count($failed) . " failure(s):\n";
    foreach ($failed as $f) {
        echo "   - {$f}\n";
    }
    echo "\n";
    exit(1);
}else if ($route == "dl:testmemory" || $route == "dl:test:memory") {
    $targetDir = 'views/pages/test/';

    if (!is_dir($targetDir)) {
        if (!mkdir($targetDir, 0755, true)) {
            die("Failed to create directory: " . $targetDir);
        }
    }

    if (file_exists("views/pages/test/memory.php")) {
        echo "\n❌ File conflict with views/pages/test/memory.php\n\n";
        exit;
    }

    $files = [
        'memory.php' => 'https://raw.githubusercontent.com/YroDevGit/ctrx_lib/refs/heads/main/memory.php',
    ];

    $successCount = 0;
    $errors = [];

    include_once "app/php/core/partials/envloader.php";
    foreach ($files as $filename => $url) {
        $filePath = $targetDir . $filename;

        $fileContent = @file_get_contents($url);

        if ($fileContent === false) {
            $errors[] = "Failed to download: " . $filename;
            continue;
        }

        if (file_put_contents($filePath, $fileContent) === false) {
            $errors[] = "Failed to save: " . $filename;
            continue;
        }

        $successCount++;
    }

    echo "\nMemory Download Results\n";
    echo "\n✅ Successfully downloaded: " . $successCount . " out of " . count($files) . " files\n";

    if (!empty($errors)) {
        echo "Errors:";
        echo "\n";
        foreach ($errors as $error) {
            echo "" . htmlspecialchars($error) . "\n";
        }
    } else {
        $en = env("rootpath");
        echo "✅ Memory DB has been downloaded: $en/test/memory\n\n";
    }
    exit;
} else if ($route == "dl:bootstrap") {
    $targetDir = 'views/assets/_bootstrap/';

    if (!is_dir($targetDir)) {
        if (!mkdir($targetDir, 0755, true)) {
            die("Failed to create directory: " . $targetDir);
        }
    }

    $files = [
        'bootstrap.css' => 'https://raw.githubusercontent.com/YroDevGit/ctrx_lib/refs/heads/main/bootstrap.css',
        'bootstrap.js' => 'https://raw.githubusercontent.com/YroDevGit/ctrx_lib/refs/heads/main/bootstrap.js'
    ];

    $successCount = 0;
    $errors = [];

    foreach ($files as $filename => $url) {
        $filePath = $targetDir . $filename;

        $fileContent = @file_get_contents($url);

        if ($fileContent === false) {
            $errors[] = "Failed to download: " . $filename;
            continue;
        }

        if (file_put_contents($filePath, $fileContent) === false) {
            $errors[] = "Failed to save: " . $filename;
            continue;
        }

        $successCount++;
    }

    echo "\n\nBootstrap Download Results\n";
    echo "\n✅ Successfully downloaded: " . $successCount . " out of " . count($files) . " files\n";

    if (!empty($errors)) {
        echo "Errors:";
        echo "\n";
        foreach ($errors as $error) {
            echo "" . htmlspecialchars($error) . "\n";
        }
    } else {
        echo "✅ All files downloaded successfully to: views/assets_bootstrap/\n\n";
    }
    exit;
} else if ($route == "reset:memory" || $route == "reset:sqlite") {
    try {
        \Classes\SQLite::dropAllTables();
        echo "✅ Done";
    } catch (Throwable $e) {
        echo "❌ " . $e->getMessage();
    }
    exit;
} else if ($route == "reset:role" || $route == "reset:role_management") {
    try {
        \Classes\SQLite::dropTables("ctrx_roles", "ctrx_roles_access");
        echo "✅ Done";
    } catch (Throwable $e) {
        echo "❌ " . $e->getMessage();
    }
    exit;
} else if ($route == "grant:public" || $route == "make:public") {
    if (! $filename) {
        echo "❌ Please input page name/route";
        exit;
    }
    $filename = trim($filename, " /\\");
    include_once "app/php/core/partials/envloader.php";
    try {
        \Classes\SQLite::delete("ctrx_roles_access", "role_id = 1 and `route` = '$filename'");
        \Classes\SQLite::insert("ctrx_roles_access", ["role_id" => 1, "route" => $filename, "has_access" => 1]);
        echo "✅ Done";
    } catch (Throwable $e) {
        echo "❌ " . $e->getMessage();
    }
    exit;
} else if ($route == "reset:xrate" || $route == "reset:throttle") {
    $res = \Classes\Ctrx::remove_xrates();
    echo "\n✅ Done\n\n";
    exit;
} else if ($route == "db:timezone") {
    include_once "app/php/core/partials/backend.php";
    include_once "app/php/core/partials/envloader.php";
    if (! env("database")) {
        echo "❌ Database not set @env\n";
        exit;
    }
    $str = "SELECT CONCAT(IF(TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) >= 0, '+', '-'), DATE_FORMAT(SEC_TO_TIME(ABS(TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()))), '%H:%i')) AS timezone;";
    if ($filename == "--query") {
        echo $str;
        exit;
    }
    $result = \Classes\DB::query($str);
    echo json_encode($result);
    exit;
} else if ($route == "db:sync:timezone") {
    include_once "app/php/core/partials/backend.php";
    include_once "app/php/core/partials/envloader.php";
    if (! env("database")) {
        echo "❌ Database not set @env\n";
        exit;
    }
    date_default_timezone_set(env('time_zone'));
    $offset = date('P');
    $str = "SET GLOBAL time_zone = '$offset'";
    if ($filename == "--query") {
        echo $str;
        exit;
    }
    \Classes\DB::query($str);
    echo "✅ Success";
    exit;
} else if ($route == "db:set:timezone") {
    include_once "app/php/core/partials/backend.php";
    include_once "app/php/core/partials/envloader.php";
    if (! env("database")) {
        echo "❌ Database not set @env\n";
        exit;
    }
    if (! $filename) {
        echo "❌ timezone is required";
    }
    $offset = $filename;
    $str = "SET GLOBAL time_zone = '$offset'";
    \Classes\DB::query($str);

    echo "✅ Success";
    exit;
}else if($route == "php:shortcuts" || $route == "html:shortcuts"){
    echo "\nSnippets: Configure User Snippets";
    echo "\n\033[32mOpen: https://raw.githubusercontent.com/YroDevGit/ctrx_lib/refs/heads/main/vscode_setup/code_snippet/html.json\033[0m\n\n";
    exit;
} else if ($route == "+library") {
    if ($filename == "") {
        echo "\n❌ Please provide a filename for Library.\n\n";
        exit(1);
    }
    $phpFile = $filename;

    if (!is_dir("app/library/")) {
        if (!mkdir("app/library/", 0777, true)) {
            echo "\nFailed to create library directory\n\n";
            exit;
        }
    }
    $bname = ucfirst($phpFile);

    $phpContent = <<<EOT
    <?php
    namespace Classes;

    class $bname{
        public function __construct() {
            //
        }

        //create a function here...
        


    }
    EOT;

    $phpFile = "app/library/" . $phpFile . ".php";

    if (\Classes\Ctrx::file_exists_strict($phpFile)) {
        echo "\n❌ File already exists. Please choose a different name.\n\n";
        exit(1);
    } else {
        if (file_put_contents($phpFile, $phpContent) !== false) {
            echo "\n✔️ Library file created successfully: $phpFile\n\n";
            exit(0);
        } else {
            echo "\n❌ Failed to create Library file.\n\n";
            exit(1);
        }
    }
} else {
    echo "\n❌ Invalid command.\n\n";
    exit(1);
}