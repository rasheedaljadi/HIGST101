<?php

namespace App\Jobs\AliExpress;

use App\Models\AliExpressProductImport;
use App\Services\AliExpress\AliExpressFreightService;
use App\Services\AliExpress\AliExpressProductSyncer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Fulfillment\Models\SyncRun;

class SyncProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Allow multiple queue releases for rate-limit/circuit-breaker delays.
     * Real unhandled errors are capped by $maxExceptions and retryUntil().
     *
     * @var int
     */
    public $tries = 0;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 120;

    /**
     * The maximum number of unhandled exceptions to allow before failing.
     *
     * @var int
     */
    public $maxExceptions = 2;

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): \DateTime
    {
        return now()->addHours(2);
    }

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected AliExpressProductImport $import,
        protected ?string $syncRunId = null
    ) {}

    /**
     * Execute the job.
     */
    public function handle(AliExpressProductSyncer $syncer): void
    {
        $banUntil = (int) Cache::get('aliexpress:api:ban_until', 0);
        if ($banUntil > time()) {
            $remaining = $banUntil - time();
            $releaseDelay = max(60, $remaining + 10);
            Log::channel('aliexpress')->warning("SyncProductJob delayed for import ID: {$this->import->id} due to active AliExpress Circuit Breaker (waiting {$releaseDelay}s)");
            $this->release($releaseDelay);

            return;
        }

        Log::channel('aliexpress')->info("SyncProductJob started processing import ID: {$this->import->id} (AliExpress ID: {$this->import->aliexpress_product_id})");

        try {
            $syncer->sync($this->import);
            $this->refreshShippingIfStale();
            $this->recordSyncRunProgress(true);
        } catch (Throwable $e) {
            $err = strtolower($e->getMessage());
            if (
                str_contains($err, 'circuit breaker active')
                || str_contains($err, 'local rate limiter')
                || str_contains($err, 'maximum 50 calls per minute')
                || str_contains($err, 'maximum 60 calls per minute')
                || str_contains($err, 'appapicalllimit')
                || str_contains($err, 'ban will last')
            ) {
                $releaseDelay = 300;
                $currentBanUntil = (int) Cache::get('aliexpress:api:ban_until', 0);
                if ($currentBanUntil > time()) {
                    $releaseDelay = max(60, $currentBanUntil - time() + 10);
                }
                Log::channel('aliexpress')->warning("SyncProductJob released back to queue due to rate limit for import ID: {$this->import->id} (waiting {$releaseDelay}s)");
                $this->release($releaseDelay);

                return;
            }

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(Throwable $exception): void
    {
        $this->recordSyncRunProgress(false);
        Log::channel('aliexpress')->error("SyncProductJob failed for import ID: {$this->import->id}. Error: ".$exception->getMessage());
    }

    /**
     * Refresh cached shipping cost/ETA during manual or queued product sync
     * only when missing or older than 7 days (non-fatal if freight query fails).
     */
    protected function refreshShippingIfStale(): void
    {
        try {
            $this->import->refresh();
            if ($this->import->status !== 'success' || ! $this->import->product_id) {
                return;
            }

            if ($this->import->shipping_synced_at && $this->import->shipping_synced_at->gt(now()->subDays(7))) {
                return;
            }

            $skuId = data_get($this->import->payload_snapshot, 'variants.0.sku_id');
            $shipping = app(AliExpressFreightService::class)->quote(
                $this->import->aliexpress_product_id,
                $skuId ? (string) $skuId : null
            );

            if ($shipping === null) {
                return;
            }

            $this->import->forceFill([
                'base_shipping_cost' => $shipping['cost'],
                'shipping_currency' => $shipping['currency'],
                'shipping_min_days' => $shipping['min_days'],
                'shipping_max_days' => $shipping['max_days'],
                'shipping_company' => $shipping['company'],
                'shipping_tracking' => $shipping['tracking'],
                'shipping_synced_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            Log::channel('aliexpress')->warning("Non-fatal shipping refresh skipped for import ID: {$this->import->id}. Error: ".$e->getMessage());
        }
    }

    /**
     * Atomically record progress into sync_runs when dispatched from a tracked bulk run.
     */
    protected function recordSyncRunProgress(bool $succeeded): void
    {
        if (! $this->syncRunId) {
            return;
        }

        try {
            DB::transaction(function () use ($succeeded) {
                $run = SyncRun::where('id', $this->syncRunId)->lockForUpdate()->first();
                if (! $run) {
                    return;
                }

                $stats = is_array($run->statistics) ? $run->statistics : [];
                $meta = is_array($run->metadata) ? $run->metadata : [];
                $total = (int) ($meta['total_products'] ?? $stats['scanned'] ?? 0);

                $stats['processed'] = (int) ($stats['processed'] ?? 0) + 1;
                if ($succeeded) {
                    $stats['success'] = (int) ($stats['success'] ?? 0) + 1;
                } else {
                    $stats['failed'] = (int) ($stats['failed'] ?? 0) + 1;
                    $stats['errors_count'] = (int) ($stats['errors_count'] ?? 0) + 1;
                }

                $update = [
                    'statistics' => $stats,
                    'heartbeat_at' => now(),
                ];

                if ($total > 0 && $stats['processed'] >= $total) {
                    $update['status'] = 'COMPLETED';
                    $update['completed_at'] = now();
                }

                $run->update($update);
            });
        } catch (Throwable $e) {
            Log::channel('aliexpress')->warning('Failed to update SyncRun progress: '.$e->getMessage());
        }
    }
}
