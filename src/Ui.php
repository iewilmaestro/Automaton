<?php

final class UI
{
    public string $title = 'AUTOMATON';

    /** @var array<string, string> */
    public array $info = [
        'Author'   => 'iewilmaestro',
        'Youtube'  => 'yt.com/@iewil',
        'Telegram' => 't.me/fat9ght',
    ];

    public string $borderColor = 'cyan';
    public string $titleColor  = 'green';
    public string $infoColor   = 'cyan';
    public string $valueColor  = 'green';

    public bool $animateCooldown = true;
    public int $cooldownSleepUs  = 50000;
	public bool $shoCtrl = false;
	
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

    public function removeStatistik(string $label, ?bool $render = null): void
    {
        $key = strtoupper(trim($label));
        if ($key === '' || !isset($this->index[$key])) {
            return;
        }

        $target = $this->index[$key];
        $targetRow = $target['row'];
        $targetCol = $target['col'];

        unset($this->rows[$targetRow][$targetCol]);
        $this->rows[$targetRow] = array_values($this->rows[$targetRow]);

        if ($this->rows[$targetRow] === []) {
            unset($this->rows[$targetRow]);
            $this->rows = array_values($this->rows);
        }

        // Rebuild index agar posisi row/col tetap sinkron
        $this->index = [];
        foreach ($this->rows as $rIdx => $rowItems) {
            foreach ($rowItems as $cIdx => $item) {
                $this->index[strtoupper($item['label'])] = ['row' => $rIdx, 'col' => $cIdx];
            }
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

        $titleText = trim($this->title) !== '' ? trim($this->title) . ' AUTOMATON' : 'AUTOMATON';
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
		
        $lines[] = ' ';
        $frame = "\033[H" . implode("\n", $lines) . "\033[J";
        fwrite(STDOUT, $frame);
        fflush(STDOUT);
    }
}