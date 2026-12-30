@foreach ($sales as $sale)
    @php
        $pNames = 'N/A';
        if ($sale->items && $sale->items->count() > 0) {
            $pNames = $sale->items
                ->map(fn($item) => optional($item->product)->item_name ?? '?')
                ->implode(', ');
        } elseif ($sale->product) {
            $pNames = $sale->product;
        }

        $statusBadge = '<span class="badge badge-warning text-dark border border-warning">Draft</span>';
        $isExchange = \Illuminate\Support\Str::startsWith($sale->reference, 'Exchange for');
        
        if ($sale->sale_status === 'posted') {
            if ($sale->is_booking) {
                $statusBadge = '<span class="badge badge-success border border-success"><i class="fas fa-check-circle me-1"></i>Confirmed Booking</span>';
            } elseif ($isExchange) {
                $statusBadge = '<span class="badge badge-info text-white border border-info"><i class="fas fa-exchange-alt me-1"></i>Exchange</span>';
            } else {
                $statusBadge = '<span class="badge badge-success border border-success">Posted</span>';
            }
        } elseif ($sale->sale_status === 'booked') {
            $statusBadge = '<span class="badge badge-warning text-dark border border-warning"><i class="fas fa-bookmark me-1"></i>Booked</span>';
        } elseif ($sale->sale_status === 'returned') {
            $statusBadge = '<span class="badge badge-danger border border-danger">Returned</span>';
        } elseif ($sale->sale_status == 1) {
            $statusBadge = '<span class="badge badge-danger border border-danger">Return</span>';
        } elseif ($sale->sale_status === null) {
            $statusBadge = '<span class="badge badge-success border border-success">Sale</span>';
        }

        if ($sale->returns && $sale->returns->count() > 0) {
            $statusBadge .= '<br><small class="badge badge-danger border border-danger mt-1"><i class="fas fa-undo-alt me-1"></i> Partial Return</small>';
        }

        $inline_val = $sale->items ? $sale->items->sum('discount_amount') : 0;
        $bill_amount = $sale->total_bill_amount > 0 ? $sale->total_bill_amount : (float) $sale->per_total;
        $gross_subtotal = $bill_amount + $inline_val;
        $inline_pct = $gross_subtotal > 0 ? ($inline_val / $gross_subtotal) * 100 : 0;

        $collected = $sale->cash - $sale->change;
        $refunded = 0;
        $creditedExchange = 0;
        if (isset($isExchange) && $isExchange && $collected <= 0) {
            $refundPayment = \App\Models\CustomerPayment::where('note', 'Refund Paid for POS Exchange #'.$sale->invoice_no)->first();
            if ($refundPayment) {
                $refunded = $refundPayment->amount;
            } else {
                $saleExchange = \App\Models\SaleExchange::where('replacement_sale_id', $sale->id)->first();
                if ($saleExchange) {
                    $refunded = (float)$saleExchange->refund_amount;
                    $creditedExchange = (float)$saleExchange->credit_amount;
                }
            }
        }
    @endphp

    {{-- Desktop Table Row (≥ 768px) --}}
    <tr class="border-bottom-0 d-none d-md-table-row">
        <td class="ps-3 fw-bold text-muted font-monospace">#{{ $sale->id }}</td>
        <td>
            <div class="d-flex align-items-center">
                <div class="avatar-circle bg-info-subtle text-info me-2 fw-bold d-flex align-items-center justify-content-center rounded-circle"
                    style="width: 32px; height: 32px; font-size: 14px; background-color: #e0f2fe; color: #0369a1;">
                    {{ strtoupper(substr(optional($sale->customer_relation)->customer_name ?? 'C', 0, 1)) }}
                </div>
                <span class="fw-medium text-dark">{{ optional($sale->customer_relation)->customer_name ?? 'N/A' }}</span>
            </div>
        </td>
        @if(auth()->check() && auth()->user()->hasRole('Super Admin'))
            <td><span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2">{{ $sale->branch->name ?? 'Main Branch' }}</span></td>
        @endif
        <td>
            <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 11px; white-space: nowrap;">
                <i class="fas fa-user-circle text-primary me-1"></i>{{ optional($sale->user)->name ?? 'System' }}
            </span>
        </td>
        <td class="font-monospace text-dark">{{ $sale->reference ?? '-' }}</td>
        <td title="{{ $pNames }}" class="text-muted small">
            {{ \Illuminate\Support\Str::limit($pNames, 40) }}
        </td>
        <td class="text-center font-monospace">
            {{ $sale->total_items > 0 ? $sale->total_items : $sale->qty }}
        </td>
        <td class="text-end fw-bold text-dark font-monospace">
            Rs. {{ number_format($gross_subtotal, 2) }}
        </td>
        <td class="text-end text-dark font-monospace">
            Rs. {{ number_format($inline_val, 2) }}
            @if ($inline_val > 0)
                <div class="text-muted small mt-1" style="font-size: 10px;">({{ number_format($inline_pct, 1) }}%)</div>
            @endif
        </td>
        <td class="text-end text-dark font-monospace">
            @if ($sale->total_extradiscount > 0)
                @php
                    $add_val = $sale->total_extradiscount;
                    $add_pct = $bill_amount > 0 ? ($add_val / $bill_amount) * 100 : 0;
                @endphp
                <span class="badge rounded-pill border px-2 py-1" style="background-color: #fff8e1; color: #b78103; border-color: #ffe082 !important; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fas fa-tag" style="font-size: 10px;"></i> Rs. {{ number_format($add_val, 2) }}
                </span>
                <div class="text-muted small mt-1" style="font-size: 10px;">({{ number_format($add_pct, 1) }}%)</div>
            @else
                <span class="text-muted">Rs. 0.00</span>
            @endif
        </td>
        <td class="text-end text-success fw-bold font-monospace">
            @if (isset($isExchange) && $isExchange)
                @if ($collected > 0)
                    Rs. {{ number_format($collected, 2) }}
                @elseif ($refunded > 0)
                    <span class="text-danger">-Rs. {{ number_format($refunded, 2) }}</span>
                @elseif ($creditedExchange > 0)
                    <span class="text-warning">-Rs. {{ number_format($creditedExchange, 2) }} (Cr)</span>
                @else
                    Rs. 0.00
                @endif
                <br><span class="badge badge-info text-white border border-info px-1 py-0 mt-1" style="font-size: 10px;"><i class="fas fa-exchange-alt me-1"></i>Exchange</span>
            @else
                Rs. {{ number_format($sale->total_net, 2) }}
            @endif
        </td>
        <td class="text-nowrap small text-muted font-monospace">
            <div><i class="far fa-calendar-alt me-1 text-secondary"></i>{{ $sale->created_at ? $sale->created_at->format('d/m/Y') : '-' }}</div>
            <div style="font-size: 11px;"><i class="far fa-clock me-1 text-muted"></i>{{ $sale->created_at ? $sale->created_at->format('h:i A') : '' }}</div>
        </td>
        <td>{!! $statusBadge !!}</td>
        <td class="pe-3 text-center">
            <div class="dropdown">
                <button class="btn btn-premium-action dropdown-toggle" type="button" data-toggle="dropdown" data-boundary="window" aria-expanded="false">
                    <i class="fas fa-ellipsis-v small me-1"></i> Actions
                </button>
                <ul class="dropdown-menu dropdown-menu-right border-0 shadow-lg rounded-3">
                    @can('sales.edit')
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.edit', $sale->id) }}">
                                <i class="fas fa-edit text-primary fa-fw"></i> Edit (Simple)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('pos.index') }}?edit_id={{ $sale->id }}">
                                <i class="fas fa-cash-register text-success fa-fw"></i> Edit (POS Sale)
                            </a>
                        </li>
                    @endcan

                    @if ($sale->sale_status === 'draft' || $sale->sale_status === 'booked')
                        @can('sales.create')
                            <li>
                                <form action="{{ route('sales.confirm', $sale->id) }}" method="POST" class="confirm-booking-form">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-success d-flex align-items-center gap-2 py-2">
                                        <i class="fas fa-check-circle fa-fw"></i> Confirm Booking
                                    </button>
                                </form>
                            </li>
                        @endcan
                    @endif

                    @canany(['sales.view', 'sales.view_own'])
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.invoice', $sale->id) }}" target="_blank">
                                <i class="fas fa-file-invoice text-info fa-fw"></i> View Invoice
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.invoice', ['id' => $sale->id, 'type' => 'estimate']) }}" target="_blank">
                                <i class="fas fa-calculator text-secondary fa-fw"></i> View Estimate
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.dc', $sale->id) }}" target="_blank">
                                <i class="fas fa-shipping-fast text-warning fa-fw"></i> Delivery Challan (DC)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.dc_thermal', $sale->id) }}" target="_blank">
                                <i class="fas fa-truck text-muted fa-fw"></i> DC Thermal
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('sales.receipt', $sale->id) }}" target="_blank">
                                <i class="fas fa-receipt text-success fa-fw"></i> Receipt
                            </a>
                        </li>
                    @endcanany

                    @if ($sale->sale_status !== 'returned')
                        @can('sales.create')
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 text-info" href="{{ route('sale.exchange.create', ['sale_id' => $sale->id]) }}">
                                    <i class="fas fa-exchange-alt fa-fw"></i> Exchange Suit
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger" href="{{ route('sale.return.show', $sale->id) }}">
                                    <i class="fas fa-undo fa-fw"></i> Return Sale
                                </a>
                            </li>
                        @endcan
                    @endif
                </ul>
            </div>
        </td>
    </tr>

    {{-- Mobile Table Card Row (< 768px) --}}
    @php
        $cardBorderColor = '#10b981'; // Green for posted
        if ($sale->sale_status === 'draft') $cardBorderColor = '#f59e0b';
        elseif ($sale->sale_status === 'booked') $cardBorderColor = '#06b6d4';
        elseif ($sale->sale_status === 'returned' || $sale->sale_status == 1) $cardBorderColor = '#ef4444';
    @endphp
    <tr class="d-table-row d-md-none border-0">
        <td colspan="12" class="p-0 border-0 bg-transparent">
            <div class="sale-mcard p-3 bg-white rounded-3 border mb-3 shadow-sm" style="border-left: 4px solid {{ $cardBorderColor }} !important;">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold text-dark fs-6 font-monospace">#{{ $sale->reference ?? $sale->invoice_no ?? $sale->id }}</span>
                    </div>
                    <div>{!! $statusBadge !!}</div>
                </div>

                <div class="d-flex align-items-center gap-2 my-2">
                    <div class="avatar-circle text-info fw-bold d-flex align-items-center justify-content-center rounded-circle" style="width: 34px; height: 34px; font-size: 13px; background-color: #e0f2fe; color: #0369a1;">
                        {{ strtoupper(substr(optional($sale->customer_relation)->customer_name ?? 'C', 0, 1)) }}
                    </div>
                    <div>
                        <div class="fw-bold text-dark small">{{ optional($sale->customer_relation)->customer_name ?? 'Walk-in Customer' }}</div>
                        <div class="text-muted small" style="font-size: 11px;">
                            <i class="far fa-calendar-alt me-1"></i> {{ $sale->created_at ? $sale->created_at->format('d/m/Y h:i A') : '-' }}
                            <span class="ms-2"><i class="fas fa-user-circle text-primary me-1"></i> {{ optional($sale->user)->name ?? 'System' }}</span>
                            <span class="ms-2"><i class="fas fa-box me-1"></i> {{ $sale->total_items > 0 ? $sale->total_items : $sale->qty }} Items</span>
                        </div>
                    </div>
                </div>

                <div class="row g-2 bg-light rounded-2 p-2 my-2 text-center" style="font-size: 0.8rem;">
                    <div class="col-6">
                        <div class="text-muted small">Subtotal</div>
                        <div class="fw-bold text-dark">Rs. {{ number_format($gross_subtotal, 2) }}</div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted small">Net Total</div>
                        <div class="fw-bold text-success">Rs. {{ number_format($sale->total_net, 2) }}</div>
                    </div>
                </div>

                {{-- Mobile Action Buttons Grid --}}
                <div class="d-grid gap-2 mt-2" style="display: grid; grid-template-columns: 1fr 1fr;">
                    @can('sales.edit')
                        <a href="{{ route('sales.edit', $sale->id) }}" class="btn btn-sm btn-outline-primary fw-bold" style="border-radius: 8px;">
                            <i class="fas fa-edit me-1"></i> Edit (Simple)
                        </a>
                        <a href="{{ route('pos.index') }}?edit_id={{ $sale->id }}" class="btn btn-sm btn-outline-success fw-bold" style="border-radius: 8px;">
                            <i class="fas fa-cash-register me-1"></i> Edit (POS)
                        </a>
                    @endcan

                    @if ($sale->sale_status === 'draft' || $sale->sale_status === 'booked')
                        @can('sales.create')
                            <form action="{{ route('sales.confirm', $sale->id) }}" method="POST" class="confirm-booking-form m-0">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success w-100 fw-bold" style="border-radius: 8px;">
                                    <i class="fas fa-check-circle me-1"></i> Confirm
                                </button>
                            </form>
                        @endcan
                    @endif

                    @canany(['sales.view', 'sales.view_own'])
                        <a href="{{ route('sales.invoice', $sale->id) }}" target="_blank" class="btn btn-sm btn-outline-info fw-bold" style="border-radius: 8px;">
                            <i class="fas fa-file-invoice me-1"></i> Invoice
                        </a>
                        <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank" class="btn btn-sm btn-outline-success fw-bold" style="border-radius: 8px;">
                            <i class="fas fa-receipt me-1"></i> Receipt
                        </a>
                        <a href="{{ route('sales.dc', $sale->id) }}" target="_blank" class="btn btn-sm btn-outline-warning fw-bold text-dark" style="border-radius: 8px;">
                            <i class="fas fa-shipping-fast me-1"></i> DC
                        </a>
                    @endcanany

                    @if ($sale->sale_status !== 'returned')
                        @can('sales.create')
                            <a href="{{ route('sale.exchange.create', ['sale_id' => $sale->id]) }}" class="btn btn-sm btn-outline-info fw-bold" style="border-radius: 8px;">
                                <i class="fas fa-exchange-alt me-1"></i> Exchange
                            </a>
                            <a href="{{ route('sale.return.show', $sale->id) }}" class="btn btn-sm btn-outline-danger fw-bold" style="border-radius: 8px;">
                                <i class="fas fa-undo me-1"></i> Return
                            </a>
                        @endcan
                    @endif
                </div>
            </div>
        </td>
    </tr>
@endforeach
