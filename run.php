<?php

final class ANSI
{
    public const RESET = "\033[0m";
    public const BOLD  = "\033[1m";
    public const DIM   = "\033[2m";

    /** @var array<string, array{0: int[], 1: int[]}> */
    public static array $colorScheme = [
        'green'  => [[0, 255, 0],    [0, 128, 0]],
        'cyan'   => [[0, 255, 255],  [0, 140, 180]],
        'blue'   => [[60, 150, 255], [0, 60, 180]],
        'red'    => [[255, 45, 45],  [140, 0, 20]],
        'yellow' => [[255, 255, 0],  [180, 120, 0]],
        'purple' => [[200, 60, 255], [120, 0, 180]],
    ];

    public static function rgb(int $r, int $g, int $b): string
    {
        return "\033[38;2;{$r};{$g};{$b}m";
    }

    /** @return array{0: int[], 1: int[]} */
    public static function scheme(string $color): array
    {
        $key = strtolower(trim($color));
        return self::$colorScheme[$key] ?? self::$colorScheme['cyan'];
    }

    public static function gradient(
        string $text,
        string $color = 'cyan',
        bool $bold = false,
        float $phase = 0.0
    ): string {
        $len = mb_strlen($text, 'UTF-8');
        if ($len === 0) {
            return '';
        }

        [$start, $end] = self::scheme($color);
        $prefix = $bold ? self::BOLD : '';
        $denom  = max(1, $len);
        $out    = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1, 'UTF-8');

            $pos = fmod(($i / $denom) + $phase, 1.0);
            if ($pos < 0) {
                $pos += 1.0;
            }
            $t = 1.0 - abs(2.0 * $pos - 1.0);

            $r = (int) round($start[0] + ($end[0] - $start[0]) * $t);
            $g = (int) round($start[1] + ($end[1] - $start[1]) * $t);
            $b = (int) round($start[2] + ($end[2] - $start[2]) * $t);

            $out .= "\033[38;2;{$r};{$g};{$b}m{$prefix}{$ch}" . self::RESET;
        }

        return $out;
    }
}

final class Func
{
    public static string $configFile = 'config.json';

    public static function save(string $key, ?string $fileName = null): mixed
    {
        $key = trim($key);
        if ($key === '') {
            exit("Key required\n");
        }

        $file = $fileName !== null && trim($fileName) !== ''
            ? trim($fileName)
            : self::$configFile;

        $dir = dirname($file);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $config = [];
        if (file_exists($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }

        if (array_key_exists($key, $config) && $config[$key] !== '') {
            return $config[$key];
        }

        $input = trim((string) readline("Input $key : "));
        if ($input === '') {
            exit("$key required\n");
        }

        $decodedInput = json_decode($input, true);
        $value = (json_last_error() === JSON_ERROR_NONE && is_array($decodedInput))
            ? $decodedInput
            : $input;

        $config[$key] = $value;

        file_put_contents(
            $file,
            (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return $value;
    }

    public static function remove(string $key, ?string $fileName = null): bool
    {
        $key = trim($key);
        if ($key === '') {
            return false;
        }

        $file = $fileName !== null && trim($fileName) !== ''
            ? trim($fileName)
            : self::$configFile;

        if (!file_exists($file)) {
            return false;
        }

        $config = json_decode((string) file_get_contents($file), true);
        if (!is_array($config) || !array_key_exists($key, $config)) {
            return false;
        }

        unset($config[$key]);

        file_put_contents(
            $file,
            (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return true;
    }
}

final class UI
{
    public string $title = 'AUTOMATON';

    /** @var array<string, string> */
    public array $info = [
        'Author'   => 'iewilmaestro',
        'Youtube'  => 'yt.com/@xxx',
        'Telegram' => 't.me/',
    ];

    public string $borderColor = 'cyan';
    public string $titleColor  = 'green';
    public string $infoColor   = 'cyan';
    public string $valueColor  = 'green';

    public bool $animateCooldown = true;
    public int $cooldownSleepUs  = 50000;

    /** @var array<int, array<int, array{label: string, value: string, color: string}>> */
    private array $rows = [];

    /** @var array<string, array{row: int, col: int}> */
    private array $index = [];

    /** @var array<int|string, string> */
    private array $menu = [];

    /** @var string[] */
    private array $logs = [];

    private int $maxLogs;
    private bool $autoRender;
    private string $lastCountdown = '';
    private ?string $lastStatusRendered = null;
    private bool $clearedOnce = false;
    private int $width;

    /** @param string[] $schema */
    public function __construct(
        array $schema = [],
        int $maxLogs = 10,
        bool $autoRender = true,
        int $width = 62,
        ?string $borderColor = null
    ) {
        $this->maxLogs = max(1, $maxLogs);
        $this->autoRender = $autoRender;
        $this->width = max(50, $width);

        if ($borderColor === null) {
            $keys = array_keys(ANSI::$colorScheme);
            $this->borderColor = $keys[array_rand($keys)];
        } else {
            $this->borderColor = $borderColor;
        }

        if ($this->titleColor === $this->borderColor) {
            $others = array_values(array_diff(array_keys(ANSI::$colorScheme), [$this->borderColor]));
            if ($others !== []) {
                $this->titleColor = $others[array_rand($others)];
            }
        }

        foreach ($schema as $label) {
            $label = trim((string) $label);
            if ($label !== '' && strtoupper($label) !== 'STATUS') {
                $this->addStatistik($label, '-', false, $this->valueColor, false);
            }
        }
    }

    /** @param array<int|string, string> $items */
    public function setMenu(array $items, bool $render = true): void
    {
        $this->menu = $items;
        if ($render) {
            $this->render($this->lastCountdown);
        }
    }

    public function addStatistik(
        string $label,
        mixed $value,
        bool $sameLine = false,
        ?string $color = null,
        ?bool $render = null
    ): void {
        $cleanLabel = trim($label);
        if ($cleanLabel === '') {
            return;
        }

        $key = strtoupper($cleanLabel);
        $val = (string) $value;
        $col = $color ?? $this->valueColor;

        if (isset($this->index[$key])) {
            $pos = $this->index[$key];
            $this->rows[$pos['row']][$pos['col']]['value'] = $val;
            $this->rows[$pos['row']][$pos['col']]['color'] = $col;
        } else {
            if ($sameLine && $this->rows !== []) {
                $rowIdx = count($this->rows) - 1;
            } else {
                $this->rows[] = [];
                $rowIdx = count($this->rows) - 1;
            }

            $colIdx = count($this->rows[$rowIdx]);
            $this->rows[$rowIdx][$colIdx] = [
                'label' => $cleanLabel,
                'value' => $val,
                'color' => $col,
            ];
            $this->index[$key] = ['row' => $rowIdx, 'col' => $colIdx];
        }

        if ($render ?? $this->autoRender) {
            $this->render($this->lastCountdown);
        }
    }

    public function addLog(string $msg, string $color = 'green', ?bool $render = null): void
    {
        $jam = date('H:i:s');
        [$s] = ANSI::scheme($color);

        $symbol = match (strtolower(trim($color))) {
            'green'  => '✓',
            'red'    => '!',
            'yellow' => '?',
            'blue'   => 'i',
            default  => '›',
        };

        $badge = ANSI::rgb($s[0], $s[1], $s[2]) . $symbol . ANSI::RESET;
        $text  = ANSI::gradient($msg, $color, false, 0.0);

        $this->logs[] = ANSI::DIM . $jam . ANSI::RESET . " {$badge} {$text}";

        if (count($this->logs) > $this->maxLogs) {
            array_shift($this->logs);
        }

        if ($render ?? $this->autoRender) {
            $this->render($this->lastCountdown);
        }
    }

    public function cooldown(
        int $seconds,
        string $label = 'Cooldown',
        string $doneText = 'Siap Klaim'
    ): void {
        $seconds = max(0, $seconds);
        $spinner = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];
        $end = microtime(true) + $seconds;
        $i = 0;

        while (($remaining = $end - microtime(true)) > 0) {
            $rem = (int) $remaining;
            $timeStr = gmdate('H:i:s', $rem);

            if ($this->animateCooldown) {
                $rainbow = '';
                $len = strlen($timeStr);
                for ($j = 0; $j < $len; $j++) {
                    $rev = $len - 1 - $j;
                    $r = (50  + ($i * 10 + $rev * 15)) % 256;
                    $g = (100 + ($i * 5  + $rev * 20)) % 256;
                    $b = (150 + ($i * 15 + $rev * 5))  % 256;
                    $rainbow .= sprintf("\033[38;2;%d;%d;%dm%s\033[0m", $r, $g, $b, $timeStr[$j]);
                }

                $sr = ($i * 20) % 256;
                $sg = ($i * 40) % 256;
                $sb = ($i * 60) % 256;
                $sp = sprintf("\033[38;2;%d;%d;%dm%s\033[0m", $sr, $sg, $sb, $spinner[$i % count($spinner)]);

                $statusHtml = "{$sp} " . ANSI::DIM . $label . ANSI::RESET . " {$rainbow}";
            } else {
                $statusHtml = ANSI::gradient("{$label} ({$timeStr})", 'yellow');
            }

            $this->addStatistik('Status', "{$label} ({$timeStr})", false, 'yellow', false);
            $this->lastStatusRendered = $statusHtml;
            $this->render('');

            $i++;
            usleep($this->cooldownSleepUs);
        }

        $this->lastStatusRendered = null;
        $this->addStatistik('Status', $doneText, false, 'green', true);
    }

    public function timer(int $seconds, string $label = 'Timer', string $doneText = 'Selesai'): void
    {
        $this->cooldown($seconds, $label, $doneText);
    }

    public function setStatus(string $text, string $color = 'green'): void
    {
        $this->lastStatusRendered = null;
        $this->addStatistik('Status', $text, false, $color, true);
    }

    private function visibleLength(string $text): int
    {
        $clean = preg_replace('/\033\[[0-9;]*m/', '', $text) ?? $text;
        return mb_strlen($clean, 'UTF-8');
    }

    private function boxLine(string $content = ''): string
    {
        $innerWidth = $this->width - 2;
        $visLen = $this->visibleLength($content);

        if ($visLen > $innerWidth) {
            $plain = preg_replace('/\033\[[0-9;]*m/', '', $content) ?? $content;
            $content = mb_substr($plain, 0, $innerWidth - 1, 'UTF-8') . '…';
            $visLen = $this->visibleLength($content);
        }

        $pad = str_repeat(' ', max(0, $innerWidth - $visLen));
        [$s, $e] = ANSI::scheme($this->borderColor);

        $left  = ANSI::rgb($s[0], $s[1], $s[2]) . '│' . ANSI::RESET;
        $right = ANSI::rgb($e[0], $e[1], $e[2]) . '│' . ANSI::RESET;

        return $left . $content . $pad . $right;
    }

    private function boxDivider(string $title = ''): string
    {
        $innerWidth = $this->width - 2;
        [$s, $e] = ANSI::scheme($this->borderColor);

        $leftCorner  = ANSI::rgb($s[0], $s[1], $s[2]) . '├' . ANSI::RESET;
        $rightCorner = ANSI::rgb($e[0], $e[1], $e[2]) . '┤' . ANSI::RESET;

        if ($title === '') {
            return $leftCorner . ANSI::gradient(str_repeat('─', $innerWidth), $this->borderColor) . $rightCorner;
        }

        $label = " {$title} ";
        $labelLen = mb_strlen($label, 'UTF-8');
        $rightLen = max(0, $innerWidth - 2 - $labelLen);

        return $leftCorner
            . ANSI::gradient('──', $this->borderColor)
            . ANSI::gradient($label, $this->borderColor, bold: true)
            . ANSI::gradient(str_repeat('─', $rightLen), $this->borderColor)
            . $rightCorner;
    }

    public function render(string $countdown = ''): void
    {
        $this->lastCountdown = $countdown;

        if (!$this->clearedOnce) {
            fwrite(STDOUT, "\033[2J\033[H");
            $this->clearedOnce = true;
        }

        $innerWidth = $this->width - 2;
        [$bStart, $bEnd] = ANSI::scheme($this->borderColor);

        $titleText = trim($this->title) !== '' ? trim($this->title) : 'AUTOMATON';
        $padTotal  = max(0, $innerWidth - mb_strlen($titleText, 'UTF-8'));
        $padLeft   = intdiv($padTotal, 2);
        $padRight  = $padTotal - $padLeft;
        $titleLine = str_repeat(' ', $padLeft)
            . ANSI::gradient($titleText, $this->titleColor, bold: true)
            . str_repeat(' ', $padRight);

        $topLine = ANSI::rgb($bStart[0], $bStart[1], $bStart[2]) . '╭' . ANSI::RESET
            . ANSI::gradient(str_repeat('─', $innerWidth), $this->borderColor)
            . ANSI::rgb($bEnd[0], $bEnd[1], $bEnd[2]) . '╮' . ANSI::RESET;

        $lines = [
            $topLine,
            $this->boxLine($titleLine),
        ];

        $maxLabelLen = 0;
        foreach ($this->info as $label => $val) {
            $maxLabelLen = max($maxLabelLen, mb_strlen((string) $label, 'UTF-8'));
        }
        foreach ($this->rows as $rowItems) {
            if (isset($rowItems[0])) {
                $maxLabelLen = max($maxLabelLen, mb_strlen($rowItems[0]['label'], 'UTF-8'));
            }
        }

        if ($this->info !== []) {
            $lines[] = $this->boxDivider('');
            foreach ($this->info as $label => $val) {
                $lbl = (string) $label;
                $pad = str_repeat(' ', max(0, $maxLabelLen - mb_strlen($lbl, 'UTF-8')));
                $lines[] = $this->boxLine(
                    ' ' . ANSI::DIM . $lbl . $pad . ANSI::RESET
                    . ' : '
                    . ANSI::gradient((string) $val, $this->infoColor)
                );
            }
        }

        if ($this->rows !== []) {
            $lines[] = $this->boxDivider('STATISTIK');

            $maxColLabelLen = [0 => $maxLabelLen];
            foreach ($this->rows as $rowItems) {
                foreach ($rowItems as $colIdx => $item) {
                    if ($colIdx === 0) {
                        continue;
                    }
                    $len = mb_strlen($item['label'], 'UTF-8');
                    if (!isset($maxColLabelLen[$colIdx]) || $len > $maxColLabelLen[$colIdx]) {
                        $maxColLabelLen[$colIdx] = $len;
                    }
                }
            }

            foreach ($this->rows as $rowItems) {
                $parts = [];
                foreach ($rowItems as $colIdx => $item) {
                    $val = $item['value'];
                    $col = $item['color'];
                    $renderedVal = null;

                    if (strtoupper($item['label']) === 'STATUS') {
                        if ($this->lastStatusRendered !== null) {
                            $renderedVal = $this->lastStatusRendered;
                        } elseif ($countdown !== '') {
                            $val .= " ({$countdown})";
                            $col = $this->valueColor;
                        }
                    }

                    $renderedVal ??= ANSI::gradient($val, $col, false, 0.0);
                    $labelLen = mb_strlen($item['label'], 'UTF-8');
                    $pad = str_repeat(' ', max(0, ($maxColLabelLen[$colIdx] ?? $labelLen) - $labelLen));

                    $parts[] = ANSI::DIM . $item['label'] . $pad . ANSI::RESET
                        . ' : '
                        . $renderedVal;
                }
                $lines[] = $this->boxLine(' ' . implode('  ' . ANSI::DIM . '│' . ANSI::RESET . '  ', $parts));
            }
        }

        if ($this->menu !== []) {
            $lines[] = $this->boxDivider('DAFTAR BOT');
            foreach ($this->menu as $key => $name) {
                $num = ANSI::gradient('[' . $key . ']', $this->borderColor, bold: true);
                $lbl = ANSI::gradient((string) $name, 'cyan', false, 0.0);
                $lines[] = $this->boxLine(" {$num} {$lbl}");
            }
        } else {
            $lines[] = $this->boxDivider('LOG AKTIVITAS');

            if ($this->logs === []) {
                $lines[] = $this->boxLine(' ' . ANSI::DIM . 'Belum ada aktivitas...' . ANSI::RESET);
            } else {
                foreach ($this->logs as $item) {
                    $lines[] = $this->boxLine(' ' . $item);
                }
            }
        }

        $bottomLine = ANSI::rgb($bStart[0], $bStart[1], $bStart[2]) . '╰' . ANSI::RESET
            . ANSI::gradient(str_repeat('─', $innerWidth), $this->borderColor)
            . ANSI::rgb($bEnd[0], $bEnd[1], $bEnd[2]) . '╯' . ANSI::RESET;

        $lines[] = $bottomLine;
        $lines[] = ' ' . ANSI::DIM . 'Tekan Ctrl+C untuk keluar' . ANSI::RESET;

        $frame = "\033[H" . implode("\n", $lines) . "\033[J";
        fwrite(STDOUT, $frame);
        fflush(STDOUT);
    }
}

$bots = [
    '1' => ['name' => 'ReadyFaucets', 'file' => __DIR__ . '/bots/readyfaucets.php'],
    '2' => ['name' => 'ClaimCoin',    'file' => __DIR__ . '/bots/claimcoin.php'],
    '3' => ['name' => 'Earnlop',      'file' => __DIR__ . '/bots/earnlop.php'],
];

$ui = new UI(['Total Bot'], autoRender: false);
$ui->title = 'BOT LAUNCHER';
$ui->addStatistik('Total Bot', count($bots), false, 'cyan', false);
$ui->setMenu(array_map(fn(array $b): string => $b['name'], $bots));

$choice = trim((string) readline('Pilih nomor bot (0 keluar) : '));
if ($choice === '0') {
    exit(0);
}
if (!isset($bots[$choice])) {
    $ui->setMenu([], false);
    $ui->addLog("Pilihan '{$choice}' tidak valid", 'red');
    exit(1);
}

$ui->setMenu([], false);
$ui->addStatistik('Bot', $bots[$choice]['name'], false, 'green', false);
$ui->addLog("Menjalankan {$bots[$choice]['name']}", 'green');

require $bots[$choice]['file'];
