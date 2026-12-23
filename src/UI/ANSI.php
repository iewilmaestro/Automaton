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
