@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
                    <div>
                        <h4 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                            <i class="fas fa-exchange-alt text-info"></i> Suit Exchange History
                        </h4>
                        <p class="text-muted mb-0 small">View all customer suit exchanges, returned items, replacement suits &amp; price settlements</p>
                    </div>
                    <div class="d-flex gap-2">
                        @can('sales.create')
                            <a class="btn btn-info text-white px-3 shadow-sm fw-bold d-inline-flex align-items-center gap-1" href="{{ route('sale.exchange.create') }}" style="border-radius: 8px;">
                                <i class="fas fa-exchange-alt"></i> New Suit Exchange
                            </a>
                        @endcan
                        <a class="btn btn-outline-secondary px-3 shadow-sm fw-medium d-inline-flex align-items-center gap-1" href="{{ route('sale.index') }}" style="border-radius: 8px;">
                            <i class="fas fa-arrow-left"></i> Back to Sales
                        </a>
                    </div>
                </div>

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
                        <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <div class="border mt-1 shadow-sm rounded-3 bg-white">
                    <div class="table-responsive p-3">
                        <table id="exchange-table" class="table table-bordered table-hover text-center align-middle" style="font-size: 13px;">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Exchange No</th>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th>Original Inv</th>
                                    <th>Returned Value</th>
                                    <th>Replacement Value</th>
                                    <th>Difference</th>
                                    <th>Settlement</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($exchanges as $ex)
                                    <tr>
                                        <td>{{ $ex->id }}</td>
                                        <td>
                                            <strong class="text-info">{{ $ex->exchange_no }}</strong>
                                            @if ($ex->replacementSale)
                                                <br><small class="text-muted">New Inv: {{ $ex->replacementSale->invoice_no }}</small>
                                            @endif
                                        </td>
                                        <td>{{ \Carbon\Carbon::parse($ex->exchange_date)->format('d/m/Y') }}</td>
                                        <td class="text-start">
                                            <strong>{{ $ex->customer->customer_name ?? 'Walk-in Customer' }}</strong>
                                            @if ($ex->warehouse)
                                                <br><small class="text-muted"><i class="fas fa-warehouse"></i> {{ $ex->warehouse->warehouse_name }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($ex->originalSale)
                                                <span class="badge bg-light text-dark border">{{ $ex->originalSale->invoice_no }}</span>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="text-warning fw-bold">Rs. {{ number_format($ex->return_total, 2) }}</td>
                                        <td class="text-success fw-bold">Rs. {{ number_format($ex->replacement_total, 2) }}</td>
                                        <td class="fw-bold">
                                            @if ($ex->difference_amount > 0)
                                                <span class="text-danger">+Rs. {{ number_format($ex->difference_amount, 2) }}</span>
                                            @elseif ($ex->difference_amount < 0)
                                                <span class="text-success">-Rs. {{ number_format(abs($ex->difference_amount), 2) }}</span>
                                            @else
                                                <span class="text-primary">Rs. 0.00</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($ex->settlement_type === 'extra_cash')
                                                <span class="badge bg-warning text-dark">Extra Cash Paid</span>
                                            @elseif ($ex->settlement_type === 'extra_bank')
                                                <span class="badge bg-warning text-dark">Extra Bank Paid</span>
                                            @elseif ($ex->settlement_type === 'extra_credit')
                                                <span class="badge bg-danger">Extra On Credit</span>
                                            @elseif ($ex->settlement_type === 'cash_refund')
                                                <span class="badge bg-success">Cash Refunded</span>
                                            @elseif ($ex->settlement_type === 'bank_refund')
                                                <span class="badge bg-info text-dark">Bank Refunded</span>
                                            @elseif ($ex->settlement_type === 'customer_credit')
                                                <span class="badge bg-primary">Customer Credit</span>
                                            @else
                                                <span class="badge bg-secondary">Even Exchange</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('sale.exchange.view', $ex->id) }}" class="btn btn-sm btn-primary" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="{{ route('sale.exchange.print', $ex->id) }}" class="btn btn-sm btn-dark" title="Print Exchange Voucher" target="_blank">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#exchange-table').DataTable({
                pageLength: 10,
                order: [[0, 'desc']]
            });
        });
    </script>
@endsection
