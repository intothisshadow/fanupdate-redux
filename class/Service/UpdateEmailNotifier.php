<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — UpdateEmailNotifier
 *
 * Emails the admin address when a newer release is available. The message
 * carries only the version, release name and release-page link — never
 * release notes, which are untrusted remote text.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

class UpdateEmailNotifier implements UpdateNotifierInterface
{
    /** @var callable(string, string, string, string): bool */
    private $mailer;

    /**
     * @param ?callable(string, string, string, string): bool $mailer Defaults
     *        to PHP's mail(); injectable for tests.
     */
    public function __construct(
        private readonly string $recipient,
        private readonly string $siteName,
        private readonly string $updatePageUrl,
        ?callable $mailer = null,
    ) {
        $this->mailer = $mailer ?? static fn (string $to, string $subject, string $body, string $headers): bool
            => mail($to, $subject, $body, $headers);
    }

    public function notifyUpdateAvailable(ReleaseInfo $release, string $installedVersion): bool
    {
        if (!$this->isDeliverableAddress($this->recipient)) {
            return false;
        }

        $site    = $this->singleLine($this->siteName);
        $version = $this->singleLine($release->version);

        $subject = 'FanUpdate Redux ' . $version . ' is available' . ($site !== '' ? ' for ' . $site : '');

        $body  = "A new version of FanUpdate Redux is available.\r\n\r\n";
        $body .= "Installed:\t" . $this->singleLine($installedVersion) . "\r\n";
        $body .= "Available:\t" . $version . ($release->prerelease ? ' (pre-release)' : '') . "\r\n";
        if ($release->url !== '') {
            $body .= "Release page:\t" . $this->singleLine($release->url) . "\r\n";
        }
        if ($this->updatePageUrl !== '') {
            $body .= "\r\nInstall it from your admin panel:\r\n" . $this->singleLine($this->updatePageUrl) . "\r\n";
        }
        $body .= "\r\nYou can turn these emails off under Update Manager > Update settings.\r\n";

        // Headers carry only the recipient's own address, so no header injection surface.
        $headers = 'From: "FanUpdate Redux" <' . $this->recipient . ">\r\nContent-Type: text/plain; charset=UTF-8\r\n";

        try {
            return ($this->mailer)($this->recipient, $subject, $body, $headers);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Rejects anything that is not one plain address (CR/LF would allow header injection). */
    private function isDeliverableAddress(string $address): bool
    {
        return $address !== ''
            && !preg_match('/[\r\n,;<>]/', $address)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function singleLine(string $value): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $value));
    }
}
