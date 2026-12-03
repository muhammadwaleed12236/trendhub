@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="font-weight-bold mb-1 text-dark">
                            <i class="fas fa-exchange-alt text-info mr-2"></i>Product Exchange Details
                        </h4>
                        <p class="text-muted mb-0 small">Exchange No: <strong>{{ $exchange->exchange_no }}</strong></p>
                    </div>
                    <div>
                        <a href="{{ route('sale.exchange.print', $exchange->id) }}" class="btn btn-dark mr-2" target="_blank" style="border-radius: 8px;">
                            <i class="fas fa-print mr-1"></i> Print Voucher
                        </a>
                        @can('sales.create')
                            <a href="{{ route('sale.exchange.create') }}" class="btn btn-info text-white font-weight-bold mr-2" style="border-radius: 8px;">
                                <i class="fas fa-plus mr-1"></i> New Exchange
                            </a>
                        @endcan
                        <a href="{{ route('sale.exchange.index') }}" class="btn btn-outline-secondary" style="border-radius: 8px;">
                            <i class="fas fa-arrow-left mr-1"></i> Back to List
                        </a>
                    </div>
                </div>

                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                    <div class="card-body p-4">
                        <div class="row mb-4">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <div class="p-3 bg-light rounded border h-100">
                                    <h6 class="text-muted text-uppercase small mb-3 font-weight-bold">Exchange Information</h6>
                                    <table class="table table-sm table-borderless mb-0">
                                        <tr>
                                            <td class="font-weight-bold text-muted" style="width: 160px;">Exchange No:</td>
                                            <td><span class="badge badge-info px-2 py-1">{{ $exchange->exchange_no }}</span></td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Exchange Date:</td>
                                            <td>{{ \Carbon\Carbon::parse($exchange->exchange_date)->format('d/m/Y') }}</td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Customer:</td>
                                            <td><strong>{{ $exchange->customer->customer_name ?? 'Walk-in Customer' }}</strong></td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Warehouse:</td>
                                            <td>{{ $exchange->warehouse->warehouse_name ?? 'Default' }}</td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Mode / Original Inv:</td>
                                            <td>
                                                @if ($exchange->originalSale)
                                                    <a href="{{ route('sales.invoice', $exchange->originalSale->id) }}" target="_blank" class="font-weight-bold text-primary">
                                                        #{{ $exchange->originalSale->invoice_no }}
                                                    </a>
                                                @else
                                                    <span class="badge badge-info">Direct Exchange (No Invoice)</span>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Replacement Invoice:</td>
                                            <td>
                                                @if ($exchange->replacementSale)
                                                    <a href="{{ route('sales.invoice', $exchange->replacementSale->id) }}" target="_blank" class="font-weight-bold text-success">
                                                        #{{ $exchange->replacementSale->invoice_no }}
                                                    </a>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded border h-100">
                                    <h6 class="text-muted text-uppercase small mb-3 font-weight-bold">Price Difference &amp; Settlement</h6>
                                    <table class="table table-sm table-borderless mb-0">
                                        <tr>
                                            <td class="font-weight-bold text-muted">Returned Value:</td>
                                            <td class="text-right font-weight-bold text-warning">Rs. {{ number_format($exchange->return_total, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Replacement Value:</td>
                                            <td class="text-right font-weight-bold text-success">Rs. {{ number_format($exchange->replacement_total, 2) }}</td>
                                        </tr>
                                        <tr class="border-top">
                                            <td class="font-weight-bold">Net Difference:</td>
                                            <td class="text-right font-weight-bold">
                                                @if ($exchange->difference_amount > 0)
                                                    <span class="text-danger">+ Rs. {{ number_format($exchange->difference_amount, 2) }} (Payable)</span>
                                                @elseif ($exchange->difference_amount < 0)
                                                    <span class="text-success">- Rs. {{ number_format(abs($exchange->difference_amount), 2) }} (Refund/Credit)</span>
                                                @else
                                                    <span class="text-primary">Rs. 0.00 (Even Exchange)</span>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="font-weight-bold text-muted">Settlement Method:</td>
                                            <td class="text-right font-weight-bold">{{ strtoupper(str_replace('_', ' ', $exchange->settlement_type)) }}</td>
                                        </tr>
                                        @if ($exchange->paid_amount > 0)
                                            <tr>
                                                <td class="font-weight-bold text-muted">Extra Paid Received:</td>
                                                <td class="text-right text-success font-weight-bold">Rs. {{ number_format($exchange->paid_amount, 2) }}</td>
                                            </tr>
                                        @endif
                                        @if ($exchange->refund_amount > 0)
                                            <tr>
                                                <td class="font-weight-bold text-muted">Refund Paid To Customer:</td>
                                                <td class="text-right text-danger font-weight-bold">Rs. {{ number_format($exchange->refund_amount, 2) }}</td>
                                            </tr>
                                        @endif
                                        @if ($exchange->credit_amount > 0)
                                            <tr>
                                                <td class="font-weight-bold text-muted">{{ $exchange->difference_amount > 0 ? 'Balance Due on Ledger:' : 'Credited To Customer Ledger:' }}</td>
                                                <td class="text-right text-primary font-weight-bold">Rs. {{ number_format($exchange->credit_amount, 2) }}</td>
                                            </tr>
                                        @endif
                                    </table>
                                </div>
                            </div>
                        </div>

                        {{-- Returned Suit(s) Table --}}
                        <h6 class="text-warning text-uppercase small mb-2 fw-bold"><i class="fas fa-undo-alt me-1"></i> Returned Suit(s) (Stock In / Condition)</h6>
                        <div class="table-responsive mb-4">
                            <table class="table table-bordered table-sm align-middle" style="font-size: 13px;">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Suit / Product &amp; Variant</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Rate</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-center">Condition</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($exchange->saleReturn->items ?? [] as $idx => $item)
                                        <tr>
                                            <td>{{ $idx + 1 }}</td>
                                            <td>
                                                <strong>{{ $item->product->item_name ?? $item->product_name ?? 'Suit' }}</strong>
                                                @php
                                                    $v = json_decode(base64_decode($item->color ?? '', true) ?: ($item->color ?? ''), true);
                                                @endphp
                                                @if (is_array($v) && !empty($v['name']))
                                                    <small class="text-muted ms-1">({{ $v['name'] }} | {{ $v['size'] ?? '-' }} - {{ $v['color'] ?? '-' }})</small>
                                                @endif
                                            </td>
                                            <td class="text-center fw-bold">{{ number_format($item->qty, 0) }}</td>
                                            <td class="text-end">{{ number_format($item->price, 2) }}</td>
                                            <td class="text-end">{{ number_format($item->item_discount, 2) }}</td>
                                            <td class="text-center">
                                                @if ($item->stock_condition === 'damaged')
                                                    <span class="badge bg-danger">Damaged</span>
                                                @else
                                                    <span class="badge bg-success">Good Stock</span>
                                                @endif
                                            </td>
                                            <td class="text-end fw-bold">Rs. {{ number_format($item->line_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Replacement Suit(s) Table --}}
                        <h6 class="text-success text-uppercase small mb-2 fw-bold"><i class="fas fa-tshirt me-1"></i> Replacement Suit(s) (New Stock Out)</h6>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle" style="font-size: 13px;">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Suit / Product &amp; Variant</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Rate</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($exchange->replacementSale->items ?? [] as $idx => $item)
                                        <tr>
                                            <td>{{ $idx + 1 }}</td>
                                            <td>
                                                <strong>{{ $item->product->item_name ?? $item->product_name ?? 'Suit' }}</strong>
                                                @php
                                                    $v = json_decode(base64_decode($item->color ?? '', true) ?: ($item->color ?? ''), true);
                                                @endphp
                                                @if (is_array($v) && !empty($v['name']))
                                                    <small class="text-muted ms-1">({{ $v['name'] }} | {{ $v['size'] ?? '-' }} - {{ $v['color'] ?? '-' }})</small>
                                                @endif
                                            </td>
                                            <td class="text-center fw-bold">{{ number_format($item->total_pieces, 0) }}</td>
                                            <td class="text-end">{{ number_format($item->price, 2) }}</td>
                                            <td class="text-end">{{ number_format($item->discount_amount, 2) }}</td>
                                            <td class="text-end fw-bold">Rs. {{ number_format($item->total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
