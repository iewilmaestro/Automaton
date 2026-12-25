<?php


$ui->addLog('Skript sudah tidak support', 'red');
exit;
const host = "https://readyfaucets.com/";
const refflink = "https://readyfaucets.com/?ref=0npcvhnt";
$ui->title = 'READYFAUCET';
$ui->info  = array_merge($ui->info, ['Register' => refflink]);
$ui->render();
// Global API key -> data/apikey.json
$xevilKey = Func::apiKey('xevil_Apikey');
$sctg = new Sctg($xevilKey, $ui);

cookie:
$dev_key = Func::save('dev_key');
$cookie = Func::save('cookie');
$user_agent = Func::save('user_agent');

$req = new Requests();
$req->useCookie = false;
$req->defaultHeaders = [
    "content-type: application/json",
    "Cookie: " . $cookie,
    "User-Agent: " . $user_agent,
];

function getRewards(){
    global $req;
	$url = host . "api/rewards?me=1";
    $res = $req->get($url)["body"];
    return json_decode($res, true);
}
function getBalance($coins, $coin, $scale){
    foreach($coins as $c){
        if($c['coin'] == $coin){
            return bcdiv((string) $c['units'], $scale, 8) . ' '.$coin;
        }
    }
}
function toUsd($units, $coin, $scale){
    return bcdiv((string) $units, $scale, 8) . ' '.$coin;
}
$ui->addLog('Mengambil halaman');
$r = getRewards();
if(!$r['_me'] || !$r['_me']['user']){
    $ui->addLog('Gagal mengambil data akun', 'red');
    Func::remove('cookie');
    goto cookie;
}
$balance = getBalance($r['coins'], $r['coin'], $r['scale']);
$earnedToday = toUsd($r['stats']['earnedToday'], 'USDT', ($r['scale']/10));

$ui->addStatistik('Username', $r['_me']['user']['username']);
$ui->addStatistik('Coins', $r['coin'], true);
$ui->addStatistik('Balance', $balance);
$ui->addStatistik('Energy', $r['energy']);
$ui->addStatistik('EarnToday', $earnedToday);
$ui->addStatistik('Status', "Mengambil halaman...");

$setSitekey = false;
$canSratch = true;
$cooldown = [
    "faucet" => 0,
    "scratch" => 0
];
$next = [
    "faucet" => 0,
    "scratch" => 0
];

$setAvisoYt = false;

while(true){
    $r = getRewards();

    $sitekey = $r['turnstile'];
    if($sitekey != "0x4AAAAAAF3clDJYurgOuHx8"){
        $ui->addLog('Captcha belum didukung', 'red');
        exit;
    }
    if($setSitekey == false){
        $sctg->sitekey = $sitekey;
        $sctg->pageurl = host;
        $setSitekey = true;
    }

    $telegram = $r['telegram'];
    if(!$telegram['linked']){
        $ui->addLog('Telegram belum terhubung', 'red');
        exit;
    }
    $locked = $r['_me']['locked'];
    if($locked){
        $ui->addLog('Akun terkunci', 'red');
        exit;
    }
    $maintenace = $r['maintenance'];
    if($maintenace){
        $ui->addStatistik('Status', "Sistem sedang dalam pemeliharaan");
        exit;
    }

    $balance = getBalance($r['coins'], $r['coin'], $r['scale']);
    $earnedToday = toUsd($r['stats']['earnedToday'], 'USDT', ($r['scale']/10));
    $ui->addStatistik('Balance', $balance);
    $ui->addStatistik('Energy', $r['energy']);
    $ui->addStatistik('EarnToday', $earnedToday);

    
    /**
     *  Claim Faucet
     */
    $claim = $r['claim'];
    if($claim["task"]["need"]){
        $ui->addLog('Mengambil Halam Claim','cyan');
        $ui->addStatistik('Status', "Claim Not ready",'yellow');
        $req->get(host . "faucet");
        $ui->cooldown(rand(3,5));
        $ui->addLog('Mengambil Halam Youtube','cyan');
        $req->get(host . "youtube");
        $ui->cooldown(2);
        $avs = json_decode($req->get(host . "api/aviso/identity")["body"], true);
        if($avs["on"]){
            $ui->addStatistik('Status', "Cek Youtube");
            if(!$setAvisoYt){
                $aviso = new AvisoYt(
                    $avs["endpoint"],
                    $avs["apiKey"],
                    $avs["hash"],
                    $avs["userId"],
                    $avs["sig"],
                    host,
                    $user_agent,
                    $ui
                );
                $setAvisoYt = true;
            }
            $a = $aviso->main();
            if(!$a){
                $ui->addStatistik('Status', "Youtube not available");
                readline("Press Enter to continue...");
            }
            $ui->addStatistik('Status', "Youtube success");
            continue;
        }else{
            $ui->addStatistik('Status', "Youtube not available");
            readline("Press Enter to continue...");
        }


    }elseif($claim['ready'] && $next['faucet'] <= time()){
        $ui->addLog('Mengambil Halam Claim', 'cyan');
        $ui->addStatistik('Status', "Claim ready");
        $req->get(host . "faucet");
        $ui->cooldown(2);

        $ui->addStatistik('Status', "Captcha solving...");
        $sctg->pageurl = host."faucet";
        $captcha = $sctg->getResult("turnstile");
        if(!$captcha){
            $ui->addLog('Captcha failed', 'red');
            continue;
        }
        $ui->addLog('Captcha solved', 'green');
        $payload = json_encode([
			"coin" => $r['coin'],
			"captcha" => $captcha,
			"dev" => $dev_key
		]);

        $post_claim = json_decode($req->post(host ."api/rewards/claim", $payload)["body"], true);
        if($post_claim['ok']){
            $ui->addStatistik('Status', "Claim successful");
            $balance = getBalance($post_claim['coins'], $post_claim['coin'], $post_claim['scale']);
            $amm = toUsd($post_claim['amount'], $post_claim['coin'], $post_claim['scale']);
            $ui->addStatistik('Balance', $balance);
            $ui->addStatistik('Energy', $post_claim['energy']);
            $ui->addLog('Claim ' . $amm, 'green');
            $cooldown['faucet'] = 5*60;
            $next['faucet'] = time() + $cooldown['faucet'];
        }else{
            print_r($post_claim);
            exit;
            $ui->addStatistik('Status', "Claim failed");
            $ui->addLog('Claim failed', 'red');
        }
    }else{
        $cd_claim = $claim['next']-time();
        $next['faucet'] = $claim['next'];
        $cooldown['faucet'] = $cd_claim;
        $ui->addStatistik('Status', "Claim Cooldown");
        $ui->addLog('Next claim in ' . date('i:s', $cd_claim), 'yellow');
    }

    /**
     * Scratch
     */
    if($canSratch == true && $next['scratch'] <= time()){
        $ui->addLog('Mengambil Halaman Scratch', 'cyan');
        $req->get(host ."scratch");
        $ui->cooldown(2);
        $sratch = json_decode($req->get(host ."api/scratch")["body"], true);
        $banned = $sratch['banned'];
        if($banned){
            $ui->addLog('Akun dibanned', 'red');
            exit;
        }
        if($sratch['open'] && $sratch['show'] && $sratch['next'] == 0){
            $ui->addStatistik('Status', "Scratch ready");
            $ui->cooldown(rand(12, 15));

            $ui->addStatistik('Status', "Captcha solving...");
            $captcha = $sctg->getResult("turnstile");
            if(!$captcha){
                $ui->addLog('Captcha failed', 'red');
                continue;
            }
            $ui->addLog('Captcha solved', 'green');
            $post_scratch = json_decode($req->post(host ."api/rewards/scratch", json_encode([
                "captcha" => $captcha,
                "dev" => $dev_key
            ]))["body"], true);

            if($post_scratch["ok"]){
                $amm = toUsd($post_scratch['amount'], $r['coin'], $r['scale']);
                $ui->addLog('Scratch ' . $amm, 'green');
            }else{
                print_r($post_scratch);
                exit;
            }
            $cooldown['scratch'] = 900;
            $next['scratch'] = time()+900;
        }elseif($sratch['next'] > 0){
            $cd_scratch = $sratch['next'];
            $cooldown['scratch'] = $cd_scratch;
            $next['scratch'] = time()+$cd_scratch;
            $ui->addStatistik('Status', "Scratch Cooldown");
            $ui->addLog('Next scratch in ' . date('i:s', $cd_scratch), 'yellow');
        }else{
            $ui->addLog('Scratch not available', 'yellow');
            $canSratch = false;
        }
    }
    $ui->cooldown(min($cooldown));
}