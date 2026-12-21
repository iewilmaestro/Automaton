<?php
$ui->title = 'CLAIMCOIN';
$ui->render();

// Global API key -> data/apikey.json
$xevilKey = Func::apiKey('xevil_Apikey');

// Data khusus bot -> data/readyfaucets/config.json
$username = Func::save('username');
$password = Func::save('password');

// Cookie jar cURL -> data/readyfaucets/cookie.txt
// CURLOPT_COOKIEJAR => $cookieJar, CURLOPT_COOKIEFILE => $cookieJar


$ui->addStatistik('UID', $data['_me']['user']['username'] ?? '-'); // otomatis hijau
$ui->addStatistik('Coin', $data['coin'] ?? '-', true);             // 1 baris dengan UID, hijau
$ui->addStatistik('Faucet', '1/6 (Task: 3)');

$ui->addLog('Mengambil halaman');

// Status otomatis muncul & hitung mundur di tempat
$ui->cooldown(5);
// atau: $ui->timer(5);