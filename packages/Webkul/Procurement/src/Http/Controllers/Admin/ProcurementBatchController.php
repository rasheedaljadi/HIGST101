<?php

namespace Webkul\Procurement\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Webkul\Procurement\DataGrids\ProcurementBatchDataGrid;
use Webkul\Procurement\Http\Controllers\Admin\Concerns\AuthorizesProcurementActions;
use Webkul\Procurement\Models\ExternalPlatformOrder;
use Webkul\Procurement\Models\ProcurementAuditLog;
use Webkul\Procurement\Models\ProcurementBatch;
use Webkul\Procurement\Models\ProcurementDemand;
use Webkul\Procurement\Models\SupplierPurchaseOrder;
use Webkul\Procurement\Models\SupplierPurchaseOrderItem;
use Webkul\Procurement\Security\ProcurementAcl;
use Webkul\Procurement\Services\ProcurementBatchService;
use Webkul\Procurement\Services\ProcurementSubmitService;

class ProcurementBatchController extends Controller
{
    use AuthorizesProcurementActions;

    public function __construct(
        protected ProcurementBatchService $batchService,
        protected ProcurementSubmitService $submitService
    ) {}

    public function index(Request $request)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_VIEW);

        if ($request->ajax()) {
            return datagrid(ProcurementBatchDataGrid::class)->process();
        }

        $counts = [
            'all' => ProcurementBatch::count(),
            'ready_for_review' => ProcurementBatch::where('state', 'ready_for_review')->count(),
            'approved' => ProcurementBatch::where('state', 'approved')->count(),
            'awaiting_manual_payment' => ProcurementBatch::where('state', 'awaiting_manual_payment')->count(),
            'cost_variance_review' => ProcurementBatch::where('state', 'cost_variance_review')->count(),
            'completed' => ProcurementBatch::where('state', 'completed')->count(),
        ];

        return view('procurement::admin.batches.index', compact('counts'));
    }

    public function create()
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_CREATE);

        $openDemands = $this->batchService->getOpenDemandsQuery()->with(['order', 'orderItem'])->get();

        return view('procurement::admin.batches.create', compact('openDemands'));
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_CREATE);

        $demandIds = $request->input('demand_ids', []);
        $preview = $this->batchService->previewBatch($demandIds);

        return response()->json($preview);
    }

    public function store(Request $request)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_CREATE);

        $request->validate([
            'demand_ids' => 'required|array|min:1',
            'demand_ids.*' => 'integer|exists:procurement_demands,id',
        ]);

        try {
            $batch = $this->batchService->createBatch($request->input('demand_ids'), $this->resolveAdminActorId());

            session()->flash('success', trans('procurement::app.messages.batch-created-success', ['number' => $batch->batch_number]));

            return redirect()->route('admin.procurement.batches.view', $batch->id);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back()->withInput();
        }
    }

    public function view(int $id)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_VIEW);

        $batch = ProcurementBatch::with([
            'demands.order',
            'supplierOrders.items.allocations.demand.order',
            'supplierOrders.platformOrders',
            'costSnapshots',
            'creator',
            'reviewer',
            'approver',
        ])->findOrFail($id);

        return view('procurement::admin.batches.view', compact('batch'));
    }

    public function approve(int $id, Request $request)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_APPROVE);

        try {
            $batch = $this->batchService->approveBatch($id, $this->resolveAdminActorId(), $request->input('notes'));

            session()->flash('success', trans('procurement::app.messages.batch-approved-success'));

            return redirect()->route('admin.procurement.batches.view', $batch->id);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }

    public function reject(int $id, Request $request)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_APPROVE);

        $request->validate([
            'reason' => 'required|string|min:3',
        ]);

        try {
            $batch = $this->batchService->rejectBatch($id, $this->resolveAdminActorId(), $request->input('reason'));

            session()->flash('success', 'تم إلغاء الدفعة وإعادة كافة الطلبات إلى شاشة احتياجات الشراء ومرحلة التجميع بنجاح.');

            return redirect()->route('admin.procurement.batches.index');
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }

    public function submit(int $id)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_SUBMIT);

        try {
            $batch = $this->submitService->submitBatch($id, $this->resolveAdminActorId());

            if ($batch->state === ProcurementBatch::STATE_PARTIALLY_SUBMITTED) {
                session()->flash('warning', 'تم إرسال بعض أوامر الشراء بنجاح إلى علي إكسبرس، بينما تعذر إرسال أوامر أخرى. يرجى مراجعة تفاصيل الأوامر أدناه.');
            } else {
                session()->flash('success', trans('procurement::app.messages.batch-submitted-success'));
            }

            return redirect()->route('admin.procurement.batches.view', $batch->id);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }

    public function removeSupplierOrder(int $batchId, int $spoId)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_APPROVE);

        try {
            $batch = $this->batchService->removeSupplierOrderFromBatch($batchId, $spoId, $this->resolveAdminActorId());

            session()->flash('success', 'تمت إزالة أمر المورد من الدفعة بنجاح وإعادة المنتجات إلى شاشة احتياجات الشراء.');

            return redirect()->route('admin.procurement.batches.view', $batch->id);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }

    public function removeItem(int $batchId, int $itemId)
    {
        $this->authorizeProcurementAction(ProcurementAcl::PERMISSION_BATCH_APPROVE);

        try {
            $redirectIndex = false;

            DB::transaction(function () use ($batchId, $itemId, &$redirectIndex) {
                $batch = ProcurementBatch::lockForUpdate()->findOrFail($batchId);

                $item = SupplierPurchaseOrderItem::with(['allocations', 'purchaseOrder.platformOrders'])
                    ->where('id', $itemId)
                    ->firstOrFail();

                $spo = $item->purchaseOrder;
                if (! $spo || (int) $spo->batch_id !== (int) $batch->id) {
                    throw new \DomainException('هذا المنتج لا ينتمي إلى هذه الدفعة.');
                }

                $hasLiveOrder = $spo->platformOrders
                    ->whereNotNull('external_order_id')
                    ->where('external_order_id', '!=', '')
                    ->where('normalized_status', '!=', ExternalPlatformOrder::STATUS_SUBMISSION_FAILED)
                    ->isNotEmpty();

                if ($hasLiveOrder) {
                    throw new \DomainException('لا يمكن إزالة منتج من أمر شراء تم إرساله بالفعل إلى علي إكسبرس.');
                }

                foreach ($item->allocations as $alloc) {
                    $demand = ProcurementDemand::lockForUpdate()->find($alloc->procurement_demand_id);
                    if ($demand) {
                        $newBatched = max(0, (int) $demand->qty_batched - (int) $alloc->qty_allocated);
                        $updates = ['qty_batched' => $newBatched];
                        if ($newBatched === 0 && $demand->state === ProcurementDemand::STATE_BATCHED) {
                            $updates['state'] = ProcurementDemand::STATE_OPEN_FOR_BATCHING;
                        }
                        $demand->update($updates);
                    }

                    DB::table('procurement_batch_demands')
                        ->where('procurement_batch_id', $batch->id)
                        ->where('procurement_demand_id', $alloc->procurement_demand_id)
                        ->update(['state' => 'released', 'updated_at' => now()]);

                    $alloc->delete();
                }

                $removedSku = $item->supplier_sku_id;
                $item->delete();

                $remainingItems = $spo->items()->get();
                if ($remainingItems->isEmpty()) {
                    $spo->update([
                        'state' => SupplierPurchaseOrder::STATE_CANCELLED,
                        'expected_items_total' => 0,
                        'expected_total' => 0,
                    ]);
                } else {
                    $itemsTotal = (float) $remainingItems->sum(fn ($i) => $i->qty_ordered * $i->expected_unit_cost);
                    $spo->update([
                        'expected_items_total' => $itemsTotal,
                        'expected_total' => $itemsTotal + (float) $spo->expected_shipping_total,
                    ]);
                }

                $activeSpos = $batch->supplierOrders()
                    ->where('state', '!=', SupplierPurchaseOrder::STATE_CANCELLED)
                    ->get();

                if ($activeSpos->isEmpty()) {
                    $batch->update([
                        'state' => ProcurementBatch::STATE_CANCELLED,
                        'expected_total_cost' => 0,
                        'rejection_reason' => 'تمت إزالة كافة المنتجات من الدفعة وإعادتها لاحتياجات الشراء',
                    ]);
                    $redirectIndex = true;
                } else {
                    $batchTotal = (float) $activeSpos->sum('expected_total');
                    $batchUpdates = ['expected_total_cost' => $batchTotal];
                    if ($batch->state === ProcurementBatch::STATE_EXCEPTION) {
                        $batchUpdates['state'] = ProcurementBatch::STATE_READY_FOR_REVIEW;
                        $batchUpdates['rejection_reason'] = null;
                    }
                    $batch->update($batchUpdates);
                }

                ProcurementAuditLog::create([
                    'auditable_type' => ProcurementBatch::class,
                    'auditable_id' => $batch->id,
                    'action' => 'batch_item_removed',
                    'actor_id' => $this->resolveAdminActorId(),
                    'actor_type' => 'admin',
                    'details' => ['removed_item_id' => $itemId, 'removed_sku' => $removedSku],
                ]);
            });

            if ($redirectIndex) {
                session()->flash('success', 'تمت إزالة آخر منتج من الدفعة وإلغاؤها وإعادة جميع الطلبات إلى احتياجات الشراء.');

                return redirect()->route('admin.procurement.batches.index');
            }

            session()->flash('success', 'تمت إزالة المنتج المتعثر من الدفعة بنجاح وإعادته إلى احتياجات الشراء. يمكنك الآن اعتماد الدفعة وإرسال باقي المنتجات.');

            return redirect()->route('admin.procurement.batches.view', $batchId);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->back();
        }
    }
}
