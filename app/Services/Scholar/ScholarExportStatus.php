<?php

namespace App\Services\Scholar;

use App\Events\ScholarExportProgressUpdated;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cache-backed "notebook" for ZIP exports (batch index + scholar drawer).
 *
 * The server/queue worker writes the export's status here (queued/processing
 * -> ready | failed) before broadcasting. The browser can then ask for that
 * status over plain HTTP when Reverb is unavailable, so a finished ZIP is
 * still delivered instead of leaving the UI stuck waiting on a socket.
 */
class ScholarExportStatus
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_MISSING = 'missing';

    /** How long a status record stays readable (seconds). */
    public const TTL_SECONDS = 1800;

    /**
     * Strip anything that is not safe for a cache key / file name.
     */
    public function sanitizeExportId(string $exportId): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
    }

    public function key(int $userId, string $exportId): string
    {
        return "scholar-export:{$userId}:{$this->sanitizeExportId($exportId)}";
    }

    /**
     * Atomically reserve an export slot before dispatching the job.
     *
     * Returns false when an export with this ID is already queued or running
     * (double-click protection). A previous attempt that already ended
     * (ready/failed) may be reused.
     */
    public function reserve(int $userId, string $exportId): bool
    {
        $now = now()->toIso8601String();
        $record = [
            'status' => self::STATUS_QUEUED,
            'percent' => 0,
            'label' => 'Queued - waiting for a worker.',
            'download_url' => null,
            'error' => null,
            'queued_at' => $now,
            'started_at' => null,
            'updated_at' => $now,
        ];

        $key = $this->key($userId, $exportId);

        if (Cache::add($key, $record, now()->addSeconds(self::TTL_SECONDS))) {
            return true;
        }

        $existing = Cache::get($key);
        if (! is_array($existing)) {
            return (bool) Cache::put($key, $record, now()->addSeconds(self::TTL_SECONDS));
        }

        $status = $existing['status'] ?? null;
        if (in_array($status, [self::STATUS_QUEUED, self::STATUS_PROCESSING], true)) {
            return false;
        }

        return (bool) Cache::put($key, $record, now()->addSeconds(self::TTL_SECONDS));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId, string $exportId): ?array
    {
        if ($this->sanitizeExportId($exportId) === '') {
            return null;
        }

        $record = Cache::get($this->key($userId, $exportId));

        return is_array($record) ? $record : null;
    }

    public function isActive(int $userId, string $exportId): bool
    {
        $record = $this->get($userId, $exportId);

        return $record !== null
            && in_array($record['status'] ?? null, [self::STATUS_QUEUED, self::STATUS_PROCESSING], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function markQueued(int $userId, string $exportId, string $label = 'Queued - waiting for a worker.'): array
    {
        return $this->update($userId, $exportId, self::STATUS_QUEUED, 0, $label);
    }

    /**
     * @return array<string, mixed>
     */
    public function markProcessing(int $userId, string $exportId, int $percent, string $label): array
    {
        return $this->update($userId, $exportId, self::STATUS_PROCESSING, $percent, $label);
    }

    /**
     * @return array<string, mixed>
     */
    public function markReady(
        int $userId,
        string $exportId,
        string $downloadUrl,
        string $label = 'Download ready!'
    ): array {
        return $this->update($userId, $exportId, self::STATUS_READY, 100, $label, $downloadUrl, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function markFailed(
        int $userId,
        string $exportId,
        ?string $errorMessage,
        string $label = 'Export failed.'
    ): array {
        return $this->update($userId, $exportId, self::STATUS_FAILED, 0, $label, null, $errorMessage);
    }

    public function forget(int $userId, string $exportId): void
    {
        if ($this->sanitizeExportId($exportId) === '') {
            return;
        }

        Cache::forget($this->key($userId, $exportId));
    }

    /**
     * Persist the latest export state, then broadcast it.
     *
     * Both steps are best-effort: a dead Reverb server or a cache hiccup must
     * never abort a ZIP build that is already underway. Clients that cannot
     * receive the broadcast can still read the state via getExportStatus().
     */
    public function notify(
        int $userId,
        string $exportId,
        int $percent,
        string $label,
        string $status = self::STATUS_PROCESSING,
        ?string $downloadUrl = null,
        ?string $errorMessage = null
    ): void {
        try {
            match ($status) {
                self::STATUS_READY => $this->markReady($userId, $exportId, (string) $downloadUrl, $label),
                self::STATUS_FAILED => $this->markFailed($userId, $exportId, $errorMessage, $label),
                self::STATUS_QUEUED => $this->markQueued($userId, $exportId, $label),
                default => $this->markProcessing($userId, $exportId, $percent, $label),
            };
        } catch (Throwable $e) {
            report($e);
        }

        try {
            ScholarExportProgressUpdated::dispatch(
                $userId,
                $exportId,
                $percent,
                $label,
                $status,
                $downloadUrl,
                $errorMessage
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Shape returned to the browser polling endpoint.
     *
     * @return array<string, mixed>
     */
    public function present(int $userId, string $exportId): array
    {
        $record = $this->get($userId, $exportId);

        if ($record === null) {
            return [
                'status' => self::STATUS_MISSING,
                'percent' => 0,
                'label' => null,
                'download_url' => null,
                'error' => null,
                'queued_at' => null,
                'started_at' => null,
                'updated_at' => null,
            ];
        }

        return [
            'status' => (string) ($record['status'] ?? self::STATUS_MISSING),
            'percent' => (int) ($record['percent'] ?? 0),
            'label' => $record['label'] ?? null,
            'download_url' => $record['download_url'] ?? null,
            'error' => $record['error'] ?? null,
            'queued_at' => $record['queued_at'] ?? null,
            'started_at' => $record['started_at'] ?? null,
            'updated_at' => $record['updated_at'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function update(
        int $userId,
        string $exportId,
        string $status,
        int $percent,
        string $label,
        ?string $downloadUrl = null,
        ?string $errorMessage = null
    ): array {
        $safeExportId = $this->sanitizeExportId($exportId);
        if ($safeExportId === '') {
            return $this->present($userId, $exportId);
        }

        $now = now()->toIso8601String();
        $existing = $this->get($userId, $safeExportId) ?? [];

        $record = [
            'status' => $status,
            'percent' => max(0, min(100, $percent)),
            'label' => $label,
            'download_url' => $downloadUrl,
            'error' => $errorMessage,
            'queued_at' => $existing['queued_at'] ?? $now,
            'started_at' => $existing['started_at'] ?? ($status === self::STATUS_QUEUED ? null : $now),
            'updated_at' => $now,
        ];

        Cache::put($this->key($userId, $safeExportId), $record, now()->addSeconds(self::TTL_SECONDS));

        return $record;
    }
}
