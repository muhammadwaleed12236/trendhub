@extends('admin_panel.layout.app')

@section('content')
<div class="main-content">
    <div class="main-content-inner">
        <div class="container-fluid">

            <!-- Summary Cards -->
            <div class="row mb-3">
                <div class="col-md-4 mb-2">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Total Products</div>
                                <h3 class="mb-0 fw-bold text-dark">{{ number_format($totalProducts) }}</h3>
                            </div>
                            <div class="rounded bg-light p-3 text-primary">
                                <i class="fas fa-box fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 mb-2">
                    <div class="card shadow-sm border-0 h-100" style="border-left: 4px solid #28a745 !important;">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-success small fw-semibold text-uppercase">Total Stock Quantity</div>
                                <h3 class="mb-0 fw-bold text-success">{{ number_format($totalStockQty) }} <small class="fs-6 text-muted">Units</small></h3>
                            </div>
                            <div class="rounded bg-light p-3 text-success">
                                <i class="fas fa-cubes fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 mb-2">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Active Warehouses</div>
                                <h3 class="mb-0 fw-bold text-dark">{{ number_format($activeWarehouses) }}</h3>
                            </div>
                            <div class="rounded bg-light p-3 text-warning">
                                <i class="fas fa-warehouse fa-lg"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-body py-2">
                    <form method="GET" action="{{ route('warehouse_stocks.index') }}" class="row align-items-center g-2">
                        <div class="col-md-3">
                            <h5 class="mb-0 fw-bold text-dark">
                                <i class="fas fa-boxes text-primary me-2"></i> Warehouse Stock
                            </h5>
                        </div>
                        <div class="col-md-2">
                            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search product, code or warehouse..." value="{{ $search }}">
                        </div>
                        <div class="col-md-2">
                            <select name="warehouse_id" class="form-control form-control-sm">
                                <option value="all">All Warehouses</option>
                                @foreach($allWarehouses as $wh)
                                    <option value="{{ $wh->id }}" {{ (string)$warehouseFilter === (string)$wh->id ? 'selected' : '' }}>
                                        {{ $wh->warehouse_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-center">
                            @include('admin_panel.reporting.partials.branch_filter')
                        </div>
                        <div class="col-md-2 d-flex justify-content-end gap-1">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                            <a href="{{ route('warehouse_stocks.index') }}" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-undo"></i> Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Warehouse-wise Grouped Stock Cards -->
            @forelse($warehouses as $wh)
                @php
                    $whStocks = $wh->warehouseStocks;
                    $whTotalUnits = (int) $whStocks->sum('total_pieces');
                    $whProductCount = $whStocks->count();
                @endphp
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                         style="cursor: pointer; border-bottom: 1px solid #eef0f3;"
                         data-toggle="collapse"
                         data-target="#whCollapse{{ $wh->id }}"
                         aria-expanded="true">
                        <div class="d-flex align-items-center">
                            <div class="rounded bg-primary text-white p-2 mr-3 me-3">
                                <i class="fas fa-warehouse"></i>
                            </div>
                            <div>
                                <h6 class="mb-0 fw-bold text-dark">{{ $wh->warehouse_name }}</h6>
                                @if($wh->location)
                                    <small class="text-muted">{{ $wh->location }}</small>
                                @endif
                            </div>
                        </div>
                        <div class="d-flex align-items-center">
                            <div class="text-right text-end mr-4 me-4">
                                <div class="fw-bold text-success">{{ number_format($whTotalUnits) }}</div>
                                <small class="text-muted text-uppercase" style="font-size: 10px;">Total Units</small>
                            </div>
                            <div class="text-right text-end mr-3 me-3">
                                <div class="fw-bold text-dark">{{ number_format($whProductCount) }}</div>
                                <small class="text-muted text-uppercase" style="font-size: 10px;">Products</small>
                            </div>
                            <i class="fas fa-chevron-down text-muted"></i>
                        </div>
                    </div>

                    <div id="whCollapse{{ $wh->id }}" class="collapse show">
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3" style="width: 45%;">Product</th>
                                            <th style="width: 20%;">Code</th>
                                            <th class="text-center" style="width: 15%;">Quantity</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($whStocks as $stock)
                                            @php
                                                $prod = $stock->product;
                                                $variants = ($prod && $prod->color) ? json_decode($prod->color, true) : null;
                                            @endphp
                                            @if(is_array($variants) && count($variants) > 0)
                                                @php
                                                    $variantRows = [];
                                                    $sumVQty = 0;
                                                    foreach ($variants as $v) {
                                                        $vSize = is_array($v) ? trim((string) ($v['size'] ?? '')) : '';
                                                        $vColor = is_array($v) ? trim((string) ($v['color'] ?? $v['name'] ?? $v['variant_name'] ?? '')) : (string) $v;
                                                        $vLabel = trim($vSize . ($vColor !== '' ? " ({$vColor})" : ''));
                                                        $vKey = $wh->id . '_' . $prod->id . '_' . strtolower($vLabel);
                                                        $vColorKey = $wh->id . '_' . $prod->id . '_' . strtolower($vColor);
                                                        if (isset($reportVariantStockMap[$vKey])) {
                                                            $vQty = (int) $reportVariantStockMap[$vKey];
                                                        } else {
                                                            $vMatchedOpen = isset($whVariantStocks[$vKey]) ? (int) $whVariantStocks[$vKey]->total_qty : 0;
                                                            if ($vMatchedOpen === 0 && (int) $wh->id === 1 && is_array($v) && isset($v['stock'])) {
                                                                $vMatchedOpen = (int) $v['stock'];
                                                            }
                                                            $vQty = max(0, $vMatchedOpen
                                                                  + (int) ($whVariantExtra[$vKey] ?? ($vColor !== '' ? ($whVariantExtra[$vColorKey] ?? 0) : 0)));
                                                        }
                                                        $sumVQty += $vQty;
                                                        $variantRows[] = [
                                                            'label' => $vLabel,
                                                            'qty' => $vQty,
                                                        ];
                                                    }
                                                    $actualTotal = (int) ($stock->total_pieces ?? 0);
                                                    if ($actualTotal > $sumVQty && count($variantRows) > 0) {
                                                        $variantRows[0]['qty'] += ($actualTotal - $sumVQty);
                                                    } elseif ($actualTotal < $sumVQty) {
                                                        $deficit = $sumVQty - $actualTotal;
                                                        foreach ($variantRows as &$vr) {
                                                            if ($deficit <= 0) break;
                                                            if ($vr['qty'] > 0) {
                                                                $take = min($vr['qty'], $deficit);
                                                                $vr['qty'] -= $take;
                                                                $deficit -= $take;
                                                            }
                                                        }
                                                        unset($vr);
                                                    }
                                                @endphp
                                                @foreach($variantRows as $vr)
                                                    @php
                                                        $vLabel = $vr['label'];
                                                        $vQty = $vr['qty'];
                                                    @endphp
                                                    <tr>
                                                        <td class="ps-3">
                                                            <span class="fw-medium text-dark">{{ $prod->item_name ?? 'N/A' }}</span>
                                                            @if($vLabel !== '')
                                                                <span class="badge bg-info-subtle text-info ms-1">{{ $vLabel }}</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-light text-dark border">
                                                                {{ $prod->item_code ?? '-' }}
                                                            </span>
                                                        </td>
                                                        <td class="text-center">
                                                            <span class="badge {{ $vQty > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} fw-bold px-2 py-1">
                                                                {{ number_format($vQty) }}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            @else
                                                <tr>
                                                    <td class="ps-3">
                                                        <span class="fw-medium text-dark">{{ $prod->item_name ?? 'N/A' }}</span>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-light text-dark border">
                                                            {{ $prod->item_code ?? '-' }}
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge {{ ($stock->total_pieces ?? 0) > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} fw-bold px-2 py-1">
                                                            {{ number_format($stock->total_pieces ?? 0) }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endif
                                        @empty
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-3">
                                                    No products in this warehouse.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center text-muted py-5">
                        <i class="fas fa-warehouse fa-2x mb-2 d-block text-secondary"></i>
                        No warehouses found.
                    </div>
                </div>
            @endforelse

        </div>
    </div>
</div>
@endsection
