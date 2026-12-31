<?php

namespace App\Http\Controllers\AliExpress;

use App\Http\Controllers\Controller;
use App\Jobs\AliExpress\SyncProductJob;
use App\Models\AliExpressProductImport;
use App\Services\AliExpress\AliExpressProductSyncer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\ResponseCache\Facades\ResponseCache;
use Throwable;
use Webkul\Fulfillment\Models\SyncRun;
use Webkul\Fulfillment\Services\Application\InboxEventProcessor;
use Webkul\Fulfillment\Services\Application\OutboxEventProcessor;

class AliExpressSyncController extends Controller
{
    /**
     * Render the Synchronization Management page.
     */
    public function index(Request $request): View
    {
        $search = $request->query('search', '');

        // 1. Paginated imports (Only active catalog products)
        $query = AliExpressProductImport::whereNotNull('product_id')
            ->whereHas('product')
            ->with('product')
            ->orderBy('id', 'desc');

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('aliexpress_product_id', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('product_id', $search);
            });
        }

        $imports = $query->paginate(15, ['*'], 'imports_page')->withQueryString();

        // Calculate statistics for the LAST sync session of active catalog products
        $latestImport = AliExpressProductImport::whereNotNull('product_id')
            ->whereHas('product')
            ->orderBy('updated_at', 'desc')
            ->first();

        if ($latestImport) {
            $latestTime = $latestImport->updated_at;
            $threshold = $latestTime->copy()->subMinutes(10);

            $lastSyncImports = AliExpressProductImport::whereNotNull('product_id')
                ->whereHas('product')
                ->where('updated_at', '>=', $threshold)
                ->get();

            $totalCount = $lastSyncImports->count();
            $successCount = $lastSyncImports->where('status', 'success')->count();
            $failedCount = $lastSyncImports->where('status', 'failed')->count();
        } else {
            $totalCount = 0;
            $successCount = 0;
            $failedCount = 0;
        }

        // 2. Paginated Sync Runs logs (Sprint 2)
        $syncRuns = SyncRun::orderBy('created_at', 'desc')
            ->paginate(10, ['*'], 'runs_page')
            ->withQueryString();

        // 3. Paginated Outbox Events (Sprint 2)
        $outboxEvents = DB::table('domain_outbox_events')
            ->orderBy('id', 'desc')
            ->paginate(10, ['*'], 'outbox_page')
            ->withQueryString();

        // Fetch latest error message details for outbox events on this page
        $outboxIds = $outboxEvents->pluck('id')->toArray();
        $outboxErrors = [];
        if (! empty($outboxIds)) {
            $attempts = DB::table('domain_outbox_event_attempts')
                ->whereIn('outbox_event_id', $outboxIds)
                ->orderBy('id', 'desc')
                ->get()
                ->groupBy('outbox_event_id');
            foreach ($attempts as $outboxId => $group) {
                $outboxErrors[$outboxId] = $group->first()->error_message;
            }
        }

        // 4. Paginated Inbox Events (Sprint 2)
        $inboxEvents = DB::table('external_inbox_events')
            ->orderBy('id', 'desc')
            ->paginate(10, ['*'], 'inbox_page')
            ->withQueryString();

        return view('aliexpress.sync', [
            'imports' => $imports,
            'search' => $search,
            'totalCount' => $totalCount,
            'successCount' => $successCount,
            'failedCount' => $failedCount,
            'syncRuns' => $syncRuns,
            'outboxEvents' => $outboxEvents,
            'outboxErrors' => $outboxErrors,
            'inboxEvents' => $inboxEvents,
        ]);
    }

    /**
     * Run synchronization for a single product import record.
     */
    public function runSingle(int $id, AliExpressProductSyncer $syncer): JsonResponse
    {
        try {
            $import = AliExpressProductImport::findOrFail($id);

            $syncer->sync($import);

            // Reload import to get updated values
            $import->refresh();

            try {
                if (class_exists(ResponseCache::class)) {
                    ResponseCache::clear();
                }
            } catch (Throwable $e) {
                // Ignore silent cache clear errors
            }

            return response()->json([
                'success' => true,
                'message' => 'تمت المزامنة بنجاح.',
                'status' => $import->status,
                'updated_at' => $import->updated_at->diffForHumans(),
                'error' => null,
            ]);
        } catch (Throwable $e) {
            Log::channel('aliexpress')->error('AliExpress manual sync failed', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            $import = AliExpressProductImport::find($id);
            $errorMessage = $import ? ($import->error ?? $e->getMessage()) : $e->getMessage();

            if (
                str_contains(strtolower($errorMessage), 'local rate limiter')
                || str_contains(strtolower($errorMessage), 'maximum 50 calls per minute')
                || str_contains(strtolower($errorMessage), 'maximum 60 calls per minute')
            ) {
                $errorMessage = 'تم تجاوز الحد المؤقت لعدد الطلبات المسموح بها لعلي إكسبريس (50 طلباً في الدقيقة مع 10 طلبات كهامش أمان) لحماية الحساب من الحظر. يرجى الانتظار دقيقة واحدة ثم إعادة المحاولة.';
            } elseif (str_contains(strtolower($errorMessage), 'circuit breaker active')) {
                $errorMessage = 'تم إيقاف الاتصال بعلي إكسبريس مؤقتاً كإجراء حماية بعد تجاوز حد الاستدعاءات. يرجى الانتظار قليلاً ثم إعادة المحاولة.';
            }

            return response()->json([
                'success' => false,
                'message' => 'فشلت المزامنة: '.$errorMessage,
                'status' => 'failed',
                'updated_at' => $import ? $import->updated_at->diffForHumans() : 'الآن',
                'error' => $errorMessage,
            ], 422);
        }
    }

    /**
     * Get all syncable import IDs.
     */
    public function getAllSyncable(): JsonResponse
    {
        $ids = AliExpressProductImport::where('status', 'success')
            ->whereNotNull('product_id')
            ->whereHas('product')
            ->pluck('id');

        return response()->json([
            'ids' => $ids,
        ]);
    }

    /**
     * Start a background manual bulk sync via the server queue so it survives page refreshes.
     */
    public function startBulk(): JsonResponse
    {
        $existingRun = SyncRun::where('provider', 'aliexpress')
            ->where('status', 'RUNNING')
            ->where('started_at', '>=', now()->subHours(3))
            ->orderByDesc('started_at')
            ->first();

        if ($existingRun) {
            $meta = is_array($existingRun->metadata) ? $existingRun->metadata : [];
            $stats = is_array($existingRun->statistics) ? $existingRun->statistics : [];

            return response()->json([
                'success' => true,
                'already_running' => true,
                'run_id' => $existingRun->id,
                'total' => (int) ($meta['total_products'] ?? $stats['scanned'] ?? 0),
                'message' => 'توجد عملية مزامنة جارية بالفعل في الخلفية.',
            ]);
        }

        $imports = AliExpressProductImport::where('status', 'success')
            ->whereNotNull('product_id')
            ->whereHas('product')
            ->orderBy('id', 'asc')
            ->get();

        $total = $imports->count();
        if ($total === 0) {
            return response()->json([
                'success' => false,
                'message' => 'لا توجد منتجات صالحة للمزامنة.',
            ], 422);
        }

        $run = SyncRun::create([
            'id' => (string) Str::uuid(),
            'provider' => 'aliexpress',
            'status' => 'RUNNING',
            'lock_owner' => gethostname() ?: 'web',
            'worker_id' => (string) (auth()->guard('admin')->id() ?? 'admin'),
            'cursor' => [],
            'metadata' => [
                'mode' => 'manual_queued',
                'total_products' => $total,
            ],
            'health_snapshot' => [],
            'statistics' => [
                'scanned' => $total,
                'processed' => 0,
                'success' => 0,
                'failed' => 0,
                'errors_count' => 0,
            ],
            'started_at' => now(),
            'heartbeat_at' => now(),
        ]);

        foreach ($imports as $index => $import) {
            // Stagger by 5s per product to stay safely under 50 calls/min
            SyncProductJob::dispatch($import, $run->id)->delay(now()->addSeconds($index * 5));
        }

        return response()->json([
            'success' => true,
            'already_running' => false,
            'run_id' => $run->id,
            'total' => $total,
            'message' => "تم إطلاق مزامنة {$total} منتجاً في الخلفية بنجاح (تستمر حتى عند تحديث أو إغلاق الصفحة).",
        ]);
    }

    /**
     * Get live progress of an active or requested background manual bulk sync.
     */
    public function bulkStatus(Request $request): JsonResponse
    {
        $runId = $request->query('run_id');

        if ($runId) {
            $run = SyncRun::find($runId);
        } else {
            $run = SyncRun::where('provider', 'aliexpress')
                ->where('status', 'RUNNING')
                ->where('started_at', '>=', now()->subHours(3))
                ->orderByDesc('started_at')
                ->first();
        }

        if (! $run) {
            return response()->json([
                'active' => false,
            ]);
        }

        $meta = is_array($run->metadata) ? $run->metadata : [];
        $stats = is_array($run->statistics) ? $run->statistics : [];
        $total = (int) ($meta['total_products'] ?? $stats['scanned'] ?? 0);
        $processed = (int) ($stats['processed'] ?? 0);
        $success = (int) ($stats['success'] ?? 0);
        $failed = (int) ($stats['failed'] ?? 0);
        $percent = $total > 0 ? min(100, (int) round(($processed / $total) * 100)) : 0;

        return response()->json([
            'active' => $run->status === 'RUNNING',
            'run_id' => $run->id,
            'status' => $run->status,
            'total' => $total,
            'processed' => $processed,
            'success' => $success,
            'failed' => $failed,
            'percent' => $percent,
        ]);
    }

    /**
     * Replay a single failed/processed outbox event manually (Sprint 2).
     */
    public function replayOutbox(int $id, OutboxEventProcessor $processor): JsonResponse
    {
        try {
            DB::transaction(function () use ($id) {
                DB::table('domain_outbox_events')
                    ->where('id', $id)
                    ->update([
                        'status' => 'pending',
                        'attempts' => 0,
                    ]);
            });

            // Trigger execution immediately
            $processor->processPending();

            // Fetch the updated event status
            $event = DB::table('domain_outbox_events')->where('id', $id)->first();

            return response()->json([
                'success' => true,
                'message' => 'تمت إعادة تشغيل حدث الصادر بنجاح.',
                'status' => $event ? $event->status : 'unknown',
            ]);
        } catch (Throwable $e) {
            Log::channel('aliexpress')->error('AliExpress outbox event manual replay failed', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'فشلت إعادة تشغيل الحدث: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Replay a single failed/processed inbox event manually (Sprint 2).
     */
    public function replayInbox(int $id, InboxEventProcessor $processor): JsonResponse
    {
        try {
            DB::transaction(function () use ($id) {
                DB::table('external_inbox_events')
                    ->where('id', $id)
                    ->update([
                        'status' => 'pending',
                        'attempts' => 0,
                    ]);
            });

            // Trigger execution immediately
            $processor->processPending();

            // Fetch the updated event status
            $event = DB::table('external_inbox_events')->where('id', $id)->first();

            return response()->json([
                'success' => true,
                'message' => 'تمت إعادة معالجة حدث الوارد بنجاح.',
                'status' => $event ? $event->status : 'unknown',
            ]);
        } catch (Throwable $e) {
            Log::channel('aliexpress')->error('AliExpress inbox event manual replay failed', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'فشلت إعادة معالجة الحدث: '.$e->getMessage(),
            ], 422);
        }
    }
}
