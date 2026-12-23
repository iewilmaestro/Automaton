<?php

final class Requests
{
    public string $cookieJar;
    public bool $useCookie = true;
    public bool $autoReferer = true;
    public bool $onlyHtmlReferer = true;
    public int $timeout = 30;
    public int $connectTimeout = 30;
    public int $retryDelay = 2;
    public ?string $proxy = null;

    /** @var string[] Default headers (format "Key: Value") */
    public array $defaultHeaders = [];

    private ?string $lastUrl = null;
    private ?string $lastHeaders = null;
    private ?string $lastBody = null;
    private int $lastStatus = 0;

    public function __construct(string $cookieJar = '', ?string $proxy = null, array $defaultHeaders = [])
    {
        if($cookieJar) {
            $this->cookieJar = $cookieJar;
            $this->proxy = $proxy;
            $this->defaultHeaders = $defaultHeaders;

            $dir = dirname($cookieJar);
            if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
        }
        
    }

    /**
     * Kompatibel dengan pola lama: curl($url, $headers, $postData, $cookie, $skip)
     * Return: [headerString, bodyString] atau null jika $skip = true
     *
     * @param string[]|int $headers
     * @param array<string, mixed>|string|int $postData
     */
    public function curl(
        string $url,
        array|int $headers = 0,
        array|string|int $postData = 0,
        bool|int $cookie = true,
        bool|int $skip = false
    ): ?array {
        $normalizedHeaders = is_array($headers) ? $headers : [];
        $body = ($postData === 0 || $postData === '' || $postData === false) ? null : $postData;
        $method = $body !== null ? 'POST' : 'GET';

        $res = $this->request($method, $url, $body, $normalizedHeaders, null, (bool) $cookie, (bool) $skip);
        if ($skip) {
            return null;
        }

        return [$res['headers'], $res['body']];
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @param string[]|array<string, string> $headers
     * @return array{
     *   ok: bool,
     *   status: int,
     *   url: string,
     *   headers: string,
     *   body: string,
     *   errno: int,
     *   error: string
     * }
     */
    public function request(
        string $method,
        string $url,
        mixed $body = null,
        array $headers = [],
        ?string $referer = null,
        ?bool $useCookie = null,
        bool $skip = false
    ): array {
        $method = strtoupper($method);
        $cookieEnabled = $useCookie ?? $this->useCookie;

        while (true) {
            $ch = curl_init($url);

            $headerLines = $this->buildHeaders($headers, $referer, $method);

            $opts = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_HEADER         => true,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_ENCODING       => '',
            ];

            if ($headerLines !== []) {
                $opts[CURLOPT_HTTPHEADER] = $headerLines;
            }

            if ($cookieEnabled) {
                $opts[CURLOPT_COOKIEJAR]  = $this->cookieJar;
                $opts[CURLOPT_COOKIEFILE] = $this->cookieJar;
            }

            if ($this->proxy !== null && trim($this->proxy) !== '') {
                $opts[CURLOPT_PROXY] = trim($this->proxy);
            }

            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
                if ($body !== null) {
                    $opts[CURLOPT_POSTFIELDS] = is_array($body)
                        ? http_build_query($body)
                        : (string) $body;
                }
            } elseif ($method !== 'GET') {
                $opts[CURLOPT_CUSTOMREQUEST] = $method;
                if ($body !== null) {
                    $opts[CURLOPT_POSTFIELDS] = is_array($body)
                        ? http_build_query($body)
                        : (string) $body;
                }
            }

            curl_setopt_array($ch, $opts);

            $raw = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $effUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

            if ($skip) {
                return [
                    'ok'      => $errno === 0,
                    'status'  => $status,
                    'url'     => $effUrl !== '' ? $effUrl : $url,
                    'headers' => '',
                    'body'    => '',
                    'errno'   => $errno,
                    'error'   => $error,
                ];
            }

            if ($errno !== 0 || !is_string($raw) || $raw === '') {
                if (function_exists('uiLogRetry')) {
                    // opsional hook
                }
                fwrite(STDOUT, "Check your Connection! ({$error})\n");
                sleep($this->retryDelay);
                continue;
            }

            // Jika ada redirect (301/302/303/307/308), ambil blok header terakhir
            $rawHeaders = substr($raw, 0, $headerSize);
            $rawBody = substr($raw, $headerSize);

            if ($rawBody === '') {
                fwrite(STDOUT, "Empty response body, retrying...\n");
                sleep($this->retryDelay);
                continue;
            }

            $finalHeaders = $this->extractLastHeaderBlock($rawHeaders);

            $this->lastHeaders = $finalHeaders;
            $this->lastBody    = $rawBody;
            $this->lastStatus  = $status;

            if ($method === 'GET' && $effUrl !== '') {
                $isHtml = stripos($contentType, 'text/html') !== false;
                if (!$this->onlyHtmlReferer || $isHtml) {
                    $this->lastUrl = $effUrl;
                }
            }

            return [
                'ok'      => $status >= 200 && $status < 400,
                'status'  => $status,
                'url'     => $effUrl !== '' ? $effUrl : $url,
                'headers' => $finalHeaders,
                'body'    => $rawBody,
                'errno'   => 0,
                'error'   => '',
            ];
        }
    }

    /** @param string[]|array<string, string> $headers */
    public function get(string $url, array $headers = [], ?string $referer = null): array
    {
        return $this->request('GET', $url, null, $headers, $referer);
    }

    /**
     * @param array<string, mixed>|string $body
     * @param string[]|array<string, string> $headers
     */
    public function post(string $url, mixed $body = [], array $headers = [], ?string $referer = null): array
    {
        return $this->request('POST', $url, $body, $headers, $referer);
    }

    public function setReferer(?string $url): void
    {
        $this->lastUrl = $url;
    }

    public function getReferer(): ?string
    {
        return $this->lastUrl;
    }

    public function resetSession(bool $clearCookieJar = false): void
    {
        $this->lastUrl = null;
        $this->lastHeaders = null;
        $this->lastBody = null;
        $this->lastStatus = 0;

        if ($clearCookieJar && is_file($this->cookieJar)) {
            @unlink($this->cookieJar);
        }
    }

    public function lastHeaders(): ?string
    {
        return $this->lastHeaders;
    }

    public function lastBody(): ?string
    {
        return $this->lastBody;
    }

    public function lastStatus(): int
    {
        return $this->lastStatus;
    }

    /**
     * @param string[]|array<string, string> $headers
     * @return string[]
     */
    private function buildHeaders(array $headers, ?string $referer, string $method): array
    {
        $lines = [];
        $hasReferer = false;

        $push = function (mixed $key, mixed $val) use (&$lines, &$hasReferer): void {
            $line = is_int($key) ? (string) $val : ($key . ': ' . $val);
            $lower = strtolower($line);
            if (str_starts_with($lower, 'referer:')) {
                $hasReferer = true;
            }
            $lines[] = $line;
        };

        foreach ($this->defaultHeaders as $k => $v) {
            $push($k, $v);
        }

        foreach ($headers as $k => $v) {
            $push($k, $v);
        }

        if (!$hasReferer) {
            $effectiveReferer = $referer ?? ($this->autoReferer ? $this->lastUrl : null);
            if ($effectiveReferer !== null && $effectiveReferer !== '') {
                $lines[] = 'Referer: ' . $effectiveReferer;
            }
        }

        // Hindari header Expect: 100-continue pada POST kecil biar tidak bikin delay
        if ($method === 'POST') {
            $hasExpect = false;
            foreach ($lines as $l) {
                if (stripos($l, 'expect:') === 0) {
                    $hasExpect = true;
                    break;
                }
            }
            if (!$hasExpect) {
                $lines[] = 'Expect:';
            }
        }

        return $lines;
    }

    private function extractLastHeaderBlock(string $rawHeaders): string
    {
        $parts = preg_split("/\r?\n\r?\n/", trim($rawHeaders));
        if (!is_array($parts) || $parts === []) {
            return $rawHeaders;
        }

        return (string) end($parts);
    }
}