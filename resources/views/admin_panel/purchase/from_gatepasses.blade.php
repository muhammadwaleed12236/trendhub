@extends('admin_panel.layout.app')

@section('content')
<div class="main-content">
    <div class="main-content-inner">
        <div class="container-fluid py-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h4 class="fw-bold mb-0">Consolidated Purchase from Inward Gatepasses</h4>
                    <small class="text-muted">Select one or more pending gatepasses of the same vendor to finalize costing &amp; vendor ledger (stock already added on gatepass).</small>
                </div>
                <a href="{{ route('Purchase.home') }}" class="btn btn-outline-secondary btn-sm">Back to Purchases</a>
            </div>

            <form action="{{ route('purchase.store_from_gatepasses') }}" method="POST" id="consolidatedPurchaseForm">
                @csrf
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Vendor <span class="text-danger">*</span></label>
                                <select name="vendor_id" id="gpVendorSelect" class="form-control" required>
                                    <option value="">-- Select Vendor --</option>
                                    @foreach($vendors as $v)
                                        <option value="{{ $v->id }}">{{ $v->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold">Invoice Date <span class="text-danger">*</span></label>
                                <input type="date" name="purchase_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-bold">Note / Reference</label>
                                <input type="text" name="note" class="form-control" placeholder="Optional note...">
                            </div>
                        </div>

                        <div id="pendingGatepassesBox" class="mt-3" style="display:none;">
                            <label class="form-label fw-bold text-primary">Select Pending Inward Gatepasses:</label>
                            <div id="gatepassCheckboxes" class="d-flex flex-wrap gap-2"></div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-light fw-bold">Gatepass Items &amp; Costing</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Product</th>
                                        <th>Variant</th>
                                        <th class="text-center" style="width:90px;">Qty</th>
                                        <th style="width:140px;">Purchase Rate</th>
                                        <th style="width:140px;">Sale Rate</th>
                                        <th style="width:120px;">Item Disc</th>
                                        <th class="text-end" style="width:130px;">Line Total</th>
                                    </tr>
                                </thead>
                                <tbody id="consolidatedItemsBody">
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">Select a vendor and check gatepasses above to load items.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label fw-bold">Subtotal</label>
                                <input type="text" id="gpSubtotal" class="form-control fw-bold" value="0.00" readonly>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">Bill Discount</label>
                                <input type="number" step="0.01" min="0" name="discount" id="gpBillDiscount" class="form-control calc-trigger" value="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">Extra Cost / Bilty</label>
                                <input type="number" step="0.01" min="0" name="extra_cost" id="gpExtraCost" class="form-control calc-trigger" value="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold text-primary">Net Payable</label>
                                <input type="text" id="gpNetPayable" class="form-control fw-bold text-primary" value="0.00" readonly>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">Paid Amount</label>
                                <input type="number" step="0.01" min="0" name="paid_amount" id="gpPaidAmount" class="form-control" value="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold">Payment Account</label>
                                <select name="payment_account_id" class="form-control">
                                    <option value="">-- None --</option>
                                    @foreach($accounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mt-3 text-end">
                            <button type="submit" class="btn btn-primary px-4 fw-bold">Save Consolidated Purchase Invoice</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    let loadedGatepasses = [];

    $('#gpVendorSelect').on('change', function() {
        let vendorId = $(this).val();
        $('#gatepassCheckboxes').empty();
        $('#consolidatedItemsBody').html('<tr><td colspan="7" class="text-center text-muted py-3">Loading...</td></tr>');
        if (!vendorId) {
            $('#pendingGatepassesBox').hide();
            return;
        }
        $.get("{{ url('/purchase/vendor-gatepasses') }}/" + vendorId, function(res) {
            loadedGatepasses = res.gatepasses || [];
            if (loadedGatepasses.length === 0) {
                $('#pendingGatepassesBox').show();
                $('#gatepassCheckboxes').html('<span class="text-danger">No pending gatepasses found for this vendor.</span>');
                $('#consolidatedItemsBody').html('<tr><td colspan="7" class="text-center text-muted py-3">No pending items.</td></tr>');
                return;
            }
            $('#pendingGatepassesBox').show();
            loadedGatepasses.forEach(function(gp) {
                $('#gatepassCheckboxes').append(`
                    <label class="border rounded px-3 py-2 bg-light d-flex align-items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" name="gatepass_ids[]" value="${gp.id}" class="gp-checkbox">
                        <span><strong>${gp.gatepass_no}</strong> (${gp.gatepass_date || ''}) - ${gp.items.length} items</span>
                    </label>
                `);
            });
            $('#consolidatedItemsBody').html('<tr><td colspan="7" class="text-center text-muted py-3">Check one or more gatepasses above.</td></tr>');
        }).fail(function(xhr) {
            $('#pendingGatepassesBox').show();
            $('#gatepassCheckboxes').html('<span class="text-danger">Failed to load gatepasses (HTTP ' + xhr.status + ').</span>');
            $('#consolidatedItemsBody').html('<tr><td colspan="7" class="text-center text-danger py-3">Error loading gatepasses.</td></tr>');
        });
    });

    $(document).on('change', '.gp-checkbox', function() {
        let selectedIds = $('.gp-checkbox:checked').map(function() { return parseInt($(this).val()); }).get();
        let $tbody = $('#consolidatedItemsBody').empty();
        if (selectedIds.length === 0) {
            $tbody.html('<tr><td colspan="7" class="text-center text-muted py-3">Check one or more gatepasses above.</td></tr>');
            recalcTotals();
            return;
        }
        loadedGatepasses.forEach(function(gp) {
            if (!selectedIds.includes(gp.id)) return;
            gp.items.forEach(function(item) {
                let safeColor = $('<div>').text(item.color || '').html().replace(/"/g, '&quot;');
                $tbody.append(`
                    <tr>
                        <td>
                            <input type="hidden" name="product_id[]" value="${item.product_id}">
                            <input type="hidden" name="color[]" value="${safeColor}">
                            <strong>${item.product_name}</strong> <small class="text-muted">(${gp.gatepass_no})</small>
                        </td>
                        <td>${item.variant_label || '-'}</td>
                        <td class="text-center">
                            <input type="number" name="qty[]" class="form-control form-control-sm text-center gp-qty" value="${item.qty}" readonly>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="price[]" class="form-control form-control-sm gp-price calc-trigger" value="${item.default_price}" required>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="sale_price[]" class="form-control form-control-sm gp-sale-price" value="${item.default_sale_price ?? 0}" required>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="item_discount[]" class="form-control form-control-sm gp-disc calc-trigger" value="0">
                        </td>
                        <td class="text-end fw-bold gp-line-total">0.00</td>
                    </tr>
                `);
            });
        });
        recalcTotals();
    });

    $(document).on('input', '.gp-price', function() {
        let val = $(this).val();
        $('.gp-price').not(this).val(val);
        recalcTotals();
    });

    $(document).on('input', '.gp-sale-price', function() {
        let val = $(this).val();
        $('.gp-sale-price').not(this).val(val);
    });

    $(document).on('input', '.calc-trigger', recalcTotals);

    function recalcTotals() {
        let subtotal = 0;
        $('#consolidatedItemsBody tr').each(function() {
            let q = parseFloat($(this).find('.gp-qty').val()) || 0;
            let p = parseFloat($(this).find('.gp-price').val()) || 0;
            let d = parseFloat($(this).find('.gp-disc').val()) || 0;
            let line = Math.max(0, (q * p) - d);
            $(this).find('.gp-line-total').text(line.toFixed(2));
            subtotal += line;
        });
        let billDisc = parseFloat($('#gpBillDiscount').val()) || 0;
        let extra = parseFloat($('#gpExtraCost').val()) || 0;
        let net = Math.max(0, subtotal - billDisc + extra);
        $('#gpSubtotal').val(subtotal.toFixed(2));
        $('#gpNetPayable').val(net.toFixed(2));
    }
});
</script>
@endpush
