<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — DownloadManager
 *
 * Downloads a release ZIP over HTTPS into a temp directory, validates it,
 * and returns a DownloadResult. acceptUploadedFile() does the same job for
 * an admin-uploaded ZIP; downstream code treats both identically.
 *
 * Requests go through HttpClient, which streams to disk so memory stays flat.
 *
 * Security:
 *  - HTTPS only, for the initial URL and every redirect hop.
 *  - Every host must be in the caller's $allowedHosts allow-list (see
 *    UpdateProviderInterface::getAllowedDownloadHosts()), so a release
 *    payload can't redirect the download to an attacker's host.
 *  - Redirects are followed by HttpClient (up to MAX_REDIRECTS), which checks
 *    each hop's host first.
 *  - The file is validated (size, then ZIP integrity) before success is
 *    returned. Nothing here extracts or executes the archive.
 *
 * The HTTP client is injectable so tests can fake it and exercise the
 * validation logic without real HTTP.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

require_once __DIR__ . '/../Http/HttpClient.php';

class DownloadManager
{
    private const MAX_REDIRECTS   = 5;
    private const TIMEOUT_SECONDS = 300; // large archives on slow shared hosting

    private readonly HttpClientInterface $http;

    /** @param string $tempDir Download directory; created on first use. */
    public function __construct(
        private readonly string $tempDir,
        ?HttpClientInterface $http = null,
    ) {
        $this->http = $http ?? new HttpClient();
    }

    /**
     * Downloads and validates a release's ZIP asset.
     *
     * @param array<int, string> $allowedHosts Hosts the URL and its redirects may resolve to.
     * @throws \RuntimeException on a missing URL, disallowed host, transport failure,
     *         size mismatch, or corrupt archive.
     */
    public function download(ReleaseInfo $release, array $allowedHosts): DownloadResult
    {
        if ($release->downloadUrl === null || $release->downloadUrl === '') {
            throw new \RuntimeException('This release has no downloadable ZIP asset.');
        }

        $this->assertHttpsAndAllowedHost($release->downloadUrl, $allowedHosts);

        if (!is_dir($this->tempDir) && !mkdir($this->tempDir, 0755, true) && !is_dir($this->tempDir)) {
            throw new \RuntimeException('Could not create the update temporary directory.');
        }

        $safeVersion = (string) preg_replace('/[^-_.0-9a-zA-Z]/', '', $release->version);
        $destPath    = $this->tempDir . '/release-' . $safeVersion . '-' . bin2hex(random_bytes(4)) . '.zip';

        $bytesWritten = $this->downloadToFile($release->downloadUrl, $destPath, $allowedHosts);

        if (!is_file($destPath) || $bytesWritten <= 0) {
            $this->cleanup($destPath);
            throw new \RuntimeException('Download failed: no data was received.');
        }

        $actualSize = filesize($destPath);
        if ($actualSize === false) {
            $this->cleanup($destPath);
            throw new \RuntimeException('Could not verify the downloaded file size.');
        }

        // Small tolerance for proxy/CDN re-chunking, without masking a truncated download.
        if ($release->downloadSize !== null && $release->downloadSize > 0) {
            $tolerance = max(1024, (int) ($release->downloadSize * 0.01));
            if (abs($actualSize - $release->downloadSize) > $tolerance) {
                $this->cleanup($destPath);
                throw new \RuntimeException(sprintf(
                    'Downloaded file size (%d bytes) does not match the expected size (%d bytes).',
                    $actualSize,
                    $release->downloadSize
                ));
            }
        }

        if (!$this->isValidZip($destPath)) {
            $this->cleanup($destPath);
            throw new \RuntimeException('The downloaded file is not a valid ZIP archive.');
        }

        $actualSha256 = hash_file('sha256', $destPath) ?: '';

        // Fail closed on a checksum mismatch. A release with no published
        // checksum is not an error; $checksumVerified just stays false.
        $checksumVerified = false;
        if ($release->expectedSha256 !== null) {
            if (!hash_equals(strtolower($release->expectedSha256), strtolower($actualSha256))) {
                $this->cleanup($destPath);
                throw new \RuntimeException(
                    'Downloaded file checksum does not match the checksum published for this release. '
                    . 'The download may be corrupted or tampered with — installation was refused.'
                );
            }
            $checksumVerified = true;
        }

        return new DownloadResult(
            filePath: $destPath,
            size: $actualSize,
            sha256: $actualSha256,
            checksumVerified: $checksumVerified,
        );
    }

    /**
     * Manual-upload counterpart to download(): moves $uploadedTmpPath into the
     * temp directory with the same naming, checks ZIP integrity and computes
     * its SHA-256. No host allow-list or expected size/checksum applies to a
     * local upload.
     *
     * @throws \RuntimeException if the file is missing, can't be moved, or isn't a valid ZIP.
     */
    public function acceptUploadedFile(string $uploadedTmpPath, string $version): DownloadResult
    {
        if (!is_file($uploadedTmpPath)) {
            throw new \RuntimeException('The uploaded file could not be found.');
        }

        if (!is_dir($this->tempDir) && !mkdir($this->tempDir, 0755, true) && !is_dir($this->tempDir)) {
            throw new \RuntimeException('Could not create the update temporary directory.');
        }

        $safeVersion = (string) preg_replace('/[^-_.0-9a-zA-Z]/', '', $version);
        $destPath    = $this->tempDir . '/release-' . $safeVersion . '-' . bin2hex(random_bytes(4)) . '.zip';

        // rename() is atomic but can fail across filesystems, so fall back to copy+unlink.
        if (!@rename($uploadedTmpPath, $destPath)) {
            if (!@copy($uploadedTmpPath, $destPath)) {
                throw new \RuntimeException('Could not store the uploaded file. Check permissions on the update temp directory.');
            }
            @unlink($uploadedTmpPath);
        }

        if (!$this->isValidZip($destPath)) {
            $this->cleanup($destPath);
            throw new \RuntimeException('The uploaded file is not a valid ZIP archive.');
        }

        $actualSize = filesize($destPath);
        $sha256     = hash_file('sha256', $destPath);

        return new DownloadResult(
            filePath: $destPath,
            size: $actualSize !== false ? $actualSize : 0,
            sha256: $sha256 !== false ? $sha256 : '',
            checksumVerified: false, // no published checksum exists to verify an upload against
        );
    }

    /** Delete a previously downloaded file (e.g. after a failed/abandoned install). */
    public function cleanup(string $filePath): void
    {
        if ($filePath !== '' && is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /** @param array<int, string> $allowedHosts */
    private function assertHttpsAndAllowedHost(string $url, array $allowedHosts): void
    {
        $parts = parse_url($url);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new \RuntimeException('Refusing to download from a non-HTTPS URL.');
        }

        $allowed = array_map('strtolower', $allowedHosts);
        if (!in_array(strtolower($parts['host']), $allowed, true)) {
            throw new \RuntimeException('Refusing to download from an unrecognised host: ' . $parts['host']);
        }
    }

    private function isValidZip(string $path): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            // No zip extension: fall back to a magic-byte check.
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                return false;
            }
            $sig = fread($handle, 4);
            fclose($handle);

            return in_array($sig, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true);
        }

        $zip    = new \ZipArchive();
        $result = $zip->open($path, \ZipArchive::CHECKCONS);

        if ($result !== true) {
            return false;
        }

        $ok = $zip->numFiles > 0;
        $zip->close();

        return $ok;
    }

    /**
     * @param array<int, string> $allowedHosts
     * @return int Bytes written to $destPath.
     * @throws \RuntimeException on a connection failure, a refused host or a non-2xx status.
     */
    private function downloadToFile(string $url, string $destPath, array $allowedHosts): int
    {
        try {
            $response = $this->http->download(new HttpRequest(
                $url,
                headers: ['User-Agent' => 'FanUpdateRedux-Updater'],
                timeoutSeconds: self::TIMEOUT_SECONDS,
                connectTimeoutSeconds: 15,
                maxRedirects: self::MAX_REDIRECTS,
                allowedHosts: array_values($allowedHosts),
            ), $destPath);
        } catch (HttpException $e) {
            throw new \RuntimeException('Download failed: ' . $e->getMessage(), 0, $e);
        }

        if (!$response->isSuccess()) {
            throw new \RuntimeException('Download failed with HTTP status ' . $response->status . '.');
        }

        return $response->bytesWritten;
    }
}
