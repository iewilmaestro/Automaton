<?php

$srcDir  = __DIR__ . '/src';
$botsDir = __DIR__ . '/bots';
$dataDir = __DIR__ . '/data';

spl_autoload_register(function (string $class) use ($srcDir): void {
    $relative = str_replace('\\', '/', $class);
    $file = $srcDir . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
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

$cookieJar = $selected['cookie_jar'];
$botData   = $selected;

$ui->setMenu([], false);
$ui->addStatistik('Bot', $selected['name'], false, 'green', false);
$ui->addLog("Menjalankan {$selected['name']}", 'green');
$ui->removeStatistik('Total Bot', false);
require $selected['script'];