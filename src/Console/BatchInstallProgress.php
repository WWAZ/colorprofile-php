<?php

declare(strict_types=1);

namespace wwaz\Colorprofile\Console;

/**
 * Single-line STDERR progress for {@see ColorprofileCommand} install commands.
 */
final class BatchInstallProgress
{
    private const BAR_INNER = 12;

    private bool $tty;

    private bool $color;

    private int $total = 0;

    /** 1-based index of the profile currently being processed */
    private int $index = 0;

    private string $name = '';

    private int $dlTotal = 0;

    private int $dlNow = 0;

    public function __construct(bool $tty, bool $color)
    {
        $this->tty = $tty;
        $this->color = $color;
    }

    public function setTotal(int $total): void
    {
        $this->total = max(0, $total);
    }

    public function beginProfile(int $index1Based, string $profileName): void
    {
        $this->index = $index1Based;
        $this->name = $profileName;
        $this->dlTotal = 0;
        $this->dlNow = 0;
        $this->render(false);
    }

    public function onDownloadProgress(int $downloadTotal, int $downloadedNow): void
    {
        $this->dlTotal = $downloadTotal;
        $this->dlNow = $downloadedNow;
        $this->render(false);
    }

    public function stepFinished(int $doneCount1Based, string $profileName): void
    {
        $this->index = $doneCount1Based;
        $this->name = $profileName;
        $this->dlTotal = 0;
        $this->dlNow = 0;
        if (! $this->tty) {
            $this->render(true);
        }
    }

    /** Clears the in-place progress line (TTY only). Call before writing result lines to STDOUT. */
    public function clearProgressLine(): void
    {
        if (! $this->tty) {
            return;
        }
        fwrite(STDERR, "\033[2K\r");
        fflush(STDERR);
    }

    private function overallFraction(): float
    {
        if ($this->total < 1) {
            return 1.0;
        }
        $prev = ($this->index - 1) / $this->total;
        if ($this->dlTotal > 0) {
            $sub = min(1.0, $this->dlNow / max(1, $this->dlTotal));

            return min(1.0, $prev + $sub / $this->total);
        }
        if ($this->dlNow > 0) {
            return min(1.0, $prev + 0.45 / $this->total);
        }

        $pulse = (sin(microtime(true) * 2.6) + 1.0) / 2.0;

        return min(1.0, $prev + (0.1 + 0.22 * $pulse) / $this->total);
    }

    private function fractionForBar(bool $stepComplete): float
    {
        if ($this->total < 1) {
            return 1.0;
        }
        if ($stepComplete) {
            return min(1.0, $this->index / $this->total);
        }

        return min(1.0, $this->overallFraction());
    }

    private function percentForDisplay(bool $stepComplete): int
    {
        if ($this->total < 1) {
            return 100;
        }
        if ($stepComplete) {
            $p = (int) floor(100 * $this->index / $this->total);

            return min(100, max(0, $p));
        }

        return min(99, max(0, (int) floor(100 * $this->overallFraction())));
    }

    private function render(bool $stepComplete): void
    {
        $w = self::BAR_INNER;
        $frac = $this->fractionForBar($stepComplete);
        $filled = (int) round($w * $frac);
        $filled = max(0, min($w, $filled));

        $pct = $this->percentForDisplay($stepComplete);
        $shimmerPos = (int) (microtime(true) * 3.2) % max(1, $w);

        $barInner = '';
        for ($i = 0; $i < $w; $i++) {
            $isHash = $i < $filled;
            if ($stepComplete) {
                if ($this->color && $isHash) {
                    $barInner .= "\033[32m#\033[0m";
                } elseif ($this->color) {
                    $barInner .= "\033[2m-\033[0m";
                } else {
                    $barInner .= $isHash ? '#' : '-';
                }

                continue;
            }
            if ($this->color && $isHash) {
                $barInner .= "\033[32m#\033[0m";
            } elseif ($this->color && $i === $shimmerPos) {
                $barInner .= "\033[1;36m#\033[0m";
            } elseif ($this->color) {
                $barInner .= "\033[2m-\033[0m";
            } else {
                $barInner .= $isHash ? '#' : '-';
            }
        }

        $left = $this->color ? "\033[2m|\033[0m" : '|';
        $right = $this->color ? "\033[2m|\033[0m" : '|';
        $bar = $left . $barInner . $right;

        $name = $this->name;
        if (strlen($name) > 36) {
            $name = substr($name, 0, 33) . '...';
        }

        $pctStr = $this->color
            ? sprintf("\033[36m%3d %%\033[0m", $pct)
            : sprintf('%3d %%', $pct);

        $idxStr = $this->color
            ? sprintf("\033[33m%d\033[0m/\033[33m%d\033[0m", $this->index, max(1, $this->total))
            : sprintf('%d/%d', $this->index, max(1, $this->total));

        $nameStr = $this->color ? ("\033[97m" . $name . "\033[0m") : $name;

        $line = sprintf('%s  %s   %s   %s', $bar, $pctStr, $idxStr, $nameStr);
        if ($this->tty) {
            $plainLen = self::visibleLength($line);
            $pad = max(0, 96 - $plainLen);
            fwrite(STDERR, "\r" . $line . str_repeat(' ', $pad));
        } else {
            fwrite(STDERR, $line . PHP_EOL);
        }
        fflush(STDERR);
    }

    /**
     * Strip ANSI sequences for padding width.
     */
    private static function visibleLength(string $s): int
    {
        $plain = preg_replace('/\033\[[0-9;]*m/', '', $s);

        return strlen($plain ?? $s);
    }
}
