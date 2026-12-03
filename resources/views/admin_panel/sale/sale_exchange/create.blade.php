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
            flex-wrap: wrap;
        }
        .ex-header h5 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #1e293b;
            letter-spacing: 0.2px;
        }
        .ex-label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 5px;
        }
        .ex-card .form-control {
            border: 1.5px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            height: 38px;
            padding: 6px 10px;
            width: 100%;
        }
        .ex-card select.form-control {
            line-height: 1.4;
        }
        .ex-card textarea.form-control {
            height: auto;
        }
        .ex-card .form-control:focus {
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
            white-space: nowrap;
        }
        .ex-table td {
            padding: 8px 10px;
            vertical-align: middle;
            font-size: 13px;
        }
        .ex-table .form-control-sm {
            height: 33px;
            font-size: 12.5px;
            padding: 4px 8px;
        }
        .select2-container {
            width: 100% !important;
        }
        .select2-container .select2-selection--single {
            height: 38px !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 6px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 35px !important;
            font-size: 13px;
            padding-left: 10px;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 36px !important;
        }
        .mode-switch-wrap {
            display: inline-flex;
            background: #e2e8f0;
            padding: 4px;
            border-radius: 8px;
        }
        .mode-switch-btn {
            border: none;
            background: transparent;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .mode-switch-btn.active {
            background: #ffffff;
            color: #0284c7;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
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
        .badge-soft-info {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }
        .badge-soft-success {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }
        .badge-soft-warning {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }
        .badge-soft-secondary {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
    </style>

    @php
        $initialMode = !empty($selectedSaleId) ? 'invoice' : 'direct';
    @endphp

    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">

                {{-- Page Header --}}
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
                    <div class="mb-2 mb-md-0">
                        <h4 class="font-weight-bold mb-1 text-dark">
                            <i class="fas fa-exchange-alt text-info mr-2"></i>Product Exchange Entry
                        </h4>
                        <p class="text-muted mb-0 small">
                            Direct product exchange (no invoice required) or optional invoice-based exchange, with instant cash/bank difference settlement
                        </p>
                    </div>
                    <div>
                        <a href="{{ route('sale.exchange.index') }}" class="btn btn-outline-info font-weight-bold mr-2" style="border-radius: 8px;">
                            <i class="fas fa-history mr-1"></i> Exchange History
                        </a>
                        <a href="{{ route('sale.index') }}" class="btn btn-outline-secondary font-weight-bold" style="border-radius: 8px;">
                            <i class="fas fa-arrow-left mr-1"></i> Back to Sales
                        </a>
                    </div>
                </div>

                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-3" role="alert">
                        <i class="fas fa-exclamation-triangle mr-2"></i> {{ session('error') }}
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-3" role="alert">
                        <strong><i class="fas fa-times-circle mr-2"></i>Please fix the following validation error(s):</strong>
                        <ul class="mb-0 mt-1 pl-3">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif

                <form id="suitExchangeForm" action="{{ route('sale.exchange.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="form_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="action" id="formAction" value="save">
                    <input type="hidden" name="exchange_type" id="exchange_type" value="{{ $initialMode }}">

                    {{-- Step 1: Exchange Mode, Customer & Warehouse --}}
                    <div class="ex-card">
                        <div class="ex-header">
                            <h5><i class="fas fa-user-tag text-primary mr-2"></i>Step 1: Exchange Mode &amp; Customer</h5>
                            <div class="d-flex align-items-center mt-2 mt-md-0">
                                <div class="mode-switch-wrap mr-3">
                                    <button type="button" class="mode-switch-btn {{ $initialMode === 'direct' ? 'active' : '' }}" data-mode="direct" id="btnModeDirect">
                                        <i class="fas fa-bolt mr-1"></i> Direct Exchange (No Invoice)
                                    </button>
                                    <button type="button" class="mode-switch-btn {{ $initialMode === 'invoice' ? 'active' : '' }}" data-mode="invoice" id="btnModeInvoice">
                                        <i class="fas fa-file-invoice mr-1"></i> Optional: Load From Invoice
                                    </button>
                                </div>
                                <span class="badge badge-info px-3 py-2">Exchange #{{ $nextExchangeNo }}</span>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="row">
                                <div class="col-md-2 col-sm-6 mb-3 mb-md-0">
                                    <label class="ex-label">Exchange Date <span class="text-danger">*</span></label>
                                    <input type="date" name="exchange_date" class="form-control" value="{{ old('exchange_date', date('Y-m-d')) }}" required>
                                </div>
                                <div class="col-md-3 col-sm-6 mb-3 mb-md-0">
                                    <label class="ex-label">Warehouse <span class="text-danger">*</span></label>
                                    <select name="warehouse_id" id="warehouse_id" class="form-control" required>
                                        @foreach ($warehouses as $wh)
                                            <option value="{{ $wh->id }}" {{ old('warehouse_id', $defaultWarehouseId ?? 1) == $wh->id ? 'selected' : '' }}>
                                                {{ $wh->warehouse_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 col-sm-6 mb-3 mb-md-0">
                                    <label class="ex-label">Customer <span class="text-danger">*</span></label>
                                    <select name="customer_id" id="customer_id" class="form-control select2-customer" required>
                                        <option value="walkin" data-balance="0" {{ old('customer_id', 'walkin') === 'walkin' ? 'selected' : '' }}>Walk-in Customer</option>
                                        @foreach ($customers as $cust)
                                            <option value="{{ $cust->id }}" data-balance="{{ $cust->previous_balance ?? 0 }}" {{ old('customer_id') == $cust->id ? 'selected' : '' }}>
                                                {{ $cust->customer_name }} {{ $cust->mobile ? "({$cust->mobile})" : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <div id="invoiceSelectGroup" class="{{ $initialMode === 'invoice' ? '' : 'd-none' }}">
                                        <label class="ex-label">Original Sale Invoice <span class="text-danger">*</span></label>
                                        <select name="original_sale_id" id="original_sale_id" class="form-control select2-invoice" {{ $initialMode === 'invoice' ? 'required' : 'disabled' }}>
                                            <option value="">-- Select Original Invoice --</option>
                                            @foreach ($recentSales as $s)
                                                <option value="{{ $s->id }}" {{ ($selectedSaleId == $s->id) ? 'selected' : '' }}>
                                                    #{{ $s->invoice_no }} | {{ $s->customer_relation->customer_name ?? $s->walkin_name ?? 'Walk-in' }} | Rs. {{ number_format($s->total_net, 0) }} ({{ $s->created_at?->format('d/m/Y') }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div id="directExchangeNotice" class="{{ $initialMode === 'direct' ? '' : 'd-none' }}">
                                        <label class="ex-label">Exchange Workflow</label>
                                        <div class="p-2 border rounded bg-light d-flex align-items-center" style="height: 38px;">
                                            <span class="badge badge-success mr-2"><i class="fas fa-check mr-1"></i> Direct Mode</span>
                                            <small class="text-muted">Select returned &amp; new products directly</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Invoice Info Bar (Only visible in optional Invoice mode) --}}
                            <div id="origInvoiceBanner" class="mt-3 p-3 rounded border bg-light d-none">
                                <div class="row text-center">
                                    <div class="col-md-3 col-6 mb-2 mb-md-0">
                                        <small class="text-muted d-block">Invoice # &amp; Date</small>
                                        <strong id="bannerInvNo" class="text-primary">-</strong>
                                    </div>
                                    <div class="col-md-3 col-6 mb-2 mb-md-0">
                                        <small class="text-muted d-block">Customer</small>
                                        <strong id="bannerCustomer">-</strong>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <small class="text-muted d-block">Original Net Total</small>
                                        <strong id="bannerOrigTotal">Rs. 0.00</strong>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <small class="text-muted d-block">Ledger Balance</small>
                                        <strong id="bannerCustBalance">Rs. 0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-8">

                            {{-- Step 2: Returned Product(s) --}}
                            <div class="ex-card">
                                <div class="ex-header" style="background: #fffbeb; border-bottom-color: #fde68a;">
                                    <h5><i class="fas fa-undo-alt text-warning mr-2"></i>Step 2: Returned Product(s) (Customer Bringing Back)</h5>
                                    <span class="badge badge-warning px-2 py-1">Return Total: Rs. <span id="hdrReturnTotal">0.00</span></span>
                                </div>
                                <div class="card-body p-3">
                                    {{-- Direct Returned Product Search --}}
                                    <div id="directRetSearchWrap" class="mb-3 {{ $initialMode === 'direct' ? '' : 'd-none' }}">
                                        <label class="ex-label">Search Returned Product / Variant (Name, Size, Color, SKU, or Barcode)</label>
                                        <select id="retProductSearch" class="form-control select2-ret-search">
                                            <option value="">Type returned product name, variant, size, color, SKU, or barcode...</option>
                                        </select>
                                    </div>

                                    <div class="table-responsive border rounded">
                                        <table class="table ex-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Returned Product / Variant</th>
                                                    <th class="text-center" style="width: 110px;" id="retInfoColHeader">Stock</th>
                                                    <th class="text-center" style="width: 85px;">Qty</th>
                                                    <th class="text-right" style="width: 110px;">Rate (Rs)</th>
                                                    <th style="width: 130px;">Condition</th>
                                                    <th class="text-right" style="width: 105px;">Line Value</th>
                                                    <th class="text-center" style="width: 45px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="returnItemsBody">
                                                <tr id="retEmptyRow">
                                                    <td colspan="7" class="text-center py-4 text-muted">
                                                        Search and select the returned product above.
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            {{-- Step 3: Replacement Product(s) --}}
                            <div class="ex-card">
                                <div class="ex-header" style="background: #f0fdf4; border-bottom-color: #bbf7d0;">
                                    <h5><i class="fas fa-tshirt text-success mr-2"></i>Step 3: Replacement Product(s) (Customer Taking New)</h5>
                                    <span class="badge badge-success px-2 py-1">New Total: Rs. <span id="hdrRepTotal">0.00</span></span>
                                </div>
                                <div class="card-body p-3">
                                    <div class="mb-3">
                                        <label class="ex-label">Search &amp; Add Replacement Product / Variant (Name, Size, Color, SKU, or Barcode)</label>
                                        <select id="repProductSearch" class="form-control select2-rep-search">
                                            <option value="">Type replacement product name, variant, size, color, SKU, or barcode...</option>
                                        </select>
                                    </div>

                                    <div class="table-responsive border rounded">
                                        <table class="table ex-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Replacement Product / Variant</th>
                                                    <th class="text-center" style="width: 90px;">Stock</th>
                                                    <th class="text-center" style="width: 85px;">Qty</th>
                                                    <th class="text-right" style="width: 105px;">Price (Rs)</th>
                                                    <th class="text-right" style="width: 85px;">Disc (Rs)</th>
                                                    <th class="text-right" style="width: 105px;">Line Total</th>
                                                    <th class="text-center" style="width: 45px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="replacementItemsBody">
                                                <tr id="repEmptyRow">
                                                    <td colspan="7" class="text-center py-4 text-muted">
                                                        Search and add the new replacement product(s) above.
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
                            <div class="ex-card" style="position: sticky; top: 15px;">
                                <div class="ex-header" style="background: #eff6ff; border-bottom-color: #bfdbfe;">
                                    <h5><i class="fas fa-calculator text-primary mr-2"></i>Price Difference &amp; Settlement</h5>
                                </div>
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between mb-2 small">
                                        <span class="text-muted">Returned Product Value:</span>
                                        <strong class="text-warning" id="sumReturnVal">Rs. 0.00</strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2 small">
                                        <span class="text-muted">Replacement Product Value:</span>
                                        <strong class="text-success" id="sumRepVal">Rs. 0.00</strong>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mb-3 small">
                                        <span class="text-muted">Extra Discount (Rs):</span>
                                        <input type="number" step="0.01" min="0" name="extra_discount" id="extra_discount" class="form-control form-control-sm text-right" style="width: 110px;" value="0">
                                    </div>

                                    {{-- Dynamic Difference Box --}}
                                    <div id="differenceBox" class="diff-box diff-even mb-3 text-center">
                                        <div class="small text-uppercase font-weight-bold" id="diffLabel">Net Difference</div>
                                        <div class="h4 font-weight-bold my-1" id="diffAmountDisplay">Rs. 0.00</div>
                                        <div class="small" id="diffHint">Select returned &amp; replacement product(s)</div>
                                    </div>

                                    {{-- Extra Payment Settlement (When New Product > Returned Product) --}}
                                    <div id="extraPaymentSection" class="d-none border rounded p-3 mb-3 bg-light">
                                        <label class="ex-label text-dark font-weight-bold mb-2">
                                            <i class="fas fa-money-bill-wave text-warning mr-1"></i> Collect Extra Payment
                                        </label>
                                        <select name="settlement_type" id="settlementTypeExtra" class="form-control mb-2">
                                            <option value="extra_cash">Cash Payment Received</option>
                                            <option value="extra_bank">Bank Transfer / Card Received</option>
                                            <option value="extra_credit" id="optExtraCredit">Customer Ledger / Partial Payment</option>
                                        </select>

                                        <div id="extraAccountDiv" class="mb-2">
                                            <label class="ex-label">Deposit To Account <span class="text-danger">*</span></label>
                                            <select name="payment_account_id" id="extraAccountId" class="form-control">
                                                <option value="">-- Select Account --</option>
                                                @foreach ($accounts as $acc)
                                                    @php
                                                        $accType = (stripos($acc->title, 'Bank') !== false || $acc->account_code === 'BANK') ? 'bank' : 'cash';
                                                    @endphp
                                                    <option value="{{ $acc->id }}" data-type="{{ $accType }}">{{ $acc->title }} ({{ $acc->account_code }})</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div id="extraPaidAmountDiv">
                                            <label class="ex-label" id="extraPaidLabel">Amount Received Now (Rs) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" min="0" name="paid_amount" id="extraPaidAmountInput" class="form-control font-weight-bold text-right" placeholder="Enter received amount" value="">
                                            <small id="extraPaidValidationHint" class="d-block mt-1 font-weight-bold text-muted" style="font-size: 11px;"></small>
                                        </div>
                                        <small id="walkinPayWarning" class="text-danger d-none mt-2" style="font-size: 11px; display: block;">
                                            <i class="fas fa-lock mr-1"></i> Walk-in Customer: Full payment required at counter (no credit/khata allowed).
                                        </small>
                                    </div>

                                    {{-- Refund / Credit Settlement (When New Product < Returned Product) --}}
                                    <div id="refundCreditSection" class="d-none border rounded p-3 mb-3 bg-light">
                                        <label class="ex-label text-dark font-weight-bold mb-2">
                                            <i class="fas fa-hand-holding-usd text-success mr-1"></i> Instant Refund / Credit Remaining
                                        </label>
                                        <select name="settlement_type" id="settlementTypeRefund" class="form-control mb-2" disabled>
                                            <option value="cash_refund">Cash Refund at the Moment</option>
                                            <option value="bank_refund">Bank Transfer Refund</option>
                                            <option value="customer_credit" id="optCustomerCredit">Credit to Customer Ledger (Khata)</option>
                                        </select>

                                        <div id="refundAccountDiv" class="mb-2">
                                            <label class="ex-label">Pay Refund From Account <span class="text-danger">*</span></label>
                                            <select name="payment_account_id" id="refundAccountId" class="form-control" disabled>
                                                <option value="">-- Select Account --</option>
                                                @foreach ($accounts as $acc)
                                                    @php
                                                        $accType = (stripos($acc->title, 'Bank') !== false || $acc->account_code === 'BANK') ? 'bank' : 'cash';
                                                    @endphp
                                                    <option value="{{ $acc->id }}" data-type="{{ $accType }}">{{ $acc->title }} ({{ $acc->account_code }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <small id="walkinCreditWarning" class="text-success font-weight-bold d-none" style="font-size: 11px;">
                                            <i class="fas fa-exclamation-circle mr-1"></i> Walk-in Customer: Must refund Rs. <span id="walkinRefundAmtLabel">0.00</span> immediately via Cash or Bank.
                                        </small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="ex-label">Remarks / Exchange Note</label>
                                        <textarea name="remarks" class="form-control" rows="2" placeholder="Reason e.g. size exchange M to L...">{{ old('remarks') }}</textarea>
                                    </div>

                                    <div>
                                        <button type="submit" id="btnSaveAndPrint" class="btn btn-info text-white btn-block py-2 font-weight-bold shadow-sm mb-2" style="border-radius: 8px;">
                                            <i class="fas fa-print mr-1"></i> Save &amp; Print Exchange Voucher
                                        </button>
                                        <button type="submit" id="btnSave" class="btn btn-dark btn-block py-2 font-weight-bold" style="border-radius: 8px;">
                                            <i class="fas fa-save mr-1"></i> Complete Exchange (Save)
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

            function initProductSelect2(selector, placeholderText) {
                $(selector).select2({
                    placeholder: placeholderText,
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
            }

            initProductSelect2('.select2-ret-search', 'Search returned product by name, variant, size, color, SKU, or barcode...');
            initProductSelect2('.select2-rep-search', 'Search replacement product by name, variant, size, color, SKU, or barcode...');

            let currentMode = "{{ $initialMode }}";
            let isWalkinCustomer = ($('#customer_id').val() === 'walkin');
            let isSyncingCustomer = false;
            let retRowCounter = 0;
            let repRowCounter = 0;
            let currentNetDiff = 0;

            // Mode switching (Direct vs Optional Invoice)
            $('.mode-switch-btn').on('click', function () {
                const mode = $(this).data('mode');
                if (mode === currentMode) return;
                currentMode = mode;
                $('#exchange_type').val(mode);
                $('.mode-switch-btn').removeClass('active');
                $(this).addClass('active');

                if (mode === 'direct') {
                    $('#invoiceSelectGroup, #origInvoiceBanner').addClass('d-none');
                    $('#original_sale_id').prop('required', false).prop('disabled', true).val('').trigger('change.select2');
                    $('#directExchangeNotice, #directRetSearchWrap').removeClass('d-none');
                    $('#retInfoColHeader').text('Stock');
                    resetReturnItems('Search and select the returned product above.');
                } else {
                    $('#directExchangeNotice, #directRetSearchWrap').addClass('d-none');
                    $('#invoiceSelectGroup').removeClass('d-none');
                    $('#original_sale_id').prop('disabled', false).prop('required', true);
                    $('#retInfoColHeader').text('Sold / Avail');
                    resetReturnItems('Select an Original Sale Invoice above to load purchased item(s).');
                    loadInvoicesForCustomer($('#customer_id').val());
                }
            });

            function loadInvoicesForCustomer(custId) {
                $.get("{{ url('sale/exchange/get-invoices') }}/" + (custId || 'all'), function (res) {
                    if (!res.status) return;
                    const $inv = $('#original_sale_id');
                    $inv.empty().append('<option value="">-- Select Original Invoice --</option>');
                    (res.sales || []).forEach(function (s) {
                        $inv.append(`<option value="${s.id}">#${escapeHtml(s.invoice_no)} | ${escapeHtml(s.customer_name)} | Rs. ${s.total_net} (${s.date})</option>`);
                    });
                    $inv.trigger('change.select2');
                });
            }

            // Customer change handler
            $('#customer_id').on('change', function () {
                if (isSyncingCustomer) return;
                const custId = $(this).val();
                isWalkinCustomer = (custId === 'walkin' || !custId);
                updateWalkinSettlementAvailability();
                if (currentMode === 'invoice') {
                    loadInvoicesForCustomer(custId);
                    resetReturnItems('Select an Original Sale Invoice above to load purchased item(s).');
                }
            });

            // Add Direct Returned Product via Select2
            $('#retProductSearch').on('select2:select', function (e) {
                const p = e.params.data;
                $(this).val(null).trigger('change');
                if (!p) return;

                const rowKey = p.product_id + '|' + (p.variant_data || '');
                let existing = null;
                $('.ret-direct-row').each(function () {
                    if ($(this).attr('data-key') === rowKey) existing = $(this);
                });

                if (existing) {
                    const $qty = existing.find('.ret-qty-input');
                    $qty.val((parseFloat($qty.val()) || 0) + 1);
                    recalculateTotals();
                    return;
                }

                $('#retEmptyRow').remove();
                const idx = retRowCounter++;
                const varDetails = p.has_variant
                    ? `<div class="mt-1"><span class="badge badge-soft-info">${escapeHtml(p.variant_name)} (${escapeHtml(p.size)} - ${escapeHtml(p.color_val)})</span> ${p.barcode ? `<small class="text-muted">[${escapeHtml(p.barcode)}]</small>` : ''}</div>`
                    : (p.sku ? `<small class="text-muted d-block">SKU: ${escapeHtml(p.sku)}</small>` : '');

                const rowHtml = `
                    <tr class="ret-row ret-direct-row" data-key="${escapeHtml(rowKey)}">
                        <td>
                            <div class="font-weight-bold text-dark">${escapeHtml(p.item_name)}</div>
                            ${varDetails}
                            <input type="hidden" name="ret_sale_item_id[${idx}]" value="">
                            <input type="hidden" name="ret_product_id[${idx}]" value="${p.product_id}">
                            <input type="hidden" name="ret_product_name[${idx}]" value="${escapeHtml(p.item_name)}">
                            <input type="hidden" name="ret_color[${idx}]" value="${escapeHtml(p.variant_data || '')}">
                            <input type="hidden" class="ret-disc-per-pc" value="0">
                            <input type="hidden" name="ret_disc[${idx}]" class="ret-disc-input" value="0">
                        </td>
                        <td class="text-center">
                            <span class="badge badge-soft-secondary font-weight-bold">${p.available_stock} ${escapeHtml(p.unit)}</span>
                        </td>
                        <td>
                            <input type="number" name="ret_qty[${idx}]" step="1" min="1" value="1"
                                   class="form-control form-control-sm text-center font-weight-bold ret-qty-input">
                        </td>
                        <td>
                            <input type="number" name="ret_price[${idx}]" step="0.01" min="0" value="${parseFloat(p.price).toFixed(2)}"
                                   class="form-control form-control-sm text-right ret-price-input">
                        </td>
                        <td>
                            <select name="ret_condition[${idx}]" class="form-control form-control-sm ret-cond-select">
                                <option value="good">Good Stock</option>
                                <option value="damaged">Damaged</option>
                            </select>
                        </td>
                        <td class="text-right font-weight-bold text-dark ret-line-total">${parseFloat(p.price).toFixed(2)}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-ret"><i class="fas fa-times"></i></button>
                        </td>
                    </tr>
                `;
                $('#returnItemsBody').append(rowHtml);
                recalculateTotals();
            });

            $(document).on('click', '.btn-remove-ret', function () {
                $(this).closest('tr').remove();
                if ($('#returnItemsBody tr.ret-row').length === 0) {
                    resetReturnItems('Search and select the returned product above.');
                } else {
                    recalculateTotals();
                }
            });

            // Load invoice items when original invoice changes (Optional Invoice Mode)
            $('#original_sale_id').on('change', function () {
                if (currentMode !== 'invoice') return;
                const saleId = $(this).val();
                if (!saleId) {
                    resetReturnItems('Select an Original Sale Invoice above to load purchased item(s).');
                    return;
                }

                $('#returnItemsBody').html('<tr><td colspan="7" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-2"></i>Loading invoice items...</td></tr>');

                $.get("{{ url('sale/exchange/get-invoice-items') }}/" + saleId, function (res) {
                    if (!res.status) {
                        resetReturnItems('Failed to load invoice items.');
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
                        html = '<tr><td colspan="7" class="text-center py-4 text-muted">No items found on this invoice.</td></tr>';
                    } else {
                        items.forEach(function (item, idx) {
                            const disabled = !item.is_returnable;
                            const badgeColor = item.is_returnable ? 'badge-soft-info' : 'badge-soft-secondary';
                            html += `
                                <tr class="ret-row ${disabled ? 'table-light text-muted' : ''}">
                                    <td>
                                        <div class="font-weight-bold text-dark">${escapeHtml(item.product_name)}</div>
                                        ${item.variant_label ? `<span class="badge badge-soft-info" style="font-size: 11px;">${escapeHtml(item.variant_label)}</span>` : ''}
                                        ${item.barcode ? `<small class="text-muted ml-1">[${escapeHtml(item.barcode)}]</small>` : ''}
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
                                               class="form-control form-control-sm text-center font-weight-bold ret-qty-input">
                                    </td>
                                    <td>
                                        <input type="number" name="ret_price[${idx}]" step="0.01" min="0"
                                               value="${parseFloat(item.price).toFixed(2)}" ${disabled ? 'readonly' : ''}
                                               class="form-control form-control-sm text-right ret-price-input">
                                    </td>
                                    <td>
                                        <select name="ret_condition[${idx}]" class="form-control form-control-sm ret-cond-select" ${disabled ? 'disabled' : ''}>
                                            <option value="good">Good Stock</option>
                                            <option value="damaged">Damaged</option>
                                        </select>
                                    </td>
                                    <td class="text-right font-weight-bold text-dark ret-line-total">0.00</td>
                                    <td class="text-center text-muted">-</td>
                                </tr>
                            `;
                        });
                    }
                    $('#returnItemsBody').html(html);
                    recalculateTotals();
                }).fail(function () {
                    $('#returnItemsBody').html('<tr><td colspan="7" class="text-center py-4 text-danger">Failed to load invoice items.</td></tr>');
                });
            });

            @if (!empty($selectedSaleId))
                $('#original_sale_id').val("{{ $selectedSaleId }}").trigger('change');
            @endif

            // Add Replacement Product on Select2 selection
            $('#repProductSearch').on('select2:select', function (e) {
                const p = e.params.data;
                $(this).val(null).trigger('change');
                if (!p) return;

                if (parseFloat(p.available_stock) <= 0) {
                    alert('Selected replacement product is out of stock (0 available) in this warehouse.');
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
                    ? `<div class="mt-1"><span class="badge badge-soft-info">${escapeHtml(p.variant_name)} (${escapeHtml(p.size)} - ${escapeHtml(p.color_val)})</span> ${p.barcode ? `<small class="text-muted">[${escapeHtml(p.barcode)}]</small>` : ''}</div>`
                    : (p.sku ? `<small class="text-muted d-block">SKU: ${escapeHtml(p.sku)}</small>` : '');

                const rowHtml = `
                    <tr class="rep-row" data-key="${escapeHtml(rowKey)}" data-stock="${p.available_stock}">
                        <td>
                            <div class="font-weight-bold text-dark">${escapeHtml(p.item_name)}</div>
                            ${varDetails}
                            <input type="hidden" name="rep_product_id[${idx}]" value="${p.product_id}">
                            <input type="hidden" name="rep_color[${idx}]" value="${escapeHtml(p.variant_data || '')}">
                        </td>
                        <td class="text-center">
                            <span class="badge badge-soft-success font-weight-bold">${p.available_stock} ${escapeHtml(p.unit)}</span>
                        </td>
                        <td>
                            <input type="number" name="rep_qty[${idx}]" step="1" min="1" max="${p.available_stock}" value="1"
                                   class="form-control form-control-sm text-center font-weight-bold rep-qty-input">
                        </td>
                        <td>
                            <input type="number" name="rep_price[${idx}]" step="0.01" min="0" value="${parseFloat(p.price).toFixed(2)}"
                                   class="form-control form-control-sm text-right rep-price-input">
                        </td>
                        <td>
                            <input type="number" name="rep_disc[${idx}]" step="0.01" min="0" value="0"
                                   class="form-control form-control-sm text-right rep-disc-input">
                        </td>
                        <td class="text-right font-weight-bold text-dark rep-line-total">${parseFloat(p.price).toFixed(2)}</td>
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
                    $('#replacementItemsBody').html('<tr id="repEmptyRow"><td colspan="7" class="text-center py-4 text-muted">Search and add the new replacement product(s) above.</td></tr>');
                }
                recalculateTotals();
            });

            $(document).on('input', '.ret-qty-input, .ret-price-input, .rep-qty-input, .rep-price-input, .rep-disc-input, #extra_discount, #extraPaidAmountInput', function () {
                if ($(this).is('#extraPaidAmountInput')) {
                    updateExtraPaidValidation();
                } else {
                    recalculateTotals();
                }
            });

            $(document).on('change blur', '.ret-qty-input, .rep-qty-input', function () {
                if ($(this).hasClass('ret-qty-input')) {
                    const maxAttr = $(this).attr('max');
                    let val = parseFloat($(this).val());
                    if (isNaN(val) || val < 0) {
                        $(this).val(0);
                    } else if (maxAttr !== undefined && val > parseFloat(maxAttr)) {
                        alert('Cannot return more than available quantity (' + maxAttr + ').');
                        $(this).val(parseFloat(maxAttr));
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

            function filterAccountsDropdown($select, modeType) {
                const wantBank = (modeType === 'extra_bank' || modeType === 'bank_refund');
                let firstMatch = '';
                $select.find('option').each(function () {
                    const val = $(this).val();
                    if (!val) return;
                    const t = $(this).data('type');
                    const show = wantBank ? (t === 'bank') : (t === 'cash');
                    $(this).toggle(show).prop('disabled', !show);
                    if (show && !firstMatch) firstMatch = val;
                });
                if (!firstMatch) {
                    // Fallback: enable all non-empty if specific filter had none
                    $select.find('option').each(function () {
                        if ($(this).val()) {
                            $(this).show().prop('disabled', false);
                            if (!firstMatch) firstMatch = $(this).val();
                        }
                    });
                }
                $select.val(firstMatch);
            }

            $('#settlementTypeExtra').on('change', function () {
                const st = $(this).val();
                if (st === 'extra_credit') {
                    $('#extraPaidLabel').html('Partial Amount Paid Now (Remaining goes to Ledger)');
                    $('#extraAccountDiv').show();
                    filterAccountsDropdown($('#extraAccountId'), 'extra_cash');
                } else {
                    $('#extraPaidLabel').html('Amount Received Now (Rs) <span class="text-danger">*</span>');
                    $('#extraAccountDiv').show();
                    filterAccountsDropdown($('#extraAccountId'), st);
                    if (currentNetDiff > 0 && (!$('#extraPaidAmountInput').val() || parseFloat($('#extraPaidAmountInput').val()) === 0)) {
                        $('#extraPaidAmountInput').val(currentNetDiff.toFixed(2));
                    }
                }
                updateExtraPaidValidation();
            });

            $('#settlementTypeRefund').on('change', function () {
                const st = $(this).val();
                if (st === 'customer_credit') {
                    $('#refundAccountDiv').addClass('d-none');
                    $('#refundAccountId').prop('disabled', true);
                } else {
                    $('#refundAccountDiv').removeClass('d-none');
                    $('#refundAccountId').prop('disabled', false);
                    filterAccountsDropdown($('#refundAccountId'), st);
                }
            });

            function updateWalkinSettlementAvailability() {
                if (isWalkinCustomer) {
                    $('#optExtraCredit').prop('disabled', true).hide();
                    if ($('#settlementTypeExtra').val() === 'extra_credit') {
                        $('#settlementTypeExtra').val('extra_cash').trigger('change');
                    }
                    $('#optCustomerCredit').prop('disabled', true).hide();
                    if ($('#settlementTypeRefund').val() === 'customer_credit') {
                        $('#settlementTypeRefund').val('cash_refund').trigger('change');
                    }
                    $('#walkinPayWarning').removeClass('d-none');
                    $('#walkinCreditWarning').removeClass('d-none');
                } else {
                    $('#optExtraCredit').prop('disabled', false).show();
                    $('#optCustomerCredit').prop('disabled', false).show();
                    $('#walkinPayWarning').addClass('d-none');
                    $('#walkinCreditWarning').addClass('d-none');
                }
                updateExtraPaidValidation();
            }

            function updateExtraPaidValidation() {
                if (currentNetDiff <= 0.009) {
                    $('#extraPaidValidationHint').text('');
                    $('#extraPaidAmountInput').removeClass('is-invalid');
                    return;
                }
                const st = $('#settlementTypeExtra').val();
                const paid = parseFloat($('#extraPaidAmountInput').val());
                if (st === 'extra_credit') {
                    const rem = Math.max(0, currentNetDiff - (isNaN(paid) ? 0 : paid));
                    $('#extraPaidValidationHint')
                        .removeClass('text-danger text-success')
                        .addClass('text-info')
                        .text('Remaining to Customer Ledger: Rs. ' + rem.toFixed(2));
                    $('#extraPaidAmountInput').removeClass('is-invalid');
                    return;
                }
                if (isNaN(paid) || paid + 0.009 < currentNetDiff) {
                    const shortAmt = currentNetDiff - (isNaN(paid) ? 0 : paid);
                    $('#extraPaidAmountInput').addClass('is-invalid');
                    $('#extraPaidValidationHint')
                        .removeClass('text-success text-muted')
                        .addClass('text-danger')
                        .text('Required: Rs. ' + currentNetDiff.toFixed(2) + ' (Short by Rs. ' + shortAmt.toFixed(2) + ')');
                } else {
                    const change = Math.max(0, paid - currentNetDiff);
                    $('#extraPaidAmountInput').removeClass('is-invalid');
                    $('#extraPaidValidationHint')
                        .removeClass('text-danger text-muted')
                        .addClass('text-success')
                        .text(change > 0.009 ? ('Change to return: Rs. ' + change.toFixed(2)) : 'Full amount matched.');
                }
            }

            function recalculateTotals() {
                let returnTotal = 0;
                $('#returnItemsBody tr.ret-row').each(function () {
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
                currentNetDiff = diff;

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
                    $('#diffHint').text('New product value is higher — customer pays extra difference');

                    $('#extraPaymentSection').removeClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId, #extraPaidAmountInput').prop('disabled', false);
                    if (!$('#extraPaidAmountInput').data('touched') && $('#settlementTypeExtra').val() !== 'extra_credit') {
                        $('#extraPaidAmountInput').val(diff.toFixed(2));
                    }
                    filterAccountsDropdown($('#extraAccountId'), $('#settlementTypeExtra').val());

                    $('#refundCreditSection').addClass('d-none');
                    $('#settlementTypeRefund, #refundAccountId').prop('disabled', true);
                    updateExtraPaidValidation();
                } else if (diff < -0.009) {
                    const absDiff = Math.abs(diff);
                    $box.addClass('diff-refund');
                    $('#diffLabel').text('Instant Refund Due To Customer');
                    $('#diffAmountDisplay').html('<span class="text-success">- Rs. ' + absDiff.toFixed(2) + '</span>');
                    $('#diffHint').text('Returned product is more expensive — pay difference at the moment');
                    $('#walkinRefundAmtLabel').text(absDiff.toFixed(2));

                    $('#extraPaymentSection').addClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId, #extraPaidAmountInput').prop('disabled', true);

                    $('#refundCreditSection').removeClass('d-none');
                    $('#settlementTypeRefund').prop('disabled', false);
                    if ($('#settlementTypeRefund').val() !== 'customer_credit') {
                        $('#refundAccountDiv').removeClass('d-none');
                        $('#refundAccountId').prop('disabled', false);
                        filterAccountsDropdown($('#refundAccountId'), $('#settlementTypeRefund').val());
                    }
                } else {
                    $box.addClass('diff-even');
                    $('#diffLabel').text('Even Exchange');
                    $('#diffAmountDisplay').text('Rs. 0.00');
                    $('#diffHint').text(returnTotal > 0 ? 'Equal value exchange — no payment or refund needed' : 'Select returned & replacement product(s)');

                    $('#extraPaymentSection, #refundCreditSection').addClass('d-none');
                    $('#settlementTypeExtra, #extraAccountId, #extraPaidAmountInput, #settlementTypeRefund, #refundAccountId').prop('disabled', true);
                }
            }

            $('#extraPaidAmountInput').on('input', function () {
                $(this).data('touched', true);
            });

            function resetReturnItems(message) {
                $('#origInvoiceBanner').addClass('d-none');
                $('#returnItemsBody').html(`<tr id="retEmptyRow"><td colspan="7" class="text-center py-4 text-muted">${escapeHtml(message)}</td></tr>`);
                recalculateTotals();
            }

            $(document).on('focus', '.ret-qty-input, .rep-qty-input, #extraPaidAmountInput', function () {
                $(this).select();
            });

            updateWalkinSettlementAvailability();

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
                    alert('Please add/enter quantity (> 0) for at least one returned product.');
                    return false;
                }

                if ($('.rep-row').length === 0) {
                    e.preventDefault();
                    alert('Please add at least one replacement product.');
                    return false;
                }

                // Client-side validation for price difference & Walk-in rules
                if (currentNetDiff > 0.009) {
                    const st = $('#settlementTypeExtra').val();
                    const acc = $('#extraAccountId').val();
                    const paid = parseFloat($('#extraPaidAmountInput').val());

                    if (isWalkinCustomer && st === 'extra_credit') {
                        e.preventDefault();
                        alert('Walk-in customers cannot take an exchange on credit. Please select Cash or Bank and collect full amount.');
                        return false;
                    }
                    if (st !== 'extra_credit') {
                        if (!acc) {
                            e.preventDefault();
                            alert('Please select a Cash or Bank account to deposit the extra payment.');
                            return false;
                        }
                        if (isNaN(paid) || paid + 0.009 < currentNetDiff) {
                            e.preventDefault();
                            alert('Insufficient extra payment received! Required: Rs. ' + currentNetDiff.toFixed(2));
                            $('#extraPaidAmountInput').focus();
                            return false;
                        }
                    } else if (!isNaN(paid) && paid > 0 && !acc) {
                        e.preventDefault();
                        alert('Please select a Cash or Bank account for the partial payment received.');
                        return false;
                    }
                } else if (currentNetDiff < -0.009) {
                    const st = $('#settlementTypeRefund').val();
                    const acc = $('#refundAccountId').val();
                    if (isWalkinCustomer && st === 'customer_credit') {
                        e.preventDefault();
                        alert('Walk-in customers cannot hold store credit. Please pay the refund immediately via Cash or Bank.');
                        return false;
                    }
                    if (st !== 'customer_credit' && !acc) {
                        e.preventDefault();
                        alert('Please select a Cash or Bank account to issue the refund.');
                        return false;
                    }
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
