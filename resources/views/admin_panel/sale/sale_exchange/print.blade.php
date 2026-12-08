<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suit Exchange Voucher - {{ $exchange->exchange_no }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #1e293b; background: #f1f5f9; margin: 0; padding: 20px; }
        .action-bar { max-width: 820px; margin: 0 auto 14px auto; display: flex; justify-content: space-between; align-items: center; }
        .btn-back, .btn-print { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 600; border: 1px solid #cbd5e1; cursor: pointer; }
        .btn-back { background: #fff; color: #334155; }
        .btn-print { background: #0f172a; color: #fff; border-color: #0f172a; }
        .voucher-sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
        .vch-header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
        .vch-header h2 { margin: 0 0 4px 0; font-size: 20px; }
        .vch-header p { margin: 2px 0; font-size: 12px; color: #64748b; }
        .vch-badge { display: inline-block; background: #0284c7; color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 4px; text-transform: uppercase; }
        .vch-no { font-size: 18px; font-weight: 800; margin: 6px 0 0 0; }
        .meta-grid { display: flex; justify-content: space-between; gap: 20px; margin-bottom: 20px; font-size: 13px; }
        .meta-grid p { margin: 3px 0; }
        .sec-title { font-size: 12px; font-weight: 700; text-transform: uppercase; margin: 16px 0 6px 0; color: #0f172a; border-left: 4px solid #0284c7; padding-left: 8px; }
        table.items-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 12.5px; }
        table.items-table th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        table.items-table td { border: 1px solid #e2e8f0; padding: 7px 8px; }
        .totals-box { width: 320px; margin-left: auto; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 14px; background: #f8fafc; font-size: 13px; }
        .totals-row { display: flex; justify-content: space-between; margin-bottom: 6px; }
        .totals-row.net { border-top: 2px solid #0f172a; padding-top: 8px; margin-top: 6px; font-weight: 800; font-size: 15px; }
        .sig-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 30px; margin-top: 45px; text-align: center; font-size: 12px; }
        .sig-line { border-top: 1px solid #94a3b8; padding-top: 6px; color: #475569; font-weight: 600; }
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color: #000 !important;
            }
            @page {
                size: 80mm auto !important;
                margin: 0 !important;
            }
            html, body {
                width: 80mm !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
                font-size: 10.5px !important;
                line-height: 1.25 !important;
            }
            .action-bar { display: none !important; }
            .voucher-sheet {
                width: 80mm !important;
                max-width: 80mm !important;
                margin: 0 !important;
                padding: 4px 6px !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
            }
            .vch-header {
                display: block !important;
                text-align: center !important;
                border-bottom: 1px dashed #000 !important;
                padding-bottom: 6px !important;
                margin-bottom: 6px !important;
            }
            .vch-header > div { text-align: center !important; }
            .vch-header h2 { font-size: 14px !important; margin-bottom: 2px !important; }
            .vch-header p { font-size: 9.5px !important; margin: 1px 0 !important; }
            .vch-badge {
                background: #000 !important;
                color: #fff !important;
                font-size: 9px !important;
                padding: 2px 6px !important;
                margin-top: 4px !important;
            }
            .vch-no { font-size: 12px !important; margin: 3px 0 0 0 !important; }
            .meta-grid {
                display: block !important;
                margin-bottom: 8px !important;
                padding-bottom: 6px !important;
                border-bottom: 1px dashed #000 !important;
                font-size: 10px !important;
            }
            .meta-grid > div { text-align: left !important; }
            .meta-grid p { margin: 2px 0 !important; }
            .sec-title {
                font-size: 10px !important;
                margin: 6px 0 4px 0 !important;
                padding-left: 4px !important;
                border-left: 3px solid #000 !important;
            }
            table.items-table {
                font-size: 9.5px !important;
                margin-bottom: 8px !important;
                width: 100% !important;
            }
            table.items-table th {
                background: #fff !important;
                border: none !important;
                border-top: 1px solid #000 !important;
                border-bottom: 1px solid #000 !important;
                padding: 3px 2px !important;
                font-weight: 700 !important;
            }
            table.items-table td {
                border: none !important;
                border-bottom: 1px dotted #999 !important;
                padding: 3px 2px !important;
                vertical-align: top !important;
            }
            .col-hide-thermal { display: none !important; }
            .summary-wrap {
                display: block !important;
                margin-top: 6px !important;
            }
            .remarks-box {
                width: 100% !important;
                font-size: 9.5px !important;
                margin-bottom: 6px !important;
            }
            .totals-box {
                width: 100% !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                border: none !important;
                border-top: 1px dashed #000 !important;
                border-bottom: 1px dashed #000 !important;
                background: #fff !important;
                border-radius: 0 !important;
                font-size: 10.5px !important;
            }
            .totals-row { margin-bottom: 3px !important; }
            .totals-row.net {
                border-top: 1px solid #000 !important;
                padding-top: 4px !important;
                margin-top: 4px !important;
                font-size: 12px !important;
            }
            .sig-grid {
                display: flex !important;
                justify-content: space-between !important;
                gap: 8px !important;
                margin-top: 18px !important;
                margin-bottom: 4px !important;
                font-size: 9px !important;
                page-break-inside: avoid !important;
            }
            .sig-line {
                flex: 1 !important;
                border-top: 1px solid #000 !important;
                padding-top: 3px !important;
            }
        }
    </style>
</head>
<body>
    <div class="action-bar">
        <a href="{{ route('sale.exchange.index') }}" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Exchanges</a>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('sale.exchange.create') }}" class="btn-back"><i class="fas fa-plus"></i> New Exchange</a>
            <button onclick="window.print()" class="btn-print"><i class="fas fa-print"></i> Print Voucher</button>
        </div>
    </div>

    <div class="voucher-sheet">
        <div class="vch-header">
            <div>
                <h2>{{ \App\Models\Setting::get('company_name', 'TrendHub ERP') }}</h2>
                <p>{{ \App\Models\Setting::get('company_address', '') }}</p>
                <p>Phone: {{ \App\Models\Setting::get('company_phone', '') }}</p>
            </div>
            <div style="text-align: right;">
                <span class="vch-badge">Suit Exchange Voucher</span>
                <p class="vch-no">{{ $exchange->exchange_no }}</p>
            </div>
        </div>

        <div class="meta-grid">
            <div>
                <p><strong>Customer:</strong> {{ $exchange->customer->customer_name ?? 'Walk-in Customer' }}</p>
                <p><strong>Phone:</strong> {{ $exchange->customer->mobile ?? 'N/A' }}</p>
                <p><strong>Warehouse:</strong> {{ $exchange->warehouse->warehouse_name ?? 'Default' }}</p>
            </div>
            <div style="text-align: right;">
                <p><strong>Exchange Date:</strong> {{ \Carbon\Carbon::parse($exchange->exchange_date)->format('d/m/Y') }}</p>
                <p><strong>Original Invoice:</strong> {{ $exchange->originalSale ? ('#' . $exchange->originalSale->invoice_no) : 'Direct Exchange (No Invoice)' }}</p>
                <p><strong>Replacement Invoice:</strong> #{{ $exchange->replacementSale->invoice_no ?? 'N/A' }}</p>
            </div>
        </div>

        <div class="sec-title">1. Returned Suit(s)</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th class="col-hide-thermal">#</th>
                    <th>Suit / Variant</th>
                    <th style="text-align:center;">Qty</th>
                    <th style="text-align:right;">Rate</th>
                    <th class="col-hide-thermal" style="text-align:center;">Condition</th>
                    <th style="text-align:right;">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($exchange->saleReturn->items ?? [] as $idx => $item)
                    @php
                        $v = json_decode(base64_decode($item->color ?? '', true) ?: ($item->color ?? ''), true);
                    @endphp
                    <tr>
                        <td class="col-hide-thermal">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $item->product->item_name ?? $item->product_name ?? 'Suit' }}</strong>
                            @if (is_array($v) && !empty($v['name']))
                                <br><small>{{ $v['name'] }} ({{ $v['size'] ?? '-' }} - {{ $v['color'] ?? '-' }})</small>
                            @endif
                        </td>
                        <td style="text-align:center;">{{ number_format($item->qty, 0) }}</td>
                        <td style="text-align:right;">{{ number_format($item->price, 2) }}</td>
                        <td class="col-hide-thermal" style="text-align:center;">{{ ucfirst($item->stock_condition ?? 'good') }}</td>
                        <td style="text-align:right; font-weight:700;">{{ number_format($item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="sec-title" style="border-left-color:#16a34a;">2. Replacement Suit(s)</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th class="col-hide-thermal">#</th>
                    <th>New Suit / Variant</th>
                    <th style="text-align:center;">Qty</th>
                    <th style="text-align:right;">Rate</th>
                    <th class="col-hide-thermal" style="text-align:right;">Disc</th>
                    <th style="text-align:right;">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($exchange->replacementSale->items ?? [] as $idx => $item)
                    @php
                        $v = json_decode(base64_decode($item->color ?? '', true) ?: ($item->color ?? ''), true);
                    @endphp
                    <tr>
                        <td class="col-hide-thermal">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $item->product->item_name ?? $item->product_name ?? 'Suit' }}</strong>
                            @if (is_array($v) && !empty($v['name']))
                                <br><small>{{ $v['name'] }} ({{ $v['size'] ?? '-' }} - {{ $v['color'] ?? '-' }})</small>
                            @endif
                        </td>
                        <td style="text-align:center;">{{ number_format($item->total_pieces, 0) }}</td>
                        <td style="text-align:right;">{{ number_format($item->price, 2) }}</td>
                        <td class="col-hide-thermal" style="text-align:right;">{{ number_format($item->discount_amount, 2) }}</td>
                        <td style="text-align:right; font-weight:700;">{{ number_format($item->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="summary-wrap" style="display:flex; justify-content:space-between; align-items:flex-start; margin-top:14px;">
            <div class="remarks-box" style="width:55%; font-size:12px;">
                <strong>Remarks:</strong>
                <p style="margin:4px 0; color:#475569;">{{ $exchange->remarks ?: 'None' }}</p>
            </div>
            <div class="totals-box">
                <div class="totals-row">
                    <span>Returned Total:</span>
                    <strong>Rs. {{ number_format($exchange->return_total, 2) }}</strong>
                </div>
                <div class="totals-row">
                    <span>Replacement Total:</span>
                    <strong>Rs. {{ number_format($exchange->replacement_total, 2) }}</strong>
                </div>
                <div class="totals-row net">
                    <span>Net Difference:</span>
                    <span>
                        @if ($exchange->difference_amount > 0)
                            + Rs. {{ number_format($exchange->difference_amount, 2) }} (Extra)
                        @elseif ($exchange->difference_amount < 0)
                            - Rs. {{ number_format(abs($exchange->difference_amount), 2) }} (Refund/Credit)
                        @else
                            Rs. 0.00 (Even)
                        @endif
                    </span>
                </div>
                <div class="totals-row" style="font-size:12px; color:#475569; margin-top:6px;">
                    <span>Settlement:</span>
                    <strong>{{ strtoupper(str_replace('_', ' ', $exchange->settlement_type)) }}</strong>
                </div>
                @if ($exchange->paid_amount > 0)
                    <div class="totals-row" style="color:#16a34a;">
                        <span>Extra Paid:</span>
                        <strong>Rs. {{ number_format($exchange->paid_amount, 2) }}</strong>
                    </div>
                @endif
                @if ($exchange->refund_amount > 0)
                    <div class="totals-row" style="color:#dc2626;">
                        <span>Refunded:</span>
                        <strong>Rs. {{ number_format($exchange->refund_amount, 2) }}</strong>
                    </div>
                @endif
                @if ($exchange->credit_amount > 0)
                    <div class="totals-row" style="color:#2563eb;">
                        <span>{{ $exchange->difference_amount > 0 ? 'Balance Due:' : 'Ledger Credit:' }}</span>
                        <strong>Rs. {{ number_format($exchange->credit_amount, 2) }}</strong>
                    </div>
                @endif
            </div>
        </div>

        <div class="sig-grid">
            <div class="sig-line">Prepared By</div>
            <div class="sig-line">Customer Signature</div>
            <div class="sig-line">Authorized Signature</div>
        </div>
    </div>
</body>
</html>
