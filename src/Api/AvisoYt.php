<?php

class AvisoYt {

    private $userAgent = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36";

    public $endpoint, $apikey, $hash, $userId, $sig, $host, $ui;

    function __construct(
        $endpoint,
        $apikey,
        $hash,
        $userId,
        $sig,
        $host,
        $userAgent,
        $ui = null
    ){
        $this->endpoint = $endpoint;
        $this->apikey = $apikey;
        $this->hash = $hash;
        $this->userId = $userId;
        $this->sig = $sig;
        $this->host = $host;
        $this->userAgent = $userAgent;
        $this->platform = "Win32";
        $this->headers = [
            "accept: */*",
            "accept-language: en",
            "content-type: application/json",
            "user-agent: " . $this->userAgent
        ];
        if($ui){
            $this->ui = $ui;
        }
        
    }

    private function buildHeaders($mode = "source", $watch_host = null, $atempt_token = null){
        $headers = $this->headers;

        if($mode == "watch"){
            $headers[] = "origin: " . $watch_host;
            $headers[] = "referer: " . $watch_host;
            $headers[] = "x-attempt-token: " . $atempt_token;
        }else{
            $headers[] = "origin: " . $this->host;
            $headers[] = "referer: " . $this->host;
            $headers[] = "x-api-key: " . $this->apikey;
        }
        return $headers;
    }

    private function request($url, $headers, $data = null)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'Curl error: ' . curl_error($ch) . PHP_EOL;
            return false;
        }
        curl_close($ch);
        return $response;
    }

    /**
     * Source Page Aviso Yt
     */
    private function config(){
        $url = $this->endpoint . "/widget/config?X-API-Key=" . $this->apikey;
        $headers = $this->buildHeaders();
        return $this->request($url, $headers);
    }
    private function getCounters(){
        $url = $this->endpoint . "/youtube/tasks/counters?hash=" . $this->hash ."&platform=" . $this->platform;
        $headers = $this->buildHeaders();
        return json_decode($this->request($url, $headers),1);
    }
    private function getAvailable(){
        $url = $this->endpoint . "/youtube/tasks/available?hash=" . $this->hash ."&platform=" . $this->platform;
        $headers = $this->buildHeaders();
        return json_decode($this->request($url, $headers),1);
    }
    private function startTask($taskId){
        $url = $this->endpoint . "/youtube/tasks/start";
        $headers = $this->buildHeaders();
        $data = json_encode([
            "hash" => $this->hash,
            "platform" => $this->platform,
            "taskId" => $taskId,
            "type" => "ads",
            "userId" => $this->userId,
            "userSig" => $this->sig
        ]);
        return json_decode($this->request($url, $headers, $data),1);
    }

    /**
     * Content AvisoYt
     */
    private function getStatus($atemp_id, $duration, $watch_host ,$atemp_token){
        $url = $this->endpoint . "/youtube/tasks/timer-status";
        $headers = $this->buildHeaders("watch", $watch_host, $atemp_token);
        $data = json_encode([
            "attemptId" => $atemp_id,
            "action" => "complete",
            "watchedTime" => $duration
        ]);
        return json_decode($this->request($url, $headers, $data),1);
    }
    private function getComplete($atemp_id, $watch_host ,$atemp_token){
        $url = $this->endpoint . "/youtube/tasks/complete";
        $headers = $this->buildHeaders("watch", $watch_host, $atemp_token);
        $data = json_encode([
            "attemptId" => $atemp_id
        ]);
        return json_decode($this->request($url, $headers, $data),1);
    }

    /**
     * Utils
     */

    private function _log($msg)
    {
        if($this->ui){
            $this->ui->addLog($msg);
        }else{
            print $msg.PHP_EOL;
        }
    }

    private function cooldown($second)
    {
        if ($this->ui) {
            $this->ui->cooldown($second);
        }else{
            sleep($second);
        }
    }

    public function main()
    {
        $this->_log("Fetching configuration AvisoYt...");

        $this->config();

        $this->cooldown(2);

        $counters = $this->getCounters();
        if($counters["counters"] && $counters["counters"]["ads"] && $counters["counters"]["ads"] > 0){
            $this->_log("Ads: " . $counters["counters"]["ads"]);
        }else{
            return;
        }

        $available = $this->getAvailable();
        if($available["ads"] && count($available["ads"]) > 0){
            $this->_log("Ads Available");
        }else{
            return;
        }

        foreach($available["ads"] as $ad){
            $id = $ad["id"];
            $duration = $ad["duration"];
            $start = $this->startTask($id);
            $host_watch = parse_url($start["url"])['host'];
            $attemptId = $start["attemptId"];
            $atemp_token = explode("token=", $start["url"])[1];

            $this->cooldown(rand(2,3));

            $status = $this->getStatus($attemptId, $duration, $host_watch, $atemp_token);
            if($status["status"] == "good" && $status["verified"]){
                $complete = $this->getComplete($attemptId, $host_watch ,$atemp_token);
                if($complete['earned']){
                    $this->_log("#".$complete['attemptId'].' '.$complete['earned']);
                    return true;
                }else{
                    return;
                }
            }
            return;
        }
    }
}



?>