<?php

declare(strict_types=1);

namespace wwaz\Colorprofile;

/**
 * Reads a single member from a ZIP archive in memory (ZipArchive temp file).
 */
final class ProfileArchive
{
    public function extractOne(string $zipBinary, string $fileInArchive): string
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new ColorprofileException('PHP ext-zip (ZipArchive) is required to install profiles from ZIP archives.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'wwaz_cp_zip_');
        if ($tmp === false) {
            throw new ColorprofileException('Cannot create temp file for ZIP');
        }
        try {
            if (file_put_contents($tmp, $zipBinary) === false) {
                throw new ColorprofileException('Cannot write temp ZIP');
            }
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new ColorprofileException('Cannot open ZIP archive');
            }
            $data = $zip->getFromName($fileInArchive);
            if ($data === false) {
                $zip->close();
                throw new ColorprofileException('Member not found in ZIP: ' . $fileInArchive);
            }
            $zip->close();

            return $data;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
