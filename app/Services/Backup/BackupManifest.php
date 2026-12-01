<?php

namespace App\Services\Backup;

use RuntimeException;

/**
 * Builds and authenticates the manifest that accompanies every archive.
 *
 * A SHA-256 checksum proves an archive is *intact*. It does not prove this
 * installation produced it — an attacker who replaces an archive can also
 * replace the checksum. The manifest is therefore signed with an HMAC keyed
 * by a secret that never travels inside the archive, and restores refuse
 * anything that does not carry a valid signature.
 */
class BackupManifest
{
    public const DATABASE_PART = 'database.dump';

    public const DIAGRAMS_PART = 'diagrams.tar';

    public const MANIFEST_PART = 'manifest.json';

    public function __construct(private readonly string $signingKey) {}

    public static function make(): self
    {
        $key = (string) config('archhub.backup.signing_key');

        if ($key === '') {
            throw new RuntimeException(
                'archhub.backup.signing_key is empty. Set ARCHHUB_BACKUP_KEY before creating backups.'
            );
        }

        return new self($key);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>  the manifest with its signature attached
     */
    public function sign(array $body): array
    {
        unset($body['signature']);

        return [...$body, 'signature' => $this->computeSignature($body)];
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public function verifySignature(array $manifest): bool
    {
        $provided = $manifest['signature'] ?? null;

        if (! is_string($provided) || $provided === '') {
            return false;
        }

        unset($manifest['signature']);

        // hash_equals avoids leaking information through comparison timing.
        return hash_equals($this->computeSignature($manifest), $provided);
    }

    /**
     * Full compatibility check used before any restore.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>}
     */
    public function validate(array $manifest, ?string $databaseSha = null, ?string $diagramsSha = null): array
    {
        $checks = [];

        $signatureOk = $this->verifySignature($manifest);
        $checks[] = [
            'label' => 'Archive authenticity (HMAC signature)',
            'ok' => $signatureOk,
            'detail' => $signatureOk
                ? 'Signed by this installation'
                : 'INVALID — not produced by this installation, or tampered with',
        ];

        $formatOk = ($manifest['format_version'] ?? null) === config('archhub.backup.format_version');
        $checks[] = [
            'label' => 'Archive format version',
            'ok' => $formatOk,
            'detail' => $formatOk
                ? 'v'.($manifest['format_version'] ?? '?').' (supported)'
                : 'v'.($manifest['format_version'] ?? '?').' — this build restores v'.config('archhub.backup.format_version'),
        ];

        $driverOk = ($manifest['database']['driver'] ?? null) === 'pgsql';
        $checks[] = [
            'label' => 'Database engine',
            'ok' => $driverOk,
            'detail' => strtoupper((string) ($manifest['database']['driver'] ?? 'unknown')),
        ];

        $expectedMigration = $manifest['application']['last_migration'] ?? null;
        $currentMigration = app(BackupService::class)->lastMigration();
        $migrationOk = $expectedMigration === $currentMigration;
        $checks[] = [
            'label' => 'Schema version',
            'ok' => $migrationOk,
            'detail' => $migrationOk
                ? 'Matches the running application'
                : "Archive: {$expectedMigration} · running: {$currentMigration}. Restoring will roll the schema back to the archive's state.",
        ];

        if ($databaseSha !== null) {
            $want = $manifest['parts'][self::DATABASE_PART]['sha256'] ?? '';
            $ok = $want !== '' && hash_equals($want, $databaseSha);
            $checks[] = [
                'label' => 'database.dump checksum',
                'ok' => $ok,
                'detail' => $ok ? 'Matches manifest' : 'MISMATCH — archive is corrupt or altered',
            ];
        }

        if ($diagramsSha !== null) {
            $want = $manifest['parts'][self::DIAGRAMS_PART]['sha256'] ?? '';
            $ok = $want !== '' && hash_equals($want, $diagramsSha);
            $checks[] = [
                'label' => 'diagrams.tar checksum',
                'ok' => $ok,
                'detail' => $ok ? 'Matches manifest' : 'MISMATCH — archive is corrupt or altered',
            ];
        }

        // Signature and checksums are hard gates. A schema mismatch is a
        // warning the operator may knowingly accept when rolling back.
        $blocking = array_filter(
            $checks,
            fn (array $c) => ! $c['ok'] && $c['label'] !== 'Schema version'
        );

        return ['ok' => $blocking === [], 'checks' => $checks];
    }

    /** @param array<string, mixed> $body */
    private function computeSignature(array $body): string
    {
        return hash_hmac('sha256', $this->canonicalise($body), $this->signingKey);
    }

    /**
     * Deterministic JSON: keys sorted at every level, so re-encoding the same
     * logical manifest always produces the same bytes to sign.
     *
     * @param  array<string, mixed>  $data
     */
    private function canonicalise(array $data): string
    {
        $sort = function (array $value) use (&$sort): array {
            ksort($value);

            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = $sort($item);
                }
            }

            return $value;
        };

        return json_encode($sort($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
