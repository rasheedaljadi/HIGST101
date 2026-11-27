<?php

namespace Webkul\Admin\DataGrids\Sales;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;

class QuotationDataGrid extends DataGrid
{
    /**
     * Prepare query builder.
     *
     * @return Builder
     */
    public function prepareQueryBuilder()
    {
        $queryBuilder = DB::table('quotations')
            ->select(
                'quotations.id as id',
                'quotations.quotation_number as quotation_number',
                'quotations.customer_name as customer_name',
                'quotations.customer_phone as customer_phone',
                'quotations.status as status',
                'quotations.currency_code as currency_code',
                'quotations.grand_total as grand_total',
                'quotations.valid_until as valid_until',
                'quotations.created_at as created_at'
            );

        $this->addFilter('quotation_number', 'quotations.quotation_number');
        $this->addFilter('customer_name', 'quotations.customer_name');
        $this->addFilter('status', 'quotations.status');
        $this->addFilter('grand_total', 'quotations.grand_total');
        $this->addFilter('valid_until', 'quotations.valid_until');
        $this->addFilter('created_at', 'quotations.created_at');

        return $queryBuilder;
    }

    /**
     * Add columns.
     *
     * @return void
     */
    public function prepareColumns()
    {
        $this->addColumn([
            'index' => 'quotation_number',
            'label' => 'رقم العرض',
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
        ]);

        $this->addColumn([
            'index' => 'customer_name',
            'label' => 'اسم العميل',
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
        ]);

        $this->addColumn([
            'index' => 'customer_phone',
            'label' => 'رقم الهاتف',
            'type' => 'string',
            'searchable' => true,
            'filterable' => false,
            'sortable' => false,
        ]);

        $this->addColumn([
            'index' => 'grand_total',
            'label' => 'المبلغ الإجمالي',
            'type' => 'string',
            'searchable' => false,
            'filterable' => true,
            'sortable' => true,
            'closure' => function ($row) {
                return core()->formatPrice($row->grand_total, $row->currency_code);
            },
        ]);

        $this->addColumn([
            'index' => 'status',
            'label' => 'الحالة',
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
            'closure' => function ($row) {
                switch ($row->status) {
                    case 'accepted':
                        return '<span class="badge badge-md badge-success">تم القبول</span>';
                    case 'rejected':
                        return '<span class="badge badge-md badge-danger">مرفوض</span>';
                    case 'converted':
                        return '<span class="badge badge-md badge-primary">تم التحويل لطلب</span>';
                    case 'expired':
                        return '<span class="badge badge-md badge-dark">منتهي الصلاحية</span>';
                    case 'draft':
                        return '<span class="badge badge-md badge-secondary">مسودة</span>';
                    default:
                        return '<span class="badge badge-md badge-warning">قيد المراجعة</span>';
                }
            },
        ]);

        $this->addColumn([
            'index' => 'valid_until',
            'label' => 'صالح حتى',
            'type' => 'date',
            'searchable' => false,
            'filterable' => true,
            'filterable_type' => 'date_range',
            'sortable' => true,
            'closure' => function ($row) {
                return $row->valid_until ? core()->formatDate($row->valid_until, 'Y-m-d') : '-';
            },
        ]);

        $this->addColumn([
            'index' => 'created_at',
            'label' => 'تاريخ الإنشاء',
            'type' => 'date',
            'searchable' => false,
            'filterable' => true,
            'filterable_type' => 'date_range',
            'sortable' => true,
            'closure' => function ($row) {
                return core()->formatDate($row->created_at, 'Y-m-d H:i');
            },
        ]);
    }

    /**
     * Prepare actions.
     *
     * @return void
     */
    public function prepareActions()
    {
        $this->addAction([
            'icon' => 'icon-view',
            'title' => 'عرض التفاصيل',
            'method' => 'GET',
            'url' => function ($row) {
                return route('admin.sales.quotations.view', $row->id);
            },
        ]);

        $this->addAction([
            'icon' => 'icon-edit',
            'title' => 'تعديل',
            'method' => 'GET',
            'url' => function ($row) {
                return route('admin.sales.quotations.edit', $row->id);
            },
        ]);

        $this->addAction([
            'icon' => 'icon-printer',
            'title' => 'طباعة / تحميل PDF',
            'method' => 'GET',
            'url' => function ($row) {
                return route('admin.sales.quotations.print', $row->id);
            },
        ]);

        $this->addAction([
            'icon' => 'icon-delete',
            'title' => 'حذف',
            'method' => 'POST',
            'url' => function ($row) {
                return route('admin.sales.quotations.delete', $row->id);
            },
        ]);
    }
}
