<?php

(PHP_OS == "Linux") ? system('clear') : pclose(popen('cls','w'));
$raw = @file_get_contents("https://ipinfo.io/json");
$ipinfo = $raw ? json_decode($raw, true) : null;
$tz = $ipinfo["timezone"] ?? null;

if ($tz) {
    date_default_timezone_set($tz);
} else {
    date_default_timezone_set("UTC");
}

$srcDir  = __DIR__ . '/src';
$botsDir = __DIR__ . '/bots';
$dataDir = __DIR__ . '/data';

$classMap = [];
if (is_dir($srcDir)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $item) {
        if (!$item->isFile() || strtolower($item->getExtension()) !== 'php') {
            continue;
        }
        $baseName = $item->getBasename('.php');
        if (str_starts_with($baseName, '_')) {
            continue;
        }

        $key = strtolower($baseName);
        if (isset($classMap[$key])) {
            fwrite(STDERR, "[WARN] Duplikat class '{$baseName}': {$classMap[$key]} vs {$item->getPathname()}\n");
            continue;
        }

        $classMap[$key] = $item->getPathname();
    }
}

spl_autoload_register(function (string $class) use (&$classMap): void {
    $key = strtolower(ltrim($class, '\\'));
    if (isset($classMap[$key]) && is_file($classMap[$key])) {
        require_once $classMap[$key];
    }
});

if (!is_dir($dataDir)) {
    mkdir($dataDir, 0777, true);
}

$files = is_dir($botsDir) ? scandir($botsDir) : [];
$botFiles = array_values(array_filter(
    $files ?: [],
    fn(string $f): bool => !str_starts_with($f, '_')
        && str_ends_with(strtolower($f), '.php')
        && is_file($botsDir . '/' . $f)
));
sort($botFiles, SORT_NATURAL | SORT_FLAG_CASE);

$bots = [];
foreach ($botFiles as $i => $file) {
    $slug = pathinfo($file, PATHINFO_FILENAME);
    $key  = (string) ($i + 1);
    $botDataDir = $dataDir . '/' . $slug;

    $bots[$key] = [
        'name'       => str_replace(['_', '-'], ' ', ucfirst($slug)),
        'slug'       => $slug,
        'script'     => $botsDir . '/' . $file,
        'data_dir'   => $botDataDir,
        'config'     => $botDataDir . '/config.json',
        'cookie_jar' => $botDataDir . '/cookie.txt',
    ];
}

$ui = new UI(['Total Bot'], autoRender: true);
$ui->title = 'AUTOMATON';
$ui->addStatistik('Total Bot', count($bots), false, 'cyan', false);

if ($bots === []) {
    $ui->setMenu([], false);
    $ui->addLog('Folder bots/ kosong (taruh file *.php di sana)', 'yellow');
    exit(1);
}

$ui->setMenu(array_map(fn(array $b): string => $b['name'], $bots));
$ui->shoCtrl = true;

$choice = readline("Pilih nomor bot (0 keluar) : ");
if ($choice === '0') {
    exit(0);
}
if (!isset($bots[$choice])) {
    $ui->setMenu([], false);
    $ui->addLog("Pilihan '{$choice}' tidak valid", 'red');
    exit(1);
}

$selected = $bots[$choice];

if (!is_dir($selected['data_dir'])) {
    mkdir($selected['data_dir'], 0777, true);
}

Func::$globalDir  = $dataDir;
Func::$configFile = $selected['config'];

Cloudflare::$Tempfile = $selected['data_dir'] . '/cf.py';

$cookieJar = $selected['cookie_jar'];
$botData   = $selected;

$ui->setMenu([], false);
$ui->addStatistik('Bot', $selected['name'], false, 'green', false);
$ui->addLog("Menjalankan {$selected['name']}", 'green');
$ui->removeStatistik('Total Bot', false);
require $selected['script'];