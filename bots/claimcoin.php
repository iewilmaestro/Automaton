<?php

const host = "https://claimcoin.in/";
const refflink = "https://claimcoin.in/?r=122667";
$ui->title = 'CLAIMCOIN';
$ui->info  = array_merge($ui->info, ['Register' => refflink]);
$ui->render();
// Global API key -> data/apikey.json
$xevilKey = Func::apiKey('xevil_Apikey');
$sctg = new Sctg($xevilKey);
$scraper = new HtmlScrapt();

cookie:
$cookie = Func::save('cookie');
$user_agent = Func::save('user_agent');

$req = new Requests($cookieJar);
$req->defaultHeaders = [
    "accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/jxl,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7",
    "accept-language: en-US,en;q=0.9",
    "Cookie: " . $cookie,
    "User-Agent: " . $user_agent,
];

function dashboard(){
    global $req;
	$data = [];
	$url = host."dashboard";
	$res = $req->get($url)["body"];
	$data['username'] = explode('</strong>', explode('<strong>', explode('<div class="cc-welcome-user-info">', $res)[1])[1])[0];
	$data['balance'] = explode('</h3>', explode('<h3>', explode('<span class="cc-stat-title">Available Balance</span>', $res)[1])[1])[0];
	return $data;
}

function solper($data_fct){
    global $req, $sctg;
    $selectedTokens = [];

    $data = "csrf_token_name=" . $data_fct["csrf_token_name"];
    $captcha = json_decode($req->post(host."faucet/captcha", $data)["body"],1);
    $label = $captcha['label'];
	if (str_contains((string) ($label ?? ""), "bees")) {
		return;
	}
    $token = $captcha["tokens"];
    $main_photo = explode('data:image/png;base64,', $captcha["img"])[1];
    $task = $captcha["label"];
    $x = $sctg->getResult("claimcoin", $main_photo, $task);
    if(!$x){
		return;
	}
    $c = explode(",", $x);
	foreach($c as $d){
		$idx = (int) trim($d) - 1;
		if ($idx >= 0 && isset($token[$idx])) {
			$selectedTokens[] = $token[$idx];
		}
	}
	$data_fct["csrf_token_name"] = $captcha["csrf_hash"];
	$data_fct["captcha_sel"] = $selectedTokens;
	$data_fct["captcha_id"] = $captcha["id"];
	
	$rawQuery  = http_build_query($data_fct);
	$payload = preg_replace('/%5B\d+%5D/', '%5B%5D', $rawQuery);
	
	return [
		"main_photo" => explode('data:image/png;base64,', $captcha["img"])[1],
		"task" => $captcha["label"],
		"result" => $x,
		"payload" => $payload
	];
}

$ui->addLog('Mengambil halaman');
$r = dashboard();
if(!$r['username'] || !$r['balance']){
    $ui->addLog('Gagal mengambil data akun', 'red');
    Func::remove('cookie');
    goto cookie;
}
$ui->addStatistik('Username', $r['username']);
$ui->addStatistik('Balance', $r['balance']);

$sctg_balance = $sctg->getBalance();
if($sctg_balance['ok']){
    $ui->addStatistik('Apikey',$sctg_balance['balance']);
}else{
    $ui->addStatistik('Apikey',$sctg_balance['status'],false, 'red');
}

while(true){
    $res = $req->get(host."faucet");
    if($res["status"] !== 200){
        $ui->addStatistik('Status', "Mengambil halaman...");
        $ui->addLog('Gagal mengambil halaman klaim', 'red');
        $ui->cooldown(10);
        continue;
    }
    if(str_contains($res["body"], "Daily limit reached")){ 
        $ui->addLog('Daily limit reached', 'red');
        exit;
    }
    $scrap = $scraper->Result($res["body"]);
    if(!$scrap['input']){
        $ui->addLog('Gagal mengambil data klaim', 'red');
        $ui->cooldown(10);
        continue;
    }
    $data = [];
    $data = $scrap['input'];
    $checkCaptcha = explode('<div class="vturn" id="capstart"', $res["body"]);
    if($checkCaptcha && isset($checkCaptcha[1])){
        $ui->addLog('Captcha detected', 'yellow');
        if($data["csrf_token_name"]){
            $s = solper($data);
            if(!$s){
                $ui->addLog('Captcha failed', 'red');
                continue;
            }
            $ui->addLog('Captcha solved', 'green');
            $data = [];
            $data = $s["payload"];
        }else{
            $ui->addLog('unknown CSRF', 'red');
            continue;
        }
    }else{
        $data = http_build_query($data);
    }

    $ui->addStatistik('Status', "Mengirim klaim...");
    $res = $req->post(host."faucet/verify", $data)["body"];
    $ss = explode("'", explode("Swal.fire('Good job!', '", $res)[1])[0];
    if($ss){
        $ui->addLog($ss, 'green');
        $ui->addStatistik('Status', "Klaim berhasil");
        $r = dashboard();
        if($r['balance']){
            $ui->addStatistik('Balance', $r['balance']);
            $ui->addStatistik('Apikey', $sctg->getbalance['balance']);
        }
    }else{
        $ui->addLog('Klaim gagal', 'red');
        $ui->addStatistik('Status', "Klaim gagal");
    }
    $ui->cooldown(rand(10,13));
}