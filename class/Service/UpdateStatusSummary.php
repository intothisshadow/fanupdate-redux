<?php

declare(strict_types=1);

/**
 * What Admin → Updates and the Dashboard show, built from the stored update
 * state. The stored state stays a plain array so that anything saved by an
 * earlier version still loads: every field is read defensively in fromState().
 */
final readonly class UpdateStatusSummary
{
    /**
     * @param array<string, mixed>|null $lastInstall
     * @param array<string, mixed>|null $lastRollback
     */
    public function __construct(
        public string $installedVersion,
        public string $channel,
        public UpdateCheckStatus $status,
        public ?string $lastChecked,
        public string $lastError,
        public bool $updateAvailable,
        public ?string $latestVersion,
        public ?string $latestName,
        public ?string $latestNotes,
        public ?string $latestUrl,
        public ?string $latestPublishedAt,
        public bool $latestPrerelease,
        public ?string $downloadUrl,
        public ?int $downloadSize,
        public bool $checksumAvailable,
        public bool $noticeDismissed,
        public ?string $downloadedVersion,
        public ?int $downloadedSize,
        public ?string $downloadedSha256,
        public bool $downloadedChecksumVerified,
        public ?string $downloadedAt,
        public bool $downloadReady,
        public ?array $lastInstall,
        public ?array $lastRollback,
        public bool $maintenanceModeOn,
    ) {
    }

    /** @param array<string, mixed> $state The stored update state. */
    public static function fromState(array $state, string $installedVersion, string $channel, bool $maintenanceModeOn): self
    {
        $status        = UpdateCheckStatus::fromStored($state['status'] ?? null);
        $latestVersion = self::text($state['latestVersion'] ?? null) ?? '';
        $dismissed     = self::text($state['dismissedVersion'] ?? null);

        return new self(
            installedVersion: $installedVersion,
            channel: $channel,
            status: $status,
            lastChecked: self::text($state['lastChecked'] ?? null),
            lastError: self::text($state['lastError'] ?? null) ?? '',
            updateAvailable: $status === UpdateCheckStatus::Ok
                && $latestVersion !== ''
                && version_compare($latestVersion, $installedVersion, '>'),
            latestVersion: $latestVersion !== '' ? $latestVersion : null,
            latestName: self::text($state['latestName'] ?? null),
            latestNotes: self::text($state['latestNotes'] ?? null),
            latestUrl: self::text($state['latestUrl'] ?? null),
            latestPublishedAt: self::text($state['latestPublishedAt'] ?? null),
            latestPrerelease: (bool) ($state['latestPrerelease'] ?? false),
            downloadUrl: self::text($state['downloadUrl'] ?? null),
            downloadSize: self::whole($state['downloadSize'] ?? null),
            checksumAvailable: isset($state['expectedSha256']),
            noticeDismissed: $dismissed !== null && $dismissed === $latestVersion,
            downloadedVersion: self::text($state['downloadedVersion'] ?? null),
            downloadedSize: self::whole($state['downloadedSize'] ?? null),
            downloadedSha256: self::text($state['downloadedSha256'] ?? null),
            downloadedChecksumVerified: (bool) ($state['downloadedChecksumVerified'] ?? false),
            downloadedAt: self::text($state['downloadedAt'] ?? null),
            downloadReady: isset($state['downloadedVersion'], $state['downloadedPath'])
                && $state['downloadedVersion'] === $latestVersion,
            lastInstall: self::record($state['lastInstall'] ?? null),
            lastRollback: self::record($state['lastRollback'] ?? null),
            maintenanceModeOn: $maintenanceModeOn,
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private static function whole(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && is_numeric($value)) ? (int) $value : null;
    }

    /** @return array<string, mixed>|null */
    private static function record(mixed $value): ?array
    {
        if (!is_array($value) || $value === []) {
            return null;
        }

        $record = [];
        foreach ($value as $key => $item) {
            $record[(string) $key] = $item;
        }

        return $record;
    }
}
