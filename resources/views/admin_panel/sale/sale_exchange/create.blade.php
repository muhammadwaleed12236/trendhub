@extends('admin_panel.layout.app')

@section('content')
    <link href="{{ asset('assets/vendors/select2/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        .ex-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .ex-header {
            padding: 13px 18px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            border-radius: 10px 10px 0 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .ex-header h5 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #1e293b;
            letter-spacing: 0.3px;
        }
        .form-label {
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 4px;
        }
        .form-control, .form-select {
            border: 1.5px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            padding: 6px 10px;
            height: 38px;
        }
        .form-control:focus, .form-select:focus {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.12);
        }
        .ex-table th {
            background: #f1f5f9;
            color: #334155;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 9px 10px;
            border-bottom: 2px solid #cbd5e1;
        }
        .ex-table td {
            padding: 9px 10px;
            vertical-align: middle;
            font-size: 13px;
        }
        .select2-container .select2-selection--single {
            height: 38px !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 6px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 35px !important;
            font-size: 13px;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 36px !important;
        }
        .diff-box {
            border-radius: 10px;
            padding: 14px;
            border: 2px solid #cbd5e1;
            background: #f8fafc;
        }
        .diff-box.diff-pay {
            background: #fff7ed;
            border-color: #fb923c;
        }
        .diff-box.diff-refund {
            background: #ecfdf5;
            border-color: #10b981;
        }
        .diff-box.diff-even {
            background: #eff6ff;
            border-color: #3b82f6;
        }
    </style>

    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">

                {{-- Page Header --}}
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
                    <div>
                        <h4 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                            <i class="fas fa-exchange-alt text-info"></i> Suit Exchange Entry
                        </h4>
                        <p class="text-muted mb-0 small">Select customer's original invoice, choose suit(s) to return &amp; replacement suit(s), and settle the price difference</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('sale.exchange.index') }}" class="btn btn-outline-info px-3 fw-medium d-inline-flex align-items-center gap-1" style="border-radius: 8px;">
                            <i class="fas fa-history"></i> Exchange History
                        </a>
                        <a href="{{ route('sale.index') }}" class="btn btn-outline-secondary px-3 fw-medium d-inline-flex align-items-center gap-1" style="border-radius: 8px;">
                            <i class="fas fa-arrow-left"></i> Back to Sales
                        </a>
                    </div>
                </div>

                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i> {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <form id="suitExchangeForm" action="{{ route('sale.exchange.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="form_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="action" id="formAction" value="save">

                    {{-- Step 1: Customer & Original Invoice Selection --}}
                    <div class="ex-card">
                        <div class="ex-header">
                            <h5><i class="fas fa-file-invoice text-primary me-2"></i>Step 1: Customer &amp; Original Sale Invoice</h5>
                            <span class="badge bg-info text-white px-3 py-1">Exchange #{{ $nextExchangeNo }}</span>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-md-2">
                                    <label class="form-label">Exchange Date</label>
                                    <input type="date" name="exchange_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Warehouse</label>
                                    <select name="warehouse_id" id="warehouse_id" class="form-select" required>
                                        @foreach ($warehouses as $wh)
                                            <option value="{{ $wh->id }}" {{ ($defaultWarehouseId ?? 1) == $wh->id ? 'selected' : '' }}>
                                                {{ $wh->warehouse_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Customer Filter</label>
                                    <select name="customer_id" id="customer_id" class="form-select select2-customer">
                                        <option value="all">-- All Customers --</option>
                                        <option value="walkin" data-balance="0">Walk-in Customer</option>
                                        @foreach ($customers as $cust)
                                            <option value="{{ $cust->id }}" data-balance="{{ $cust->previous_balance ?? 0 }}">
                                                {{ $cust->customer_name }} {{ $cust->mobile ? "({$cust->mobile})" : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Original Sale Invoice <span class="text-danger">*</span></label>
                                    <select name="original_sale_id" id="original_sale_id" class="form-select select2-invoice" required>
                                        <option value="">-- Select Original Invoice --</option>
                                        @foreach ($recentSales as $s)
                                            <option value="{{ $s->id }}" {{ ($selectedSaleId == $s->id) ? 'selected' : '' }}>
                                                #{{ $s->invoice_no }} | {{ $s->customer_relation->customer_name ?? $s->walkin_name ?? 'Walk-in' }} | Rs. {{ number_format($s->total_net, 0) }} ({{ $s->created_at?->format('d/m/Y') }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            {{-- Invoice Info Bar --}}
                            <div id="origInvoiceBanner" class="mt-3 p-3 rounded-3 border bg-light d-none">
                                <div class="row text-center g-2">
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Invoice # &amp; Date</small>
                                        <strong id="bannerInvNo" class="text-primary">-</strong>
                                    </div>
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Customer</small>
                                        <strong id="bannerCustomer">-</strong>
                                    </div>
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Original Net Total</small>
                                        <strong id="bannerOrigTotal">Rs. 0.00</strong>
                                    </div>
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Ledger Balance</small>
                                        <strong id="bannerCustBalance">Rs. 0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-8">

                            {{-- Step 2: Returned Suit(s) from Original Invoice --}}
                            <div class="ex-card">
                                <div class="ex-header" style="background: #fffbeb; border-bottom-color: #fde68a;">
                                    <h5><i class="fas fa-undo-alt text-warning me-2"></i>Step 2: Returned Suit(s) (Customer Returning)</h5>
                                    <span class="badge bg-warning text-dark">Return Total: Rs. <span id="hdrReturnTotal">0.00</span></span>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table ex-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Product / Variant</th>
                                                    <th class="text-center">Sold / Avail</th>
                                                    <th class="text-center" style="width: 95px;">Return Qty</th>
                                                    <th class="text-end" style="width: 100px;">Rate</th>
                                                    <th style="width: 120px;">Condition</th>
                                                    <th class="text-end" style="width: 110px;">Line Value</th>
                                                </tr>
                                            </thead>
                                            <tbody id="returnItemsBody">
                                                <tr>
                                                    <td colspan="6" class="text-center py-4 text-muted">
                                                        Select an Original Sale Invoice above to load purchased suit(s).
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            {{-- Step 3: Replacement Suit(s) --}}
                            <div class="ex-card">
                                <div class="ex-header" style="background: #f0fdf4; border-bottom-color: #bbf7d0;">
                                    <h5><i class="fas fa-tshirt text-success me-2"></i>Step 3: Replacement Suit(s) (New Suit Customer Takes)</h5>
                                    <span class="badge bg-success text-white">New Total: Rs. <span id="hdrRepTotal">0.00</span></span>
                                </div>
                                <div class="card-body p-3">
                                    <div class="mb-3">
                                        <label class="form-label">Search &amp; Add Replacement Suit / Variant (Name, Size, Color, SKU, or Barcode)</label>
                                        <select id="repProductSearch" class="form-select select2-rep-search">
                                            <option value="">Type suit name, variant, size, color, SKU, or barcode...</option>
                                        </select>
                                    </div>

                                    <div class="table-responsive border rounded">
                                        <table class="table ex-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Replacement Suit / Variant</th>
                                                    <th class="text-center" style="width: 85px;">Stock</th>
                                                    <th class="text-center" style="width: 90px;">Qty</th>
                                                    <th class="text-end" style="width: 110px;">Price</th>
                                                    <th class="text-end" style="width: 90px;">Disc (Rs)</th>
                                                    <th class="text-end" style="width: 110px;">Line Total</th>
                                                    <th class="text-center" style="width: 50px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="replacementItemsBody">
                                                <tr id="repEmptyRow">
                                                    <td colspan="7" class="text-center py-4 text-muted">
                                                        Search and add the new replacement suit(s) above.
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Step 4: Price Difference & Settlement Sidebar --}}
                        <div class="col-lg-4">
                            <div class="ex-card sticky-top" style="top: 20px;">
                                <div class="ex-header" style="background: #eff6ff; border-bottom-color: #bfdbfe;">
                                    <h5><i class="fas fa-calculator text-primary me-2"></i>Price Difference &amp; Settlement</h5>
                                </div>
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between mb-2 small">
                                        <span class="text-muted">Returned Suit Value:</span>
                                        <strong class="text-warning" id="sumReturnVal">Rs. 0.00</strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2 small">
                                        <span class="text-muted">Replacement Suit Value:</span>
                                        <strong class="text-success" id="sumRepVal">Rs. 0.00</strong>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mb-3 small">
                                        <span class="text-muted">Extra Discount (Rs):</span>
                                        <input type="number" step="0.01" min="0" name="extra_discount" id="extra_discount" class="form-control form-control-sm text-end" style="width: 110px; height: 32px;" value="0">
                                    </div>

                                    {{-- Dynamic Difference Box --}}
                                    <div id="differenceBox" class="diff-box diff-even mb-3 text-center">
                                        <div class="small text-uppercase fw-bold" id="diffLabel">Net Difference</div>
                                        <div class="fs-4 fw-bold my-1" id="diffAmountDisplay">Rs. 0.00</div>
                                        <div class="small" id="diffHint">Select returned &amp; replacement suit(s)</div>
                                    </div>

                                    {{-- Extra Payment Settlement (When New Suit > Returned Suit) --}}
                                    <div id="extraPaymentSection" class="d-none border rounded p-3 mb-3 bg-light">
                                        <label class="form-label text-dark fw-bold mb-2"><i class="fas fa-money-bill-wave text-warning me-1"></i>Collect Extra Payment</label>
                                        <select name="settlement_type" id="settlementTypeExtra" class="form-select mb-2">
                                            <option value="extra_cash">Cash Payment Received</option>
                                            <option value="extra_bank">Bank Transfer / Card Received</option>
                                            <option value="extra_credit" id="optExtraCredit">Customer Ledger / Partial Payment</option>
                                        </select>

                                        <div id="extraAccountDiv" class="mb-2">
                                            <label class="form-label">Deposit To Account</label>
                                            <select name="payment_account_id" id="extraAccountId" class="form-select">
                                                @foreach ($accounts as $acc)
                                                    <option value="{{ $acc->id }}">{{ $acc->title }} ({{ $acc->account_code }})</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div id="extraPaidAmountDiv" class="d-none">
                                            <label class="form-label">Amount Paid Now (Remaining stays Due)</label>
                                            <input type="number" step="0.01" min="0" name="paid_amount" id="extraPaidAmountInput" class="form-control" value="0">
                                        </div>
                                    </div>

                                    {{-- Refund / Credit Settlement (When New Suit < Returned Suit) --}}
                                    <div id="refundCreditSection" class="d-none border rounded p-3 mb-3 bg-light">
                                        <label class="form-label text-dark fw-bold mb-2"><i class="fas fa-hand-holding-usd text-success me-1"></i>Refund / Credit Remaining Amount</label>
                                        <select name="settlement_type" id="settlementTypeRefund" class="form-select mb-2" disabled>
                                            <option value="cash_refund">Cash Refund to Customer</option>
                                            <option value="bank_refund">Bank Refund to Customer</option>
                                            <option value="customer_credit" id="optCustomerCredit">Credit to Customer Ledger (Khata)</option>
                                        </select>

                                        <div id="refundAccountDiv" class="mb-2">
                                            <label class="form-label">Pay Refund From Account</label>
                                            <select name="payment_account_id" id="refundAccountId" class="form-select" disabled>
                                                @foreach ($accounts as $acc)
                                                    <option value="{{ $acc->id }}">{{ $acc->title }} ({{ $acc->account_code }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <small id="walkinCreditWarning" class="text-muted d-none" style="font-size: 11px;">
                                            <i class="fas fa-info-circle text-info"></i> Walk-in customers receive Cash or Bank refund (no ledger credit).
                                        </small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Remarks / Exchange Note</label>
                                        <textarea name="remarks" class="form-control" rows="2" style="height: auto;" placeholder="Reason e.g. size exchange M to L..."></textarea>
                                    </div>

                                    <div class="d-grid gap-2">
                                        <button type="submit" id="btnSaveAndPrint" class="btn btn-info text-white py-2 fw-bold shadow-sm" style="border-radius: 8px;">
                                            <i class="fas fa-print me-1"></i> Save &amp; Print Exchange Voucher
                                        </button>
                                        <button type="submit" id="btnSave" class="btn btn-dark py-2 fw-bold" style="border-radius: 8px;">
                                            <i class="fas fa-save me-1"></i> Complete Exchange (Save)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/vendors/select2/js/select2.min.js') }}"></script>
    <script>
        $(document).ready(function () {
            $('.select2-customer').select2({ width: '100%' });
            $('.select2-invoice').select2({ width: '100%' });

            $('.select2-rep-search').select2({
                placeholder: 'Search suit name, variant, size, color, SKU, or barcode...',
                allowClear: true,
                width: '100%',
                ajax: {
                    url: "{{ route('sale.exchange.search_products') }}",
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return {
                            q: params.term || '',
                            warehouse_id: $('#warehouse_id').val()
                        };
                    },
                    processResults: function (data) {
                        return { results: data.products || [] };
                    },
                    cache: false
                },
                minimumInputLength: 1
            });

            let isWalkinCustomer = false;
            let isSyncingCustomer = false;
            let repRowCounter = 0;

            // Load invoices when customer filter changes
            $('#customer_id').on('change', function () {
                if (isSyncingCustomer) return;
                const custId = $(this).val();
                isWalkinCustomer = (custId === 'walkin');
                updateWalkinSettlementAvailability();

                $.get("{{ url('sale/exchange/get-invoices') }}/" + custId, function (res) {
                    if (!res.status) return;
                    const $inv = $('#original_sale_id');
                    $inv.empty().append('<option value="">-- Select Original Invoice --</option>');
                    (res.sales || []).forEach(function (s) {
                        $inv.append(`<option value="${s.id}">#${escapeHtml(s.invoice_no)} | ${escapeHtml(s.customer_name)} | Rs. ${s.total_net} (${s.date})</option>`);
                    });
                    $inv.trigger('change.select2');
                    resetReturnItems();
                });
            });

            // Load invoice items when original invoice changes
            $('#original_sale_id').on('change', function () {
                const saleId = $(this).val();
                if (!saleId) {
                    resetReturnItems();
                    return;
                }

                $('#returnItemsBody').html('<tr><td colspan="6" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading invoice suits...</td></tr>');

                $.get("{{ url('sale/exchange/get-invoice-items') }}/" + saleId, function (res) {
                    if (!res.status) {
                        resetReturnItems();
                        return;
                    }

                    const sale = res.sale;
                    isWalkinCustomer = !!sale.is_walkin;
                    isSyncingCustomer = true;
                    $('#customer_id').val(sale.customer_id).trigger('change.select2');
                    isSyncingCustomer = false;

                    if (sale.warehouse_id) {
                        $('#warehouse_id').val(sale.warehouse_id);
                    }

                    $('#bannerInvNo').text('#' + sale.invoice_no + ' (' + sale.date + ')');
                    $('#bannerCustomer').text(sale.customer_name + (isWalkinCustomer ? ' [Walk-in]' : ''));
                    $('#bannerOrigTotal').text('Rs. ' + parseFloat(sale.total_net).toFixed(2));
                    $('#bannerCustBalance').text('Rs. ' + parseFloat(sale.customer_balance).toFixed(2));
                    $('#origInvoiceBanner').removeClass('d-none');

                    updateWalkinSettlementAvailability();

                    let html = '';
                    const items = res.items || [];
                    if (items.length === 0) {
                        html = '<tr><td colspan="6" class="text-center py-4 text-muted">No items found on this invoice.</td></tr>';
                    } else {
                        items.forEach(function (item, idx) {
                            const disabled = !item.is_returnable;
                            const badgeColor = item.is_returnable ? 'bg-info-subtle text-info' : 'bg-secondary-subtle text-secondary';
                            html += `
                                <tr class="${disabled ? 'table-light text-muted' : ''}">
                                    <td>
                                        <div class="fw-bold text-dark">${escapeHtml(item.product_name)}</div>
                                        ${item.variant_label ? `<span class="badge bg-primary-subtle text-primary" style="font-size: 11px;">${escapeHtml(item.variant_label)}</span>` : ''}
                                        ${item.barcode ? `<small class="text-muted ms-1">[${escapeHtml(item.barcode)}]</small>` : ''}
                                        <input type="hidden" name="ret_sale_item_id[${idx}]" value="${item.sale_item_id}">
                                        <input type="hidden" name="ret_product_id[${idx}]" value="${item.product_id || ''}">
                                        <input type="hidden" name="ret_product_name[${idx}]" value="${escapeHtml(item.product_name)}">
                                        <input type="hidden" name="ret_color[${idx}]" value="${escapeHtml(item.color || '')}">
                                        <input type="hidden" class="ret-disc-per-pc" value="${item.discount_per_piece}">
                                        <input type="hidden" name="ret_disc[${idx}]" class="ret-disc-input" value="0">
                                    </td>
                                    <td class="text-center">
                                        <div><strong>${item.sold_total_pieces}</strong> sold</div>
                                        <span class="badge ${badgeColor}" style="font-size: 10px;">Avail: ${item.remaining_returnable}</span>
                                    </td>
                                    <td>
                                        <input type="number" name="ret_qty[${idx}]" step="1" min="0" max="${item.remaining_returnable}"
                                               value="0" ${disabled ? 'readonly' : ''}
                                               class="form-control text-center fw-bold ret-qty-input">
                                    </td>
                                    <td>
                                        <input type="number" name="ret_price[${idx}]" step="0.01" min="0"
                                               value="${parseFloat(item.price).toFixed(2)}" readonly
                                               class="form-control text-end bg-light ret-price-input">
                                    </td>
                                    <td>
                                        <select name="ret_condition[${idx}]" class="form-select ret-cond-select" ${disabled ? 'disabled' : ''}>
                                            <option value="good">Good Stock</option>
                                            <option value="damaged">Damaged</option>
                                        </select>
                                    </td>
                                    <td class="text-end fw-bold text-dark ret-line-total">0.00</td>
                                </tr>
                            `;
                        });
                    }
                    $('#returnItemsBody').html(html);
                    recalculateTotals();
                }).fail(function () {
                    $('#returnItemsBody').html('<tr><td colspan="6" class="text-center py-4 text-danger">Failed to load invoice items.</td></tr>');
                });
            });

            // Auto-trigger if sale_id was passed in URL
            @if (!empty($selectedSaleId))
                $('#original_sale_id').val("{{ $selectedSaleId }}").trigger('change');
            @endif

            // Add Replacement Suit on Select2 selection
            $('#repProductSearch').on('select2:select', function (e) {
                const p = e.params.data;
                $(this).val(null).trigger('change');
                if (!p) return;

                if (parseFloat(p.available_stock) <= 0) {
                    alert('Selected replacement suit is out of stock (0 available) in this warehouse.');
                    return;
                }

                const rowKey = p.product_id + '|' + (p.variant_data || '');
                let existing = null;
                $('.rep-row').each(function () {
                    if ($(this).attr('data-key') === rowKey) {
                        existing = $(this);
                    }
                });

                if (existing) {
                    const $qtyInput = existing.find('.rep-qty-input');
                    const maxStock = parseFloat(existing.attr('data-stock')) || 0;
                    const nextVal = (parseFloat($qtyInput.val()) || 0) + 1;
                    if (nextVal > maxStock) {
                        alert('Cannot exceed available stock (' + maxStock + ').');
                        return;
                    }
                    $qtyInput.val(nextVal);
                    recalculateTotals();
                    return;
                }

                $('#repEmptyRow').remove();
                const idx = repRowCounter++;
                const varDetails = p.has_variant
                    ? `<div class="mt-1"><span class="badge bg-info-subtle text-info">${escapeHtml(p.variant_name)} (${escapeHtml(p.size)} - ${escapeHtml(p.color_val)})</span> ${p.barcode ? `<small class="text-muted">[${escapeHtml(p.barcode)}]</small>` : ''}</div>`
                    : (p.sku ? `<small class="text-muted d-block">SKU: ${escapeHtml(p.sku)}</small>` : '');

                const rowHtml = `
                    <tr class="rep-row" data-key="${escapeHtml(rowKey)}" data-stock="${p.available_stock}">
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(p.item_name)}</div>
                            ${varDetails}
                            <input type="hidden" name="rep_product_id[${idx}]" value="${p.product_id}">
                            <input type="hidden" name="rep_color[${idx}]" value="${escapeHtml(p.variant_data || '')}">
                        </td>
                        <td class="text-center">
                            <span class="badge bg-success-subtle text-success fw-bold">${p.available_stock} ${escapeHtml(p.unit)}</span>
                        </td>
                        <td>
                            <input type="number" name="rep_qty[${idx}]" step="1" min="1" max="${p.available_stock}" value="1"
                                   class="form-control text-center fw-bold rep-qty-input">
                        </td>
                        <td>
                            <input type="number" name="rep_price[${idx}]" step="0.01" min="0" value="${parseFloat(p.price).toFixed(2)}"
                                   class="form-control text-end rep-price-input">
                        </td>
                        <td>
                            <input type="number" name="rep_disc[${idx}]" step="0.01" min="0" value="0"
                                   class="form-control text-end rep-disc-input">
                        </td>
                        <td class="text-end fw-bold text-dark rep-line-total">${parseFloat(p.price).toFixed(2)}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-rep"><i class="fas fa-times"></i></button>
                        </td>
                    </tr>
                `;
                $('#replacementItemsBody').append(rowHtml);
                recalculateTotals();
            });

            $(document).on('click', '.btn-remove-rep', function () {
                $(this).closest('tr').remove();
                if ($('.rep-row').length === 0) {
                    $('#replacementItemsBody').html('<tr id="repEmptyRow"><td colspan="7" class="text-center py-4 text-muted">Search and add the new replacement suit(s) above.</td></tr>');
                }
                recalculateTotals();
            });

            $(document).on('input', '.ret-qty-input, .rep-qty-input, .rep-price-input, .rep-disc-input, #extra_discount', function () {
                recalculateTotals();
            });

            $(document).on('change blur', '.ret-qty-input, .rep-qty-input', function () {
                if ($(this).hasClass('ret-qty-input')) {
                    const max = parseFloat($(this).attr('max')) || 0;
                    let val = parseFloat($(this).val());
                    if (isNaN(val) || val < 0) {
                        $(this).val(0);
                    } else if (val > max) {
                        alert('Cannot return more than available quantity (' + max + ').');
                        $(this).val(max);
                    }
                }
                if ($(this).hasClass('rep-qty-input')) {
                    const max = parseFloat($(this).attr('max')) || 0;
                    let val = parseFloat($(this).val());
                    if (isNaN(val) || val < 1) {
                        $(this).val(1);
                    } else if (val > max) {
                        alert('Insufficient stock. Available: ' + max);
                        $(this).val(max);
                    }
                }
                recalculateTotals();
            });

            $('#settlementTypeExtra').on('change', function () {
                const st = $(this).val();
                if (st === 'extra_credit') {
                    $('#extraPaidAmountDiv').removeClass('d-none');
                } else {
                    $('#extraPaidAmountDiv').addClass('d-none');
                }
            });

            $('#settlementTypeRefund').on('change', function () {
                const st = $(this).val();
                if (st === 'customer_credit') {
                    $('#refundAccountDiv').addClass('d-none');
                    $('#refundAccountId').prop('disabled', true);
                } else {
                    $('#refundAccountDiv').removeClass('d-none');
                    $('#refundAccountId').prop('disabled', false);
                }
            });

            function updateWalkinSettlementAvailability() {
                if (isWalkinCustomer) {
                    $('#optExtraCredit').prop('disabled', true);
                    if ($('#settlementTypeExtra').val() === 'extra_credit') {
                        $('#settlementTypeExtra').val('extra_cash').trigger('change');
                    }
                    $('#optCustomerCredit').prop('disabled', true);
                    if ($('#settlementTypeRefund').val() === 'customer_credit') {
                        $('#settlementTypeRefund').val('cash_refund').trigger('change');
                    }
                    $('#walkinCreditWarning').removeClass('d-none');
                } else {
                    $('#optExtraCredit').prop('disabled', false);
                    $('#optCustomerCredit').prop('disabled', false);
                    $('#walkinCreditWarning').addClass('d-none');
                }
            }

            function recalculateTotals() {
                let returnTotal = 0;
                $('#returnItemsBody tr').each(function () {
                    const $qty = $(this).find('.ret-qty-input');
                    if ($qty.length === 0) return;
                    const q = parseFloat($qty.val()) || 0;
                    const p = parseFloat($(this).find('.ret-price-input').val()) || 0;
                    const discPerPc = parseFloat($(this).find('.ret-disc-per-pc').val()) || 0;
                    const lineDisc = Math.round((discPerPc * q) * 100) / 100;
                    $(this).find('.ret-disc-input').val(lineDisc.toFixed(2));
                    const lineNet = Math.max(0, (q * p) - lineDisc);
                    $(this).find('.ret-line-total').text(lineNet.toFixed(2));
                    returnTotal += lineNet;
                });

                let repGross = 0;
                $('.rep-row').each(function () {
                    const q = parseFloat($(this).find('.rep-qty-input').val()) || 0;
                    const p = parseFloat($(this).find('.rep-price-input').val()) || 0;
                    const d = parseFloat($(this).find('.rep-disc-input').val()) || 0;
                    const lineNet = Math.max(0, (q * p) - d);
                    $(this).find('.rep-line-total').text(lineNet.toFixed(2));
                    repGross += lineNet;
                });

                const extraDisc = parseFloat($('#extra_discount').val()) || 0;
                const repTotal = Math.max(0, repGross - extraDisc);
                const diff = Math.round((repTotal - returnTotal) * 100) / 100;

                $('#hdrReturnTotal').text(returnTotal.toFixed(2));
                $('#sumReturnVal').text('Rs. ' + returnTotal.toFixed(2));
                $('#hdrRepTotal').text(repTotal.toFixed(2));
                $('#sumRepVal').text('Rs. ' + repTotal.toFixed(2));

                const $box = $('#differenceBox');
                $box.removeClass('diff-pay diff-refund diff-even');

                if (diff > 0.009) {
                    $box.addClass('diff-pay');
                    $('#diffLabel').text('Extra Payment From Customer');
                    $('#diffAmountDisplay').html('<span class="text-danger">+ Rs. ' + diff.toFixed(2) + '</span>');
                    $('#diffHint').text('Naya suit mehnga hai — customer will pay difference');

                    $('#extraPaymentSection').removeClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId').prop('disabled', false);

                    $('#refundCreditSection').addClass('d-none');
                    $('#settlementTypeRefund, #refundAccountId').prop('disabled', true);
                } else if (diff < -0.009) {
                    const absDiff = Math.abs(diff);
                    $box.addClass('diff-refund');
                    $('#diffLabel').text('Refund / Credit Due To Customer');
                    $('#diffAmountDisplay').html('<span class="text-success">- Rs. ' + absDiff.toFixed(2) + '</span>');
                    $('#diffHint').text('Naya suit sasta hai — refund cash/bank ya credit customer account');

                    $('#extraPaymentSection').addClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId').prop('disabled', true);

                    $('#refundCreditSection').removeClass('d-none');
                    $('#settlementTypeRefund').prop('disabled', false);
                    if ($('#settlementTypeRefund').val() !== 'customer_credit') {
                        $('#refundAccountId').prop('disabled', false);
                    }
                } else {
                    $box.addClass('diff-even');
                    $('#diffLabel').text('Even Exchange');
                    $('#diffAmountDisplay').text('Rs. 0.00');
                    $('#diffHint').text(returnTotal > 0 ? 'Equal price exchange — no payment or refund needed' : 'Select returned & replacement suit(s)');

                    $('#extraPaymentSection, #refundCreditSection').addClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId, #settlementTypeRefund, #refundAccountId').prop('disabled', true);
                }
            }

            function resetReturnItems() {
                $('#origInvoiceBanner').addClass('d-none');
                $('#returnItemsBody').html('<tr><td colspan="6" class="text-center py-4 text-muted">Select an Original Sale Invoice above to load purchased suit(s).</td></tr>');
                recalculateTotals();
            }

            $(document).on('focus', '.ret-qty-input, .rep-qty-input', function () {
                $(this).select();
            });

            let isSubmitting = false;
            $('#btnSaveAndPrint').on('click', function () { $('#formAction').val('save_and_print'); });
            $('#btnSave').on('click', function () { $('#formAction').val('save'); });

            $('#suitExchangeForm').on('submit', function (e) {
                if (isSubmitting) {
                    e.preventDefault();
                    return false;
                }

                let hasRet = false;
                $('.ret-qty-input').each(function () {
                    if ((parseFloat($(this).val()) || 0) > 0) hasRet = true;
                });
                if (!hasRet) {
                    e.preventDefault();
                    alert('Please enter return quantity (> 0) for at least one suit from the original invoice.');
                    return false;
                }

                if ($('.rep-row').length === 0) {
                    e.preventDefault();
                    alert('Please select at least one replacement suit.');
                    return false;
                }

                isSubmitting = true;
                setTimeout(function () {
                    $('#btnSaveAndPrint, #btnSave').prop('disabled', true).addClass('disabled');
                }, 50);
            });

            function escapeHtml(text) {
                if (text === null || text === undefined) return '';
                return $('<div>').text(String(text)).html();
            }
        });
    </script>
@endsection
