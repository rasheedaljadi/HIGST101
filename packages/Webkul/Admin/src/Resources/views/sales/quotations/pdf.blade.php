<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html
    lang="ar"
    dir="rtl"
>
    <head>
        <meta http-equiv="Cache-control" content="no-cache">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

        <style type="text/css">
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
                font-family: "DejaVu Sans", sans-serif;
            }

            body {
                font-size: 10px;
                color: #1E293B;
                line-height: 1.45;
                font-family: "DejaVu Sans", sans-serif;
                direction: rtl;
            }

            b, th {
                font-family: "DejaVu Sans", sans-serif;
                font-weight: bold;
            }

            .page-content {
                padding: 18px;
            }

            .header-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 18px;
                border-bottom: 2.5px solid #1E3A8A;
                padding-bottom: 14px;
            }

            .header-table td {
                vertical-align: middle;
                border: none;
            }

            .quotation-badge {
                display: inline-block;
                background-color: #EEF2FF;
                color: #1E3A8A;
                font-size: 10px;
                font-weight: bold;
                padding: 3px 8px;
                border-radius: 4px;
                margin-bottom: 4px;
            }

            .quotation-title {
                font-size: 22px;
                color: #1E3A8A;
                font-weight: bold;
                letter-spacing: 0.5px;
            }

            .quotation-number {
                font-size: 13px;
                color: #334155;
                font-weight: bold;
                margin-top: 3px;
            }

            .info-box {
                width: 100%;
                margin-bottom: 16px;
                border-collapse: separate;
                border-spacing: 8px 0;
            }

            .info-box td {
                vertical-align: top;
                padding: 10px 14px;
                background-color: #F8FAFC;
                border: 1px solid #E2E8F0;
                border-radius: 6px;
                font-size: 9.5px;
            }

            .info-box .box-title {
                font-size: 11px;
                font-weight: bold;
                color: #1E3A8A;
                border-bottom: 1.5px solid #CBD5E1;
                padding-bottom: 5px;
                margin-bottom: 8px;
            }

            .info-box p {
                margin-bottom: 4px;
            }

            table.items-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 16px;
            }

            table.items-table thead th {
                background-color: #1E3A8A;
                color: #FFFFFF;
                padding: 8px;
                font-size: 9.5px;
                border: 1px solid #1E3A8A;
                text-align: center;
            }

            table.items-table thead th.text-start {
                text-align: right;
            }

            table.items-table tbody td {
                padding: 8px;
                border: 1px solid #E2E8F0;
                font-size: 9px;
                vertical-align: middle;
            }

            table.items-table tbody td.text-start {
                text-align: right;
            }

            table.items-table tbody td.text-center {
                text-align: center;
            }

            table.items-table tbody tr:nth-child(even) {
                background-color: #FAFAFA;
            }

            .item-image {
                width: 38px;
                height: 38px;
                object-fit: cover;
                border-radius: 4px;
                border: 1px solid #CBD5E1;
            }

            .variant-badge {
                display: inline-block;
                background-color: #E0E7FF;
                color: #3730A3;
                padding: 1.5px 5px;
                font-size: 8px;
                border-radius: 3px;
                margin-top: 2px;
                margin-left: 3px;
            }

            .totals-table {
                width: 300px;
                border-collapse: collapse;
                border: 1px solid #CBD5E1;
                background-color: #F8FAFC;
                border-radius: 6px;
                overflow: hidden;
            }

            .totals-table td {
                padding: 6px 12px;
                border-bottom: 1px solid #E2E8F0;
                font-size: 9.5px;
            }

            .totals-table td:nth-child(2) {
                text-align: left;
                font-weight: bold;
            }

            .grand-total-row td {
                background-color: #1E3A8A;
                color: #FFFFFF;
                font-weight: bold;
                font-size: 11.5px;
                border: none;
                padding: 8px 12px;
            }

            .terms-box {
                border: 1px solid #E2E8F0;
                background-color: #F8FAFC;
                padding: 12px;
                border-radius: 6px;
                margin-bottom: 18px;
                font-size: 9px;
            }

            .terms-box b {
                color: #1E3A8A;
                font-size: 10px;
                display: block;
                margin-bottom: 4px;
            }

            .signature-table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 25px;
            }

            .signature-table td {
                width: 50%;
                text-align: center;
                vertical-align: top;
                border: none;
                padding: 10px;
            }

            .signature-line {
                border-bottom: 1.5px dashed #94A3B8;
                width: 75%;
                margin: 45px auto 6px auto;
            }
        </style>
    </head>

    @php
        $logoBase64 = null;
        $customLogo = core()->getConfigData('sales.invoice_settings.pdf_print_outs.logo');

        if ($customLogo) {
            try {
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($customLogo)) {
                    $logoBase64 = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($customLogo));
                }
            } catch (\Throwable $e) {}
        }

        if (! $logoBase64) {
            $channelLogo = core()->getCurrentChannel()?->logo_path;
            if ($channelLogo) {
                try {
                    if (\Illuminate\Support\Facades\Storage::disk('public')->exists($channelLogo)) {
                        $logoBase64 = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($channelLogo));
                    }
                } catch (\Throwable $e) {}
            }
        }

        if (! $logoBase64) {
            $higestLogoPaths = [
                base_path('packages/Webkul/Shop/src/Resources/assets/images/logo.png'),
                public_path('themes/shop/default/build/assets/logo.png'),
                base_path('packages/Webkul/Admin/src/Resources/assets/images/logo.png'),
                public_path('images/logo.png'),
            ];
            foreach ($higestLogoPaths as $path) {
                if (file_exists($path)) {
                    $logoBase64 = base64_encode(file_get_contents($path));
                    break;
                }
            }
        }

        $currencyName = $quotation->currency_code === 'YER' ? 'ريال يمني' : ($quotation->currency_code === 'SAR' ? 'ريال سعودي' : ($quotation->currency_code === 'USD' ? 'دولار أمريكي' : $quotation->currency_code));
    @endphp

    <body dir="rtl">
        <div class="page-content">
            
            <!-- Header Table: 3 columns (Logo on right, Centered title, Details on left) -->
            <table class="header-table">
                <tr>
                    <!-- Logo & Store Details (Right in RTL) -->
                    <td style="width: 33%; text-align: right; vertical-align: top;">
                        @if ($logoBase64)
                            <img src="data:image/png;base64,{{ $logoBase64 }}" width="125" style="width: 125px; max-height: 50px;" alt="{{ config('app.name') }}"/>
                        @else
                            <h2 style="color: #1E3A8A; font-size: 20px; font-weight: bold; margin: 0;">{{ config('app.name', 'HIGEST') }}</h2>
                        @endif

                        <div style="margin-top: 6px; font-size: 8.5px; color: #475569; line-height: 1.45;">
                            <p><b>{{ core()->getConfigData('sales.shipping.origin.store_name') ?? config('app.name', 'متجر هايست للتجارة الإلكترونية') }}</b></p>
                            @if (core()->getConfigData('sales.shipping.origin.address1'))
                                <p>{{ core()->getConfigData('sales.shipping.origin.address1') }} {{ core()->getConfigData('sales.shipping.origin.city') }}</p>
                            @endif
                            <p>هاتف التواصل: {{ core()->getConfigData('sales.shipping.origin.contact') ?? '777888999' }}</p>
                        </div>
                    </td>

                    <!-- Centered Title "عرض سعر" between Logo and Left Info -->
                    <td style="width: 34%; text-align: center; vertical-align: middle;">
                        <div style="font-size: 25px; font-weight: bold; color: #1E3A8A; letter-spacing: 0.5px; line-height: 1.2;">
                            عرض سعر
                        </div>
                        <div style="margin-top: 4px;">
                            <span class="quotation-badge">وثيقة عرض سعر معتمدة</span>
                        </div>
                    </td>

                    <!-- Quotation Meta (Left in RTL) -->
                    <td style="width: 33%; text-align: left; vertical-align: top;">
                        <div style="font-size: 13px; font-weight: bold; color: #1E3A8A; margin-bottom: 4px;">
                            رقم: #{{ $quotation->quotation_number }}
                        </div>
                        <div style="font-size: 8.5px; color: #475569; line-height: 1.45;">
                            <p><b>تاريخ الإصدار:</b> {{ core()->formatDate($quotation->created_at, 'd-m-Y') }}</p>
                            @if ($quotation->valid_until)
                                <p><b>تاريخ انتهاء الصلاحية:</b> {{ core()->formatDate($quotation->valid_until, 'd-m-Y') }}</p>
                            @endif
                            <p><b>العملة المعتمدة:</b> {{ $currencyName }} ({{ $quotation->currency_code }})</p>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Customer & Document Information Box -->
            <table class="info-box">
                <tr>
                    <td style="width: 50%;">
                        <div class="box-title">بيانات العميل والجهة المستفيدة</div>
                        <p><b>اسم العميل / الجهة:</b> {{ $quotation->customer_name }}</p>
                        @if ($quotation->customer_company)
                            <p><b>الشركة / المؤسسة:</b> {{ $quotation->customer_company }}</p>
                        @endif
                        @if ($quotation->customer_phone)
                            <p><b>الهاتف / الواتساب:</b> {{ $quotation->customer_phone }}</p>
                        @endif
                        @if ($quotation->customer_email)
                            <p><b>البريد الإلكتروني:</b> {{ $quotation->customer_email }}</p>
                        @endif
                        @if ($quotation->customer_address)
                            <p><b>العنوان:</b> {{ $quotation->customer_address }}</p>
                        @endif
                    </td>

                    <td style="width: 50%;">
                        <div class="box-title">محددات وتفاصيل العرض</div>
                        <p><b>مرجع العرض:</b> #{{ $quotation->quotation_number }}</p>
                        <p><b>حالة الاعتماد:</b> 
                            @php
                                $statusLabels = [
                                    'draft'     => 'مسودة مبدئية',
                                    'sent'      => 'مرسل للعميل',
                                    'accepted'  => 'معتمد ومقبول رسمياً',
                                    'rejected'  => 'مرفوض',
                                    'expired'   => 'منتهي الصلاحية',
                                    'converted' => 'تم تحويله لطلب مبيعات معتمد',
                                ];
                            @endphp
                            {{ $statusLabels[$quotation->status] ?? $quotation->status }}
                        </p>
                        <p><b>مسؤول العرض / المُعدّ:</b> {{ $quotation->user?->name ?? 'إدارة المبيعات والتسويق' }}</p>
                        <p><b>قناة المتجر:</b> {{ $quotation->channel?->name ?? 'المتجر الرئيسي' }}</p>
                    </td>
                </tr>
            </table>

            <!-- Items Table -->
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 25px;">م</th>
                        <th style="width: 45px;">الصورة</th>
                        <th class="text-start">المنتج والتفاصيل والمواصفات</th>
                        <th style="width: 80px;">السعر</th>
                        <th style="width: 40px;">الكمية</th>
                        <th style="width: 60px;">الخصم</th>
                        <th style="width: 85px;">المجموع الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($quotation->items as $index => $item)
                        @php
                            $cleanName = trim(preg_replace('/[\x{FFFD}\x{0000}-\x{001F}\x{007F}]/u', '', $item->name ?? ''));
                            $cleanDesc = trim(preg_replace('/[\x{FFFD}\x{0000}-\x{001F}\x{007F}]/u', '', $item->description ?? ''));
                            // If description has only question marks or punctuation or matches sku, do not show it
                            if (preg_replace('/[^a-zA-Z0-9\p{Arabic}]/u', '', $cleanDesc) === '' || $cleanDesc === $item->sku) {
                                $cleanDesc = '';
                            }
                        @endphp
                        <tr>
                            <td class="text-center">{{ $index + 1 }}</td>
                            <td class="text-center">
                                @if (!empty($item->image_url))
                                    <img src="{{ $item->image_url }}" class="item-image" alt="منتج">
                                @else
                                    <span style="color:#94a3b8; font-size: 8px;">بدون صورة</span>
                                @endif
                            </td>
                            <td class="text-start">
                                <b>{{ $cleanName }}</b>
                                <div style="color: #64748B; font-size: 8px; margin-top: 1px;">
                                    رمز SKU: {{ $item->sku }}
                                </div>

                                <!-- Variants / Attributes -->
                                @if (!empty($item->additional['attributes']))
                                    <div style="margin-top: 2px;">
                                        @foreach ($item->additional['attributes'] as $att)
                                            @php
                                                $attName = trim(preg_replace('/[\x{FFFD}\x{0000}-\x{001F}\x{007F}]/u', '', $att['attribute_name'] ?? ''));
                                                $optLabel = trim(preg_replace('/[\x{FFFD}\x{0000}-\x{001F}\x{007F}]/u', '', $att['option_label'] ?? ''));
                                            @endphp
                                            @if ($attName || $optLabel)
                                                <span class="variant-badge">
                                                    {{ $attName }}: {{ $optLabel }}
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif

                                @if (!empty($cleanDesc))
                                    <div style="color: #475569; font-size: 8px; margin-top: 2px;">
                                        ملاحظة: {{ $cleanDesc }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-center">
                                {{ core()->formatPrice($item->custom_price, $quotation->currency_code) }}
                            </td>
                            <td class="text-center">
                                <b>{{ $item->qty }}</b>
                            </td>
                            <td class="text-center">
                                {{ core()->formatPrice($item->discount_amount, $quotation->currency_code) }}
                            </td>
                            <td class="text-center font-bold">
                                <b>{{ core()->formatPrice($item->total, $quotation->currency_code) }}</b>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <!-- Summary Table and Terms -->
            <table style="width: 100%; border: none; margin-bottom: 16px;">
                <tr>
                    <!-- Terms on the Right in RTL -->
                    <td style="width: 55%; vertical-align: top; border: none; padding-left: 14px;">
                        @if ($quotation->notes || $quotation->payment_terms || $quotation->delivery_terms)
                            <div class="terms-box">
                                @if ($quotation->payment_terms)
                                    <b>شروط وطرق الدفع المقترحة:</b>
                                    <p style="margin-bottom: 6px;">{{ $quotation->payment_terms }}</p>
                                @endif

                                @if ($quotation->delivery_terms)
                                    <b>شروط الشحن والتسليم:</b>
                                    <p style="margin-bottom: 6px;">{{ $quotation->delivery_terms }}</p>
                                @endif

                                @if ($quotation->notes)
                                    <b>ملاحظات إضافية للعرض:</b>
                                    <p>{{ $quotation->notes }}</p>
                                @endif
                            </div>
                        @endif
                    </td>

                    <!-- Financial Summary on the Left in RTL -->
                    <td style="width: 45%; vertical-align: top; border: none; text-align: left;">
                        <table class="totals-table" style="display: inline-table;">
                            <tr>
                                <td>المجموع الفرعي للبنود:</td>
                                <td>{{ core()->formatPrice($quotation->subtotal, $quotation->currency_code) }}</td>
                            </tr>

                            @if ($quotation->discount_amount > 0)
                                <tr>
                                    <td>الخصم الممنوح:</td>
                                    <td>-{{ core()->formatPrice($quotation->discount_amount, $quotation->currency_code) }}</td>
                                </tr>
                            @endif

                            @if ($quotation->shipping_amount > 0)
                                <tr>
                                    <td>تكلفة الشحن والتوصيل:</td>
                                    <td>{{ core()->formatPrice($quotation->shipping_amount, $quotation->currency_code) }}</td>
                                </tr>
                            @endif

                            @if ($quotation->tax_amount > 0)
                                <tr>
                                    <td>مبلغ الضريبة:</td>
                                    <td>{{ core()->formatPrice($quotation->tax_amount, $quotation->currency_code) }}</td>
                                </tr>
                            @endif

                            <tr class="grand-total-row">
                                <td>المبلغ الإجمالي المستحق:</td>
                                <td>{{ core()->formatPrice($quotation->grand_total, $quotation->currency_code) }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- Formal Stamp and Signature Section -->
            <table class="signature-table">
                <tr>
                    <td>
                        <p><b>الختم والتوقيع المعتمد (الجهة المصدرة)</b></p>
                        <p style="color: #64748B; font-size: 8px;">إدارة المبيعات والتوريدات — {{ config('app.name', 'هايست') }}</p>
                        <div class="signature-line"></div>
                        <p style="color: #94A3B8; font-size: 8px;">التاريخ والختم الرسمي للمؤسسة</p>
                    </td>

                    <td>
                        <p><b>اعتماد وموافقة العميل المستفيد</b></p>
                        <p style="color: #64748B; font-size: 8px;">{{ $quotation->customer_name }}</p>
                        <div class="signature-line"></div>
                        <p style="color: #94A3B8; font-size: 8px;">التوقيع وتاريخ الاعتماد</p>
                    </td>
                </tr>
            </table>

        </div>
    </body>
</html>
