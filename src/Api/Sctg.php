<?php

class Sctg {
	
	public $apikey;
	public $getbalance;
	public $sitekey;
	public $pageurl;
	
	public $url;
	
	public string $provider = 'xevil';
	public int $maxWait = 300;
	public int $pollInterval = 20;
	public ?object $ui = null;

	function __construct($apikey, $ui = 0)
	{
		$this->url = "https://sctg.xyz/";
		$this->apikey = $apikey."|SOFTID1204538927";
		$this->provider = "xevil";
		$this->maxWait = 300; // 5 mnit
		$this->pollInterval = 20; 
		$this->getbalance = $this->getbalance();
		if($ui){
			$this->ui = $ui;
		}
	}
	// private function
	private function cek(array $fields)
	{
		foreach ($fields as $name => $value) {
			if (empty($value)) {
				$error[] = '$api->'.$name.' belum diset.';
			}
		}
		if(isset($error[0])){
			foreach($error as $e){
				print $e.PHP_EOL;
			}
			exit;
		}
		return false;
	}
	private function wait($seconds, $text = "Processing")
	{
		$spin = ['⠋','⠙','⠹','⠸','⠼','⠴','⠦','⠧','⠇','⠏'];
		$delay = 100000; // 0.1 detik
		$total = ($seconds * 1000000) / $delay;
		for ($i = 0; $i < $total; $i++) {
			echo "\r{$spin[$i % count($spin)]} {$text}";
			usleep($delay);
		}
		echo "\r                         \r";
	}
	private function request($url, $post = null)
	{
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		if($post){
			$postData = http_build_query($post);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
			curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
		}
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

		$response = curl_exec($ch);
		if (curl_errno($ch)) {
			echo "Error: " . curl_error($ch) . "\n";
			curl_close($ch);
		}
		curl_close($ch);
		return $response;
	}
	private function in_api($data)
	{
		$data['key'] = $this->apikey;
		$data['json'] = true;
		$res = $this->request($this->url.'in.php', $data);
		if (is_array($res)) {
			return $res;
		}
		$json = json_decode($res, true);
		if (is_array($json)) {
			return $json;
		}
		return [
			'status' => 0,
			'request' => $res
		];
	}
	private function res_api($api_id){
		$params = "?key=".$this->apikey."&action=get&id=".$api_id."&json=1";
		$res = $this->request($this->url."res.php".$params);
		if (is_array($res)) {
			return $res;
		}
		$json = json_decode($res, true);
		if (is_array($json)) {
			return $json;
		}
		return [
			'status' => 0,
			'request' => $res
		];
	}
	private function finalResult($data)
	{
		$get_in = $this->in_api($data);
		if (!$get_in['status']) {
			$msg = $get_in['request'] ?? '';
			if ($msg) {
				print $msg . PHP_EOL;
			} else {
				print "in_api @{$this->provider} something wrong." . PHP_EOL;
			}
			return;
		}
		$startTime = time();
		while ((time() - $startTime) < $this->maxWait) {
			
			$get_res = $this->res_api($get_in['request']);
			if (!is_array($get_res)) { // ntah butuh apa gak
				print $data['method'] . " @{$this->provider} Invalid response." . PHP_EOL;
				return;
			}
			$request = $get_res['request'] ?? '';
			if ($request === "CAPCHA_NOT_READY") {
				if($this->ui){
					$this->ui->cooldown($this->pollInterval, "wait {$data['method']}");
				}else{
					$this->wait($this->pollInterval, "wait {$data['method']}");
				}
				continue;
			}
			if (!empty($get_res['status'])) {
				$this->getbalance = $this->getbalance();
				return $request;
			}
			print $data['method'] . " @{$this->provider} Error." . PHP_EOL;
			return;
		}
		print $data['method'] . " @{$this->provider} Timeout." . PHP_EOL;
		return;
	}
	
	
	public function getResult(string $method, ...$args)
    {
		
        if (!method_exists($this, $method)) {
            print "Method '{$method}' tidak tersedia di " . get_class($this) . PHP_EOL;
			exit;
        }
		
		$reflection = new ReflectionMethod($this, $method);
		if (count($args) < $reflection->getNumberOfRequiredParameters()) {
			print "Method {$method} membutuhkan {$reflection->getNumberOfRequiredParameters()} parameter." . PHP_EOL;
			exit;
		}
		
        return $this->$method(...$args);
    }
	
	public function getbalance()
	{
		$res = file_get_contents($this->url."res.php?action=userinfo&key=".$this->apikey);
		$data = json_decode(trim($res), true);
		if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
			return [
				'ok'	=> true,
				'balance' => $data['balance'] ?? null
			];
		}else{
			return [
				'ok'	=> false,
				'status' => $res ?? null,
			];
		}
	}
	
	public function turnstile(){
		$this->cek([
			'sitekey' => $this->sitekey,
			'pageurl' => $this->pageurl,
		]);
		$data = [
			"method" => "turnstile",
			"sitekey" => $this->sitekey,
			"pageurl" => $this->pageurl
		];
		return $this->finalResult($data);
	}
	
	public function antibot($html){
		$this->cek([
			'data' => $html
		]);
		$main = explode('"',explode('data:image/png;base64,',explode('Bot links',$html)[1])[1])[0];
		if(!$main){
			$main = explode('"',explode('data:image/png;base64,',explode('Click the buttons in the following order',$html)[1])[1])[0];
			if(!$main)return 0;
		}
		$data['method'] = 'antibot';
		$data['main'] = $main;
		$src = explode('rel=\"',$html);
		foreach($src as $x => $sour){
			if($x == 0)continue;
			$no = explode('\"',$sour)[0];
			$img = explode('\"',explode('data:image/png;base64,',$sour)[1])[0];
			$data[$no] = $img;
		}
		$res = $this->finalResult($data);
		if($res)return "+".str_replace(",","+",$res);
	}
	public function teaserfast($main, $small){
		$data = [
			"method" => "teaserfast",
			"main_photo" => $main,
			"task" => $small
		];
		return $this->finalResult($data);
	}
	public function teaserfastNumb($img){
		$data = [
			"method" => "tfnumb",
			"body" => $img
		];
		return $this->finalResult($data);
	}
	public function recaptchaV3(){
		$this->cek([
			'sitekey' => $this->sitekey,
			'pageurl' => $this->pageurl,
		]);
		$data = [
			"method" => "userrecaptcha",
			"sitekey" => $this->sitekey,
			"pageurl" => $this->pageurl,
			"version" => "v3"
		];
		return $this->finalResult($data);
	}
	
	public function claimcoin($main_photo, $task){
		$data = [
			"method" => "teaserfast",
			"main_photo" => $main_photo,
			"task" => $task
		];
		return $this->finalResult($data);
	}
}