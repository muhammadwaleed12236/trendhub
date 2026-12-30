@extends('admin_panel.layout.app')

@section('content')
    <style>
        /* ====== Look & Feel ====== */
        .gp-shell {
            max-width: 1200px;
            margin-inline: auto
        }

        .gp-card {
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 4px 16px rgba(16, 24, 40, .06)
        }

        .gp-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 14px;
            border-bottom: 1px solid #eef2f7
        }

        .gp-head h6 {
            margin: 0;
            font-weight: 700;
            letter-spacing: .2px
        }

        .gp-body {
            padding: 12px
        }

        .gp-row {
            display: grid;
            gap: 10px
        }

        .gp-2 {
            grid-template-columns: repeat(2, 1fr)
        }

        .gp-3 {
            grid-template-columns: repeat(3, 1fr)
        }

        .gp-4 {
            grid-template-columns: repeat(4, 1fr)
        }

        @media (max-width: 1100px) {

            .gp-2,
            .gp-3,
            .gp-4 {
                grid-template-columns: 1fr
            }
        }

        label {
            font-size: .82rem;
            color: #6b7280;
            margin-bottom: 4px
        }

        .form-control,
        .form-select {
            height: 34px;
            padding: .28rem .55rem;
            font-size: .9rem;
            border-radius: 9px
        }

        .select2-container--default .select2-selection--single {
            height: 34px;
            border-radius: 9px;
            border-color: #dfe3ea
        }

        .select2-selection__rendered {
            line-height: 32px !important
        }

        .select2-selection__arrow {
            height: 34px
        }

        /* ====== Items table ====== */
        .table-sm th,
        .table-sm td {
            padding: .45rem .55rem;
            vertical-align: middle
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 700;
            border-bottom: 1px solid #eaeef4
        }

        .table tbody tr:hover {
            background: #fafafa
        }

        .compact {
            --bs-table-bg: #fff;
            border: 1px solid #edf0f5;
            border-radius: 10px;
            overflow: hidden
        }

        .table-responsive {
            overflow: visible
        }

        /* dropdowns should escape */

        /* ====== Search dropdown ====== */
        .searchWrap {
            position: relative
        }

        .searchResults {
            position: absolute;
            inset: calc(100% + 2px) 0 auto 0;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            box-shadow: 0 12px 22px rgba(16, 24, 40, .12);
            max-height: 220px;
            overflow: auto;
            z-index: 9999;
            display: none
        }

        .searchResults .result {
            padding: .5rem .65rem;
            font-size: .92rem;
            display: flex;
            justify-content: space-between;
            gap: 10px;
            cursor: pointer
        }

        .searchResults .result:hover {
            background: #f1f5f9
        }

        .result small {
            color: #6b7280
        }

        /* ====== Footer actions ====== */
        .gp-foot {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 10px 14px;
            border-top: 1px solid #eef2f7;
            background: #fcfcfd;
            border-bottom-left-radius: 14px;
            border-bottom-right-radius: 14px
        }

        .btn-slim {
            --bs-btn-padding-y: .35rem;
            --bs-btn-padding-x: .7rem;
            --bs-btn-font-size: .86rem;
            border-radius: 10px
        }

        .remove-row {
            min-height: 30px;
            min-width: 30px;
            padding: 2px 6px;
            font-size: 14px
        }

        /* ///////////////////////////// */
        /* ///////////////////////////////// */
        /* //////////////////////////////// */

        .gp-actions-center {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

        /* .gp-action-btn {
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 6px;
      background: #f8f9fa;
      text-decoration: none;
      color: #333;
      font-size: 14px;
    } */

        .gp-action-btn:hover {
            background: #e9ecef;
        }

        .gp-action-btn.danger {
            color: #dc3545;
        }

        .gp-action-btn {
            width: 60px;
            /* width kam */
            height: 60px;
            /* height zyada */
            padding: 10px;

            display: flex;
            flex-direction: column;
            /* icon upar, text neeche */
            align-items: center;
            justify-content: center;
            gap: 6px;

            background-color: #f1f3f5;
            border-radius: 10px;
            text-decoration: none;
            color: #333;
            font-size: 13px;
        }

        .gp-action-btn i {
            font-size: 20px;
        }
    </style>

    <div class="container-fluid mb-3" style="padding:10px 10px 0px 10px;">

        <!-- ROW 1 : Title + Back -->
        <div class="gp-header row align-items-center mb-2">

            <!-- Left : Title -->
            <div class="col-md-3">
                <div class="gp-title">
                    <h5 class="mb-0 fw-semibold">Add Inward Gatepass</h5>
                    <small class="text-muted">Create & manage inward stock entries</small>
                </div>
            </div>

            <div class="col-md-9 text-end">
                <a href="{{ route('InwardGatepass.home') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fa fa-arrow-left"></i> Back
                </a>
            </div>
        </div>
    </div>

    <div class="gp-card">
        <div class="gp-head" style="background: #f8fafc;">
            <h6><i class="fas fa-truck-loading text-primary me-2"></i>New Inward Gatepass (Stock Entry Only)</h6>
            <div class="d-flex gap-2">
                <button form="gatepassForm" class="btn btn-primary btn-slim px-3"><i class="fas fa-save me-1"></i> Save Gatepass</button>
            </div>
        </div>

        <div class="gp-body">
            @if ($errors->any())
                <div class="alert alert-danger py-2 px-3 mb-2">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if (session('success'))
                <div class="alert alert-success py-2 px-3 mb-2">{{ session('success') }}</div>
            @endif

            <form action="{{ route('store.InwardGatepass') }}" method="POST" id="gatepassForm">
                @csrf

                <div class="row g-3 mb-3 p-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                    @if(auth()->check() && (auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('super admin') || auth()->user()->hasRole('super-admin')))
                        <div class="col-md-3">
                            <label class="fw-bold text-dark">Branch</label>
                            <select name="branch_id" class="form-select">
                                <option value="">-- Select Branch --</option>
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}" {{ old('branch_id') == $b->id ? 'selected' : '' }}>
                                        {{ $b->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-3">
                        <label class="fw-bold text-dark">Vendor <span class="text-danger">*</span></label>
                        <div class="d-flex gap-1">
                            <div style="flex:1;">
                                <select name="vendor_id" id="vendor_id" class="form-select select2" required>
                                    <option value="">-- Select Vendor --</option>
                                    @foreach ($vendors as $item)
                                        <option value="{{ $item->id }}" {{ old('vendor_id') == $item->id ? 'selected' : '' }}>
                                            {{ $item->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="$('#vendorModal').modal('show')" title="Add New Vendor">
                                <i class="fa fa-plus"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="fw-bold text-dark">Warehouse <span class="text-danger">*</span></label>
                        <select name="warehouse_id" id="warehouse_id" class="form-select select2" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" {{ old('warehouse_id', $warehouses->first()->id ?? '') == $wh->id ? 'selected' : '' }}>
                                    {{ $wh->warehouse_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="fw-bold text-dark">Gatepass Date <span class="text-danger">*</span></label>
                        <input type="date" name="gatepass_date" class="form-control" value="{{ old('gatepass_date', date('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="fw-bold text-dark">Note / Remarks</label>
                        <input type="text" name="note" class="form-control" placeholder="Optional note..." value="{{ old('note') }}">
                    </div>
                </div>


                {{-- 1. Product Search / Auto-Create (Quick-Purchase Style, No Costing) --}}
                <div class="border rounded p-3 mb-3" style="background: #ffffff; border-color: #dbeafe !important;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-primary mb-0"><i class="fas fa-box-open me-1"></i> Select Existing Product or Create New</h6>
                        <span id="gpProductModeBadge" class="badge bg-secondary">New Product</span>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="fw-bold d-block">Category <span class="text-danger">*</span></label>
                            <select id="gpInlineCategoryId" class="form-control select2">
                                <option value="">-- All Categories --</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="fw-bold d-block">Sub Category</label>
                            <select id="gpInlineSubCategoryId" class="form-control select2">
                                <option value="">-- Select Sub Category --</option>
                            </select>
                        </div>
                        <div class="col-md-4 position-relative">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="fw-bold mb-0">Base Product Name <span class="text-danger">*</span></label>
                                <small id="gpSearchCountBadge" class="text-primary fw-bold"></small>
                            </div>
                            <input type="hidden" id="gpInlineProductId">
                            <input type="text" id="gpInlineProductName" class="form-control" placeholder="Type product name to search or create new..." autocomplete="off">
                            <div id="gpInlineSearchDropdown" class="list-group shadow position-absolute w-100 bg-white border rounded" style="z-index: 2050; max-height: 240px; overflow-y: auto; display: none; top: 100%; left: 0;"></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong style="font-size:13px;"><i class="fas fa-layer-group text-primary me-1"></i> Variants &amp; Received Qty (No Costing)</strong>
                        <button type="button" id="gpInlineAddVariantBtn" class="btn btn-sm btn-outline-primary">+ Add Variant</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th>SIZE *</th>
                                    <th>COLOR *</th>
                                    <th style="width:140px;">RECEIVED QTY *</th>
                                    <th style="width:60px;"></th>
                                </tr>
                            </thead>
                            <tbody id="gpInlineVariantsBody">
                                <tr>
                                    <td><input type="text" class="form-control gp-in-size" placeholder="e.g. M, L, XL"></td>
                                    <td><input type="text" class="form-control gp-in-color" placeholder="e.g. Red, Blue"></td>
                                    <td><input type="number" class="form-control gp-in-qty text-end" min="0" value="0"></td>
                                    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-in-remove">X</button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <button type="button" id="gpInlineAddToListBtn" class="btn btn-success btn-sm px-3 fw-bold">
                            <i class="fas fa-plus-circle me-1"></i> Add Product / Variants to Gatepass
                        </button>
                        <div><strong>Total Qty: <span id="gpInlineTotalQty">0</span></strong></div>
                    </div>
                </div>

                {{-- Items table --}}
                <div class="table-responsive compact mb-2">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr class="text-center">
                                <th style="min-width:240px;">Product</th>
                                <th style="min-width:140px;">Variant</th>
                                <th style="min-width:100px;">Item Code</th>
                                <th style="min-width:100px;">Brand</th>
                                <th style="min-width:80px;">Unit</th>
                                <th style="min-width:90px;">Qty</th>
                                <th style="width:80px">Action</th>
                            </tr>
                        </thead>
                        <tbody id="gatepassItems">
                            <tr>
                                <td class="searchWrap">
                                    <input type="hidden" name="product_id[]" class="product_id">
                                    <input type="hidden" name="color[]" class="variant_color_json">
                                    <input type="text" class="form-control productSearch"
                                        placeholder="Search product by name/code" autocomplete="off">
                                    <div class="searchResults"></div>
                                </td>
                                <td><input type="text" class="form-control variant_label" readonly placeholder="-"></td>
                                <td><input type="text" name="item_code[]" class="form-control" readonly></td>
                                <td><input type="text" name="brand[]" class="form-control" value="" readonly></td>
                                <td><input type="text" name="unit[]" class="form-control" readonly></td>
                                <td><input type="number" name="qty[]" class="form-control quantity text-end"
                                        min="1" value="1"></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-danger btn-slim remove-row">X</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="gp-foot">
                    <div class="me-auto"><strong>Total Gatepass Qty: <span id="gpItemsTotalQty">1</span></strong></div>
                    <button type="submit" class="btn btn-primary btn-slim px-4">Submit Gatepass</button>
                </div>
            </form>
            <!-- Modal for Add/Edit Vendor -->
<div class="modal fade" id="vendorModal">
    <div class="modal-dialog">
        <form action="{{ url('vendor/store') }}" method="POST">@csrf
            <input type="hidden" id="vendor_id" name="id">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add/Edit Vendor</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <input class="form-control" name="name" id="vname" placeholder="Name" required>
                    </div>
                    <div class="mb-2">
                        <input class="form-control" name="opening_balance" id="opening_balance" placeholder="Opening Balance" required>
                    </div>
                    <div class="mb-2">
                        <input class="form-control" name="phone" id="vphone" placeholder="Phone">
                    </div>
                    <div class="mb-2">
                        <textarea class="form-control" name="address" id="vaddress" placeholder="Address"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary">Save</button>
                </div>
            </div>
        </form>
    </div>
</div>

        </div>
    </div>
    </div>
    
@endsection

{{-- libs --}}
<script src="{{ asset('assets/js/jquery.min.js') }}"></script>
<link href="{{ asset('assets/vendors/select2/css/select2.min.css') }}" rel="stylesheet" />
<script src="{{ asset('assets/vendors/select2/js/select2.min.js') }}"></script>

<script>
$(document).ready(function () {
    // Initialize DataTable
    $('.datanew').DataTable();

    // Clear modal fields function
    window.clearVendor = function () {
        $('#vendor_id').val('');
        $('#vname').val('');
        $('#opening_balance').val('').prop('readonly', false);  // Allow editing
        $('#vphone').val('');
        $('#vaddress').val('');
    };

    // Edit Vendor functionality
    $('.btn-edit-vendor').click(function () {
        var row = $(this).closest('tr');
        var id = $(this).data('id');
        var name = row.find('td:eq(1)').text().trim();
        var phone = row.find('td:eq(2)').text().trim();
        var balance = row.find('td:eq(3)').text().trim();
        var address = row.find('td:eq(4)').text().trim();

        // Populate modal with vendor data
        $('#vendor_id').val(id);
        $('#vname').val(name);
        $('#vphone').val(phone);
        $('#opening_balance').val(balance).prop('readonly', true);  // Prevent editing opening balance
        $('#vaddress').val(address);

        var modal = new bootstrap.Modal(document.getElementById('vendorModal'));
        modal.show();  // Show the modal
    });
});
</script>



<script>
    $(function() {
        $('.select2').select2({
            width: '100%',
            placeholder: 'Select One',
            allowClear: true
        });

        function escapeHtml(t) {
            return String(t || '').replace(/[&<>"'`=\/]/g, s => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
                '/': '&#47;',
                '`': '&#96;',
                '=': '&#61;'
            } [s]))
        }

        function appendBlankRow() {
            $('#gatepassItems').append(`
      <tr>
        <td class="searchWrap">
          <input type="hidden" name="product_id[]" class="product_id">
          <input type="hidden" name="color[]" class="variant_color_json">
          <input type="text" class="form-control productSearch" placeholder="Search product by name/code" autocomplete="off">
          <div class="searchResults"></div>
        </td>
        <td><input type="text" class="form-control variant_label" readonly placeholder="-"></td>
        <td><input type="text" name="item_code[]" class="form-control" readonly></td>
        <td><input type="text" name="brand[]" class="form-control" readonly></td>
        <td><input type="text" name="unit[]" class="form-control" readonly></td>
        <td><input type="number" name="qty[]" class="form-control quantity text-end" min="1" value="1"></td>
        <td class="text-center"><button type="button" class="btn btn-outline-danger btn-slim remove-row">X</button></td>
      </tr>`);
        }

        $('#addRowBtn').on('click', appendBlankRow);

        // live search
        $(document).on('keyup', '.productSearch', function() {
            const $inp = $(this),
                q = $inp.val().trim(),
                $wrap = $inp.closest('.searchWrap'),
                $box = $wrap.find('.searchResults');
            if (!q) {
                $box.hide().empty();
                return;
            }
            $.get("{{ route('search-products') }}", {
                q
            }, function(data) {
                let html = '';
                (data || []).forEach(p => {
                    const brand = p.brand && p.brand.name ? p.brand.name : '';
                    html += `
          <div class="result"
               data-id="${p.id||''}"
               data-name="${escapeHtml(p.item_name||'')}"
               data-code="${escapeHtml(p.item_code||'')}"
               data-brand="${escapeHtml(brand)}"
               data-unit="${escapeHtml(p.unit_id||'')}">
            <span>${escapeHtml(p.item_name||'')} <small>(${escapeHtml(p.item_code||'')})</small></span>
            <small>${escapeHtml(brand)}</small>
          </div>`;
                });
                $box.html(html).show();
            });
        });

        // select from dropdown
        $(document).on('click', '.searchResults .result', function() {
            const $r = $(this),
                $tr = $r.closest('tr');
            $tr.find('.product_id').val($r.data('id'));
            $tr.find('.productSearch').val($r.data('name'));
            $tr.find('input[name="item_code[]"]').val($r.data('code'));
            $tr.find('input[name="brand[]"]').val($r.data('brand'));
            $tr.find('input[name="unit[]"]').val($r.data('unit'));
            $r.parent().hide().empty();

            if ($('#gatepassItems tr:last .product_id').val()) {
                appendBlankRow();
                $('#gatepassItems tr:last .productSearch').focus();
            }
        });

        // click outside hides dropdown
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.searchWrap').length) {
                $('.searchResults').hide().empty();
            }
        });

        // remove row
        $(document).on('click', '.remove-row', function() {
            if ($('#gatepassItems tr').length > 1) $(this).closest('tr').remove();
        });

        // submit guard
        $('#gatepassForm').on('submit', function(e) {
            $('#gatepassItems tr').each(function() {
                if (!$(this).find('.product_id').val()) $(this).remove();
            });
            if (!$('input.product_id').filter(function() {
                    return $(this).val();
                }).length) {
                e.preventDefault();
                Swal.fire('Error', 'Please add at least one product for the gatepass', 'error');
            }
        });

        // prevent accidental submit on Enter in inputs
        $('#gatepassForm').on('keypress', function(e) {
            if (e.key === 'Enter' && e.target.type !== 'textarea') {
                e.preventDefault();
            }
        });
    });
</script>

<!-- Quick Product & Variants Modal (No Costing) -->
<div class="modal fade" id="quickGpProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Quick Add Product / Variants (Stock Only)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="fw-bold">Select Existing Product (Optional)</label>
                        <select id="gpQuickExistingProduct" class="form-select" style="width:100%;">
                            <option value="">-- Create New Product --</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="fw-bold">Product Name <span class="text-danger">*</span></label>
                        <input type="text" id="gpQuickProductName" class="form-control" placeholder="Enter product name">
                    </div>
                    <div class="col-md-6">
                        <label class="fw-bold">Category <span class="text-danger">*</span></label>
                        <select id="gpQuickCategoryId" class="form-select">
                            <option value="">Select Category</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong style="font-size:13px;">Variants &amp; Received Qty (No Costing)</strong>
                    <button type="button" id="gpAddVariantRowBtn" class="btn btn-sm btn-outline-primary">+ Add Variant</button>
                </div>
                <table class="table table-sm table-bordered">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Color</th>
                            <th style="width:130px;">Received Qty</th>
                            <th style="width:50px;"></th>
                        </tr>
                    </thead>
                    <tbody id="gpQuickVariantsBody">
                        <tr>
                            <td><input type="text" class="form-control gp-v-size" placeholder="e.g. M"></td>
                            <td><input type="text" class="form-control gp-v-color" placeholder="e.g. Black"></td>
                            <td><input type="number" class="form-control gp-v-qty text-end" min="0" value="1"></td>
                            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-v-remove">X</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" id="gpSaveQuickProductBtn" class="btn btn-success btn-sm">Add to Gatepass</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#gpQuickExistingProduct').select2({
        dropdownParent: $('#quickGpProductModal'),
        placeholder: 'Search existing product or leave empty to create new...',
        allowClear: true,
        ajax: {
            url: "{{ route('purchase.quick_search_products') }}",
            dataType: 'json',
            delay: 250,
            data: function(params) { return { q: params.term || '' }; },
            processResults: function(data) { return { results: data.results || data }; }
        }
    }).on('select2:select', function(e) {
        let data = e.params.data;
        $('#gpQuickProductName').val(data.item_name || data.text).prop('readonly', true);
        if (data.category_id) $('#gpQuickCategoryId').val(data.category_id);
        let $tbody = $('#gpQuickVariantsBody').empty();
        let variants = data.variants || [];
        if (variants.length > 0) {
            variants.forEach(function(v) {
                $tbody.append(`
                    <tr>
                        <td><input type="text" class="form-control gp-v-size" value="${v.size || ''}"></td>
                        <td><input type="text" class="form-control gp-v-color" value="${v.color || ''}"></td>
                        <td><input type="number" class="form-control gp-v-qty text-end" min="0" value="0"></td>
                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-v-remove">X</button></td>
                    </tr>
                `);
            });
        } else {
            $('#gpAddVariantRowBtn').trigger('click');
        }
    }).on('select2:clear', function() {
        $('#gpQuickProductName').val('').prop('readonly', false);
        $('#gpQuickVariantsBody').html(`
            <tr>
                <td><input type="text" class="form-control gp-v-size" placeholder="e.g. M"></td>
                <td><input type="text" class="form-control gp-v-color" placeholder="e.g. Black"></td>
                <td><input type="number" class="form-control gp-v-qty text-end" min="0" value="1"></td>
                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-v-remove">X</button></td>
            </tr>
        `);
    });

    $('#gpAddVariantRowBtn').on('click', function() {
        $('#gpQuickVariantsBody').append(`
            <tr>
                <td><input type="text" class="form-control gp-v-size" placeholder="e.g. L"></td>
                <td><input type="text" class="form-control gp-v-color" placeholder="e.g. White"></td>
                <td><input type="number" class="form-control gp-v-qty text-end" min="0" value="1"></td>
                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-v-remove">X</button></td>
            </tr>
        `);
    });

    $(document).on('click', '.gp-v-remove', function() {
        if ($('#gpQuickVariantsBody tr').length > 1) $(this).closest('tr').remove();
    });

    // Inline Quick-Purchase Style Search & Variants
    let gpSearchTimer = null;
    function searchInlineProducts() {
        let q = $('#gpInlineProductName').val().trim();
        let catId = $('#gpInlineCategoryId').val();
        if (!q && !catId) {
            $('#gpInlineSearchDropdown').hide().empty();
            $('#gpSearchCountBadge').text('');
            return;
        }
        $.get("{{ route('purchase.quick_search_products') }}", { q: q, category_id: catId }, function(res) {
            let items = res.results || res || [];
            if (catId) {
                items = items.filter(p => String(p.category_id) === String(catId));
            }
            let $dd = $('#gpInlineSearchDropdown').empty();
            if (items.length > 0) {
                $('#gpSearchCountBadge').text(items.length + ' Found');
                items.forEach(function(p) {
                    let vCount = (p.variants || []).length;
                    let $row = $(`
                        <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2" style="cursor:pointer;">
                            <div>
                                <strong>[${p.item_code || ''}] ${p.item_name || p.text}</strong>
                                <div class="small text-muted">${vCount} variants</div>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm">Select</button>
                        </div>
                    `);
                    $row.on('click', function() {
                        $('#gpInlineProductId').val(p.id);
                        $('#gpInlineProductName').val(p.item_name || p.text);
                        if (p.category_id) {
                            $('#gpInlineCategoryId').val(p.category_id).trigger('change.select2');
                            let $sub = $('#gpInlineSubCategoryId').empty().append('<option value="">-- Select Sub Category --</option>');
                            $.get("{{ url('/get-subcategories') }}/" + p.category_id, function(subs) {
                                (subs || []).forEach(function(s) {
                                    $sub.append(`<option value="${s.id}">${s.name}</option>`);
                                });
                                if (p.sub_category_id) {
                                    $sub.val(p.sub_category_id);
                                }
                                $sub.trigger('change.select2');
                            });
                        }
                        $('#gpProductModeBadge').removeClass('bg-secondary').addClass('bg-success').text('Existing Product Selected');
                        $dd.hide();

                        let $tbody = $('#gpInlineVariantsBody').empty();
                        if (vCount > 0) {
                            p.variants.forEach(function(v) {
                                $tbody.append(`
                                    <tr>
                                        <td><input type="text" class="form-control gp-in-size" value="${v.size || ''}"></td>
                                        <td><input type="text" class="form-control gp-in-color" value="${v.color || ''}"></td>
                                        <td><input type="number" class="form-control gp-in-qty text-end" min="0" value="0"></td>
                                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-in-remove">X</button></td>
                                    </tr>
                                `);
                            });
                        } else {
                            $('#gpInlineAddVariantBtn').trigger('click');
                        }
                    });
                    $dd.append($row);
                });
                $dd.show();
            } else {
                $('#gpSearchCountBadge').text('New Product');
                $dd.hide().empty();
            }
        });
    }

    $('#gpInlineProductName').on('input', function() {
        $('#gpInlineProductId').val('');
        $('#gpProductModeBadge').removeClass('bg-success').addClass('bg-secondary').text('New Product');
        clearTimeout(gpSearchTimer);
        gpSearchTimer = setTimeout(searchInlineProducts, 100);
    });

    $('#gpInlineCategoryId').on('change', function() {
        let catId = $(this).val();
        let $sub = $('#gpInlineSubCategoryId').empty().append('<option value="">-- Select Sub Category --</option>');
        if (catId) {
            $.get("{{ url('/get-subcategories') }}/" + catId, function(subs) {
                (subs || []).forEach(function(s) {
                    $sub.append(`<option value="${s.id}">${s.name}</option>`);
                });
                $sub.trigger('change.select2');
            });
        }
        if (!$('#gpInlineProductId').val()) {
            searchInlineProducts();
        }
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('#gpInlineProductName, #gpInlineSearchDropdown').length) {
            $('#gpInlineSearchDropdown').hide();
        }
    });

    $('#gpInlineAddVariantBtn').on('click', function() {
        $('#gpInlineVariantsBody').append(`
            <tr>
                <td><input type="text" class="form-control gp-in-size" placeholder="e.g. L"></td>
                <td><input type="text" class="form-control gp-in-color" placeholder="e.g. Black"></td>
                <td><input type="number" class="form-control gp-in-qty text-end" min="0" value="0"></td>
                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-in-remove">X</button></td>
            </tr>
        `);
    });

    $(document).on('click', '.gp-in-remove', function() {
        if ($('#gpInlineVariantsBody tr').length > 1) $(this).closest('tr').remove();
    });

    $('#gpInlineAddToListBtn').on('click', function() {
        let productId = $('#gpInlineProductId').val();
        let name = $('#gpInlineProductName').val().trim();
        let catId = $('#gpInlineCategoryId').val();
        if (!name) { Swal.fire('Error', 'Base Product Name is required.', 'error'); return; }
        if (!productId && !catId) { Swal.fire('Error', 'Category is required for new product.', 'error'); return; }

        let sizes = [], colors = [], qtys = [];
        $('#gpInlineVariantsBody tr').each(function() {
            let q = parseFloat($(this).find('.gp-in-qty').val()) || 0;
            if (q > 0) {
                sizes.push($(this).find('.gp-in-size').val());
                colors.push($(this).find('.gp-in-color').val());
                qtys.push(q);
            }
        });

        if (qtys.length === 0) {
            Swal.fire('Warning', 'Please enter Qty > 0 for at least one variant.', 'warning');
            return;
        }

        let $btn = $(this);
        let origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Adding...');

        $.post("{{ route('InwardGatepass.quick_product') }}", {
            _token: "{{ csrf_token() }}",
            product_id: productId,
            base_product_name: name,
            category_id: catId,
            sub_category_id: $('#gpInlineSubCategoryId').val(),
            variant_size: sizes,
            variant_color: colors,
            qty: qtys
        }, function(res) {
            $btn.prop('disabled', false).html(origHtml);
            if (res.success && res.rows.length > 0) {
                $('#gatepassItems tr').each(function() {
                    if (!$(this).find('.product_id').val()) $(this).remove();
                });
                res.rows.forEach(function(r) {
                    let safeJson = $('<div>').text(r.variant_json).html().replace(/"/g, '&quot;');
                    $('#gatepassItems').append(`
                        <tr>
                            <td class="searchWrap">
                                <input type="hidden" name="product_id[]" class="product_id" value="${r.product_id}">
                                <input type="hidden" name="color[]" class="variant_color_json" value="${safeJson}">
                                <input type="text" class="form-control productSearch" value="${r.product_name}" readonly>
                            </td>
                            <td><input type="text" class="form-control variant_label" value="${r.variant_label}" readonly></td>
                            <td><input type="text" name="item_code[]" class="form-control" value="${r.item_code || ''}" readonly></td>
                            <td><input type="text" name="brand[]" class="form-control" value="${r.brand_name || r.brand || ''}" readonly></td>
                            <td><input type="text" name="unit[]" class="form-control" value="Pcs" readonly></td>
                            <td><input type="number" name="qty[]" class="form-control quantity text-end" min="1" value="${r.qty}"></td>
                            <td class="text-center"><button type="button" class="btn btn-outline-danger btn-slim remove-row">X</button></td>
                        </tr>
                    `);
                });
                // Keep Base Product selected so user can easily add more variants
                if (res.rows[0] && res.rows[0].product_id) {
                    $('#gpInlineProductId').val(res.rows[0].product_id);
                }
                $('#gpProductModeBadge').removeClass('bg-secondary').addClass('bg-success').text('Existing Product');
                $('#gpSearchCountBadge').text('');
                $('#gpInlineVariantsBody').html(`
                    <tr>
                        <td><input type="text" class="form-control gp-in-size" placeholder="e.g. M, L, XL"></td>
                        <td><input type="text" class="form-control gp-in-color" placeholder="e.g. Red, Blue"></td>
                        <td><input type="number" class="form-control gp-in-qty text-end" min="0" value="0"></td>
                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gp-in-remove">X</button></td>
                    </tr>
                `);
                recalcInlineTotalQty();
                recalcGatepassTotalQty();
            } else {
                Swal.fire('Warning', 'Please enter Qty > 0 for at least one variant.', 'warning');
            }
        }).fail(function(xhr) {
            $btn.prop('disabled', false).html(origHtml);
            Swal.fire('Error', xhr.responseJSON?.message || 'Failed to add product.', 'error');
        });
    });

    function recalcInlineTotalQty() {
        let total = 0;
        $('#gpInlineVariantsBody .gp-in-qty').each(function() {
            total += parseFloat($(this).val()) || 0;
        });
        $('#gpInlineTotalQty').text(total);
    }

    function recalcGatepassTotalQty() {
        let total = 0;
        $('#gatepassItems .quantity').each(function() {
            total += parseFloat($(this).val()) || 0;
        });
        $('#gpItemsTotalQty').text(total);
    }

    $(document).on('input', '.gp-in-qty', recalcInlineTotalQty);
    $(document).on('input', '#gatepassItems .quantity', recalcGatepassTotalQty);
    $(document).on('click', '.gp-in-remove, #gpAddVariantRowBtn', function() {
        setTimeout(recalcInlineTotalQty, 10);
    });
    $(document).on('click', '.remove-row, #addRowBtn', function() {
        setTimeout(recalcGatepassTotalQty, 10);
    });
    recalcInlineTotalQty();
    recalcGatepassTotalQty();

    $('#gpSaveQuickProductBtn').on('click', function() {
        let productId = $('#gpQuickExistingProduct').val();
        let name = $('#gpQuickProductName').val().trim();
        let catId = $('#gpQuickCategoryId').val();
        if (!name) { Swal.fire('Error', 'Product Name is required.', 'error'); return; }
        if (!productId && !catId) { Swal.fire('Error', 'Category is required for new product.', 'error'); return; }

        let sizes = [], colors = [], qtys = [];
        $('#gpQuickVariantsBody tr').each(function() {
            sizes.push($(this).find('.gp-v-size').val());
            colors.push($(this).find('.gp-v-color').val());
            qtys.push($(this).find('.gp-v-qty').val());
        });

        $.post("{{ route('InwardGatepass.quick_product') }}", {
            _token: "{{ csrf_token() }}",
            product_id: productId,
            base_product_name: name,
            category_id: catId,
            sub_category_id: $('#gpInlineSubCategoryId').val(),
            variant_size: sizes,
            variant_color: colors,
            qty: qtys
        }, function(res) {
            if (res.success && res.rows.length > 0) {
                $('#gatepassItems tr').each(function() {
                    if (!$(this).find('.product_id').val()) $(this).remove();
                });
                res.rows.forEach(function(r) {
                    let safeJson = $('<div>').text(r.variant_json).html().replace(/"/g, '&quot;');
                    $('#gatepassItems').append(`
                        <tr>
                            <td class="searchWrap">
                                <input type="hidden" name="product_id[]" class="product_id" value="${r.product_id}">
                                <input type="hidden" name="color[]" class="variant_color_json" value="${safeJson}">
                                <input type="text" class="form-control productSearch" value="${r.product_name}" readonly>
                            </td>
                            <td><input type="text" class="form-control variant_label" value="${r.variant_label}" readonly></td>
                            <td><input type="text" name="item_code[]" class="form-control" value="${r.item_code || ''}" readonly></td>
                            <td><input type="text" name="brand[]" class="form-control" value="${r.brand_name || r.brand || ''}" readonly></td>
                            <td><input type="text" name="unit[]" class="form-control" value="Pcs" readonly></td>
                            <td><input type="number" name="qty[]" class="form-control quantity text-end" min="1" value="${r.qty}"></td>
                            <td class="text-center"><button type="button" class="btn btn-outline-danger btn-slim remove-row">X</button></td>
                        </tr>
                    `);
                });
                $('#quickGpProductModal').modal('hide');
            } else {
                Swal.fire('Warning', 'Please enter Qty > 0 for at least one variant.', 'warning');
            }
        }).fail(function(xhr) {
            $btn.prop('disabled', false).html(origHtml);
            Swal.fire('Error', xhr.responseJSON?.message || 'Failed to add product.', 'error');
        });
    });
});
</script>
