<?php

class Cloudflare
{
    private const PYTHON_B64 = 'GANTI_DENGAN_BASE64_FULL_EXEC_PY';
    public static string $Tempfile = 'cf.py';

    public static function resolve(string $hostOrUrl, string $pythonBin = 'python'): bool
    {
        $decoded = base64_decode(self::PYTHON_B64, true);
        if ($decoded === false) {
            return false;
        }

        $url = trim($hostOrUrl);
        if ($url === '') {
            return false;
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        file_put_contents(self::$Tempfile, $decoded);

        try {
            $cmd = escapeshellarg($pythonBin) . ' ' . escapeshellarg(self::$Tempfile) . ' ' . escapeshellarg($url);
            $rawOutput = exec($cmd);
            if (!is_string($rawOutput) || $rawOutput === '') {
                return false;
            }

            $newData = json_decode($rawOutput, true);
            if (!is_array($newData)) {
                return false;
            }

            $newCf = $newData['cf_clearance'] ?? null;
            $newUa = $newData['user_agent'] ?? null;

            if (is_string($newCf) && $newCf !== '') {
                $cookie = (string) Func::save('cookie');
                $newCookie = self::upsertCookieValue($cookie, 'cf_clearance', $newCf);
                Func::replace('cookie', $newCookie);
            }

            if (is_string($newUa) && $newUa !== '') {
                Func::replace('user_agent', $newUa);
            }

            return true;
        } finally {
            if (is_file(self::$Tempfile)) {
                @unlink(self::$Tempfile);
            }
        }
    }

    private static function upsertCookieValue(string $cookie, string $name, string $value): string
    {
        $pattern = '/(^|;\s*)' . preg_quote($name, '/') . '=[^;]*/';
        $replacement = '$1' . $name . '=' . $value;

        if (preg_match($pattern, $cookie)) {
            return (string) preg_replace($pattern, $replacement, $cookie, 1);
        }

        $cookie = trim($cookie);
        if ($cookie === '') {
            return $name . '=' . $value;
        }

        return rtrim($cookie, '; ') . '; ' . $name . '=' . $value;
    }
}

/**

if (Cloudflare::resolve('https://xxx')) {
    $ui->addLog('CF clearance & user-agent terupdate', 'green');
} else {
    $ui->addLog('Gagal bypass CF', 'red');
}

 */