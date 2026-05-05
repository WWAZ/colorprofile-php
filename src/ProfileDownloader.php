<?php

declare(strict_types=1);

namespace wwaz\Colorprofile;

/**
 * Downloads remote or local (file://) resources into memory.
 */
final class ProfileDownloader
{
    /** @var (callable(int, int): void)|null */
    private $downloadProgressHandler = null;

    private float $progressEmitAt = 0.0;

    /**
     * Invoked from cURL with (expected download size, downloaded so far). Sizes may be 0 until known.
     *
     * @param (callable(int, int): void)|null $handler
     */
    public function setDownloadProgressHandler(?callable $handler): void
    {
        $this->downloadProgressHandler = $handler;
        $this->progressEmitAt = 0.0;
    }

    public function fetch(string $url): string
    {
        if (str_starts_with($url, 'file://')) {
            $path = $this->fileUrlToPath($url);
            $data = file_get_contents($path);
            if ($data === false) {
                throw new ColorprofileException('Cannot read local file: ' . $path);
            }

            return $data;
        }

        if (function_exists('curl_init')) {
            return $this->fetchViaCurl($url);
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => 300,
                'header' => "User-Agent: wwaz-colorprofile-php/1.0\r\n",
            ],
            'https' => [
                'timeout' => 300,
                'header' => "User-Agent: wwaz-colorprofile-php/1.0\r\n",
            ],
        ]);
        $data = @file_get_contents($url, false, $context);
        if ($data === false) {
            throw new ColorprofileException('HTTP download failed: ' . $url);
        }

        return $data;
    }

    private function fetchViaCurl(string $url): string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new ColorprofileException('curl_init failed');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_USERAGENT => 'wwaz-colorprofile-php/1.0',
        ]);

        $handler = $this->downloadProgressHandler;
        if ($handler !== null) {
            curl_setopt($ch, CURLOPT_NOPROGRESS, false);
            curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, function ($resource, int $downloadTotal, int $downloaded, int $uploadTotal, int $uploaded) use ($handler): int {
                unset($resource, $uploadTotal, $uploaded);
                $now = microtime(true);
                if ($now - $this->progressEmitAt < 0.07 && $downloadTotal > 0 && $downloaded < $downloadTotal) {
                    return 0;
                }
                $this->progressEmitAt = $now;
                $handler($downloadTotal, $downloaded);

                return 0;
            });
        }

        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($body === false || $code >= 400) {
            throw new ColorprofileException('HTTP download failed (' . $code . '): ' . $url . ($err !== '' ? ' ' . $err : ''));
        }

        return (string) $body;
    }

    private function fileUrlToPath(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '') {
            throw new ColorprofileException('Invalid file URL');
        }
        if (PHP_OS_FAMILY === 'Windows' && preg_match('#^/([A-Za-z]:)#', $path, $m)) {
            return $m[1];
        }

        return rawurldecode($path);
    }
}
