@extends('admin_panel.layout.app')

@section('content')
<div class="main-content">
    <div class="main-content-inner">
        <div class="container-fluid">
            <div class="page-header d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h4 class="page-title mb-0">
                        <i class="fas fa-box-open text-primary me-2"></i> Opening Stock
                    </h4>
                    <small class="text-muted">Manage warehouse opening stock and view live stock levels.</small>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('warehouse_stocks.index') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-boxes me-1"></i> Warehouse Stock
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" id="openOpeningStockModalBtn" data-toggle="modal" data-target="#openingStockModal" data-bs-toggle="modal" data-bs-target="#openingStockModal">
                        <i class="fas fa-plus me-1"></i> Add Opening Stock
                    </button>
                </div>
            </div>

            <!-- Opening & Live Stock List -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0 fw-bold text-dark">Warehouse Stock List</h6>
                    <div class="d-flex align-items-center gap-2">
                        <form method="GET" action="{{ url('/opening-stock') }}" class="d-inline-flex align-items-center openingBranchForm">
                            @include('admin_panel.reporting.partials.branch_filter')
                        </form>
                        <script>
                            document.addEventListener('DOMContentLoaded', function () {
                                if (window.jQuery) {
                                    $(document).on('change', '.openingBranchForm select[name="branch_id"]', function () {
                                        $(this).closest('form').submit();
                                    });
                                }
                            });
                        </script>
                        <span class="badge bg-light text-dark border">Total Records: {{ $openingEntries->total() }}</span>
                    </div>
                </div>
                @php
                    $__isSuperAdmin = auth()->check() && (auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('super admin') || auth()->user()->hasRole('super-admin'));
                @endphp
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">#</th>
                                    @if($__isSuperAdmin)
                                        <th>Branch</th>
                                    @endif
                                    <th>Warehouse</th>
                                    <th>Product</th>
                                    <th class="text-end">Opening Stock</th>
                                    <th>Updated</th>
                                    <th class="text-center pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($openingEntries as $index => $entry)
                                    @php
                                        $whName = $warehouseMap[$entry->ref_id] ?? 'N/A';
                                        $liveKey = $entry->ref_id . '_' . $entry->product_id;
                                        $liveQty = $liveStocks[$liveKey]->total_pieces ?? 0;
                                    @endphp
                                    <tr>
                                        <td class="ps-3">{{ $openingEntries->firstItem() + $index }}</td>
                                        @if($__isSuperAdmin)
                                            <td><span class="badge bg-info-subtle text-info-emphasis border">{{ $entry->branch->name ?? '—' }}</span></td>
                                        @endif
                                        <td>
                                            <span class="fw-medium">{{ $whName }}</span>
                                        </td>
                                        <td>
                                            @if($entry->product && $entry->product->item_code)
                                                <span class="badge bg-light text-dark border me-1">{{ $entry->product->item_code }}</span>
                                            @endif
                                            {{ $entry->product->item_name ?? 'N/A' }}
                                            @if($entry->note && $entry->note !== 'Opening Stock')
                                                <span class="badge bg-info-subtle text-info ms-1">{{ $entry->note }}</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <span class="badge bg-primary-subtle text-primary fw-semibold px-2 py-1">
                                                {{ number_format($entry->qty ?? 0) }}
                                            </span>
                                        </td>
                                        <td class="text-muted small">
                                            {{ $entry->updated_at ? $entry->updated_at->format('d M Y, h:i A') : '-' }}
                                        </td>
                                        <td class="text-center pe-3">
                                            <button type="button"
                                                class="btn btn-outline-primary btn-sm edit-opening-stock-btn"
                                                data-id="{{ $entry->id }}"
                                                data-date="{{ $entry->updated_at ? $entry->updated_at->format('Y-m-d') : date('Y-m-d') }}"
                                                data-warehouse-id="{{ $entry->ref_id }}"
                                                data-warehouse="{{ $whName }}"
                                                data-product="{{ ($entry->product && $entry->product->item_code ? '[' . $entry->product->item_code . '] ' : '') . ($entry->product->item_name ?? 'N/A') . ($entry->note && $entry->note !== 'Opening Stock' ? ' ' . $entry->note : '') }}"
                                                data-pieces="{{ (int) ($entry->qty ?? 0) }}"
                                                data-remarks="{{ $entry->note ?? 'Opening Stock' }}"
                                                title="Edit Opening Stock">
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-5">
                                            <i class="fas fa-box-open fa-2x mb-2 d-block text-secondary"></i>
                                            No opening stock records found. Click <strong>Add Opening Stock</strong> to get started.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($openingEntries->hasPages())
                    <div class="card-footer bg-white">
                        {{ $openingEntries->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Add Opening Stock Modal -->
<div class="modal fade" id="openingStockModal" tabindex="-1" aria-labelledby="openingStockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="openingStockModalLabel">
                    <i class="fas fa-box-open text-primary me-2"></i> Add Opening Stock
                </h5>
                <button type="button" class="btn-close close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="openingStockForm">
                @csrf
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        @include('admin_panel.vochers.partials.branch_select')
                        <div class="col-md-4">
                            <label for="warehouse_id" class="form-label fw-semibold">Warehouse <span class="text-danger">*</span></label>
                            <select name="warehouse_id" id="warehouse_id" class="form-control" required>
                                <option value="">-- Select Warehouse --</option>
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->warehouse_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label for="opening_date" class="form-label fw-semibold">Date</label>
                            <input type="date" name="opening_date" id="opening_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                            <input type="hidden" name="remarks" id="remarks" value="Opening Stock">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="openingStockTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 65%;">Product <span class="text-danger">*</span></th>
                                    <th style="width: 27%;">Opening Stock <span class="text-danger">*</span></th>
                                    <th style="width: 8%;" class="text-center"></th>
                                </tr>
                            </thead>
                            <tbody id="openingStockRows">
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="addRowBtn">
                            <i class="fas fa-plus me-1"></i> Add Product Row
                        </button>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="saveOpeningStockBtn">
                        <i class="fas fa-save me-1"></i> Save Opening Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Opening Stock Modal -->
<div class="modal fade" id="editOpeningStockModal" tabindex="-1" aria-labelledby="editOpeningStockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="editOpeningStockModalLabel">
                    <i class="fas fa-edit text-primary me-2"></i> Edit Opening Stock
                </h5>
                <button type="button" class="btn-close close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="editOpeningStockForm">
                @csrf
                <input type="hidden" id="edit_stock_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_warehouse_id" class="form-label fw-semibold">Warehouse <span class="text-danger">*</span></label>
                        <select name="warehouse_id" id="edit_warehouse_id" class="form-select" required>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Product</label>
                        <input type="text" id="edit_product_name" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="edit_total_pieces" class="form-label fw-semibold">Opening / Live Stock <span class="text-danger">*</span></label>
                        <input type="number" name="total_pieces" id="edit_total_pieces" class="form-control" min="0" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_opening_date" class="form-label fw-semibold">Date</label>
                        <input type="date" name="opening_date" id="edit_opening_date" class="form-control" value="{{ date('Y-m-d') }}">
                        <input type="hidden" name="remarks" id="edit_remarks">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="updateOpeningStockBtn">
                        <i class="fas fa-save me-1"></i> Update Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('js')
<style>
    .select2-container--open {
        z-index: 99999 !important;
    }
</style>
<script>
$(document).ready(function () {
    let rowIndex = 0;

    function initProductSelect($select) {
        $select.select2({
            dropdownParent: $('#openingStockModal'),
            placeholder: 'Search product by name or code...',
            allowClear: true,
            width: '100%',
            minimumInputLength: 0,
            templateResult: function (item) {
                if (item.loading) return item.text;
                const sku = item.sku ? `<div class="small text-muted">SKU: ${item.sku}</div>` : '';
                return $(`<div><div class="fw-bold">${item.text}</div>${sku}</div>`);
            },
            ajax: {
                url: '{{ route("opening_stock.search-products") }}',
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        q: params.term || '',
                        warehouse_id: $('#warehouse_id').val()
                    };
                },
                processResults: function (data) {
                    return { results: data };
                },
                cache: true
            }
        });
    }

    function addRow() {
        const idx = rowIndex++;
        const html = `
            <tr>
                <td>
                    <select name="items[${idx}][product_id]" class="form-control product-select" required></select>
                </td>
                <td>
                    <input type="number" name="items[${idx}][total_pieces]" class="form-control form-control-sm qty-input" min="1" value="1" required>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger btn-sm remove-row-btn" title="Remove">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </td>
            </tr>
        `;
        const $row = $(html);
        $('#openingStockRows').append($row);
        initProductSelect($row.find('.product-select'));
    }

    // Add initial row
    addRow();

    $('#openOpeningStockModalBtn').on('click', function () {
        $('#openingStockModal').modal('show');
    });

    $('#addRowBtn').on('click', function () {
        addRow();
    });

    $(document).on('click', '.remove-row-btn', function () {
        if ($('#openingStockRows tr').length > 1) {
            $(this).closest('tr').remove();
        } else {
            Swal.fire('Info', 'At least one product row is required.', 'info');
        }
    });

    $('#openingStockForm').on('submit', function (e) {
        e.preventDefault();

        if (!$('#warehouse_id').val()) {
            Swal.fire('Validation Error', 'Please select a warehouse.', 'warning');
            return;
        }

        let hasValidItem = false;
        $('#openingStockRows tr').each(function () {
            const qty = parseInt($(this).find('.qty-input').val() || 0, 10);
            const productId = $(this).find('.product-select').val();
            if (productId && qty > 0) {
                hasValidItem = true;
            }
        });

        if (!hasValidItem) {
            Swal.fire('Validation Error', 'Please select a product and enter at least 1 quantity.', 'warning');
            return;
        }

        const $btn = $('#saveOpeningStockBtn');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

        $.ajax({
            url: '{{ route("opening_stock.store") }}',
            method: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.success) {
                    Swal.fire('Success', res.message, 'success').then(() => {
                        window.location.reload();
                    });
                } else {
                    Swal.fire('Error', res.message || 'Something went wrong.', 'error');
                    $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save Opening Stock');
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to save opening stock.';
                Swal.fire('Error', msg, 'error');
                $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save Opening Stock');
            }
        });
    });

    // Open Edit Opening Stock Modal
    $(document).on('click', '.edit-opening-stock-btn', function () {
        $('#edit_stock_id').val($(this).data('id'));
        $('#edit_opening_date').val($(this).data('date'));
        $('#edit_warehouse_id').val($(this).data('warehouse-id'));
        $('#edit_product_name').val($(this).data('product'));
        $('#edit_total_pieces').val($(this).data('pieces'));
        $('#edit_remarks').val($(this).data('remarks'));
        $('#editOpeningStockModal').modal('show');
    });

    // Submit Edit Opening Stock Form
    $('#editOpeningStockForm').on('submit', function (e) {
        e.preventDefault();
        const stockId = $('#edit_stock_id').val();
        const $btn = $('#updateOpeningStockBtn');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

        $.ajax({
            url: '{{ url("opening-stock") }}/' + stockId + '/update',
            method: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.success) {
                    Swal.fire('Success', res.message, 'success').then(() => {
                        window.location.reload();
                    });
                } else {
                    Swal.fire('Error', res.message || 'Something went wrong.', 'error');
                    $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Update Stock');
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to update opening stock.';
                Swal.fire('Error', msg, 'error');
                $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Update Stock');
            }
        });
    });
});
</script>
@endsection
