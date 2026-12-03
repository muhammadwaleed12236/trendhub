@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
                    <div class="mb-2 mb-md-0">
                        <h4 class="font-weight-bold mb-1 text-dark">
                            <i class="fas fa-exchange-alt text-info mr-2"></i>Product Exchange History
                        </h4>
                        <p class="text-muted mb-0 small">View all customer exchanges, returned products, replacement items &amp; price settlements</p>
                    </div>
                    <div>
                        @can('sales.create')
                            <a class="btn btn-info text-white px-3 shadow-sm font-weight-bold mr-2" href="{{ route('sale.exchange.create') }}" style="border-radius: 8px;">
                                <i class="fas fa-exchange-alt mr-1"></i> New Exchange
                            </a>
                        @endcan
                        <a class="btn btn-outline-secondary px-3 shadow-sm font-weight-bold" href="{{ route('sale.index') }}" style="border-radius: 8px;">
                            <i class="fas fa-arrow-left mr-1"></i> Back to Sales
                        </a>
                    </div>
                </div>

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> {{ session('success') }}
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif

                <div class="border mt-1 shadow-sm rounded bg-white">
                    <div class="table-responsive p-3">
                        <table id="exchange-table" class="table table-bordered table-hover text-center" style="font-size: 13px;">
                            <thead class="thead-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Exchange No</th>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th>Mode / Orig Inv</th>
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
                                        <td class="align-middle">{{ $ex->id }}</td>
                                        <td class="align-middle">
                                            <strong class="text-info">{{ $ex->exchange_no }}</strong>
                                            @if ($ex->replacementSale)
                                                <br><small class="text-muted">New Inv: {{ $ex->replacementSale->invoice_no }}</small>
                                            @endif
                                        </td>
                                        <td class="align-middle">{{ \Carbon\Carbon::parse($ex->exchange_date)->format('d/m/Y') }}</td>
                                        <td class="text-left align-middle">
                                            <strong>{{ $ex->customer->customer_name ?? 'Walk-in Customer' }}</strong>
                                            @if ($ex->warehouse)
                                                <br><small class="text-muted"><i class="fas fa-warehouse mr-1"></i>{{ $ex->warehouse->warehouse_name }}</small>
                                            @endif
                                        </td>
                                        <td class="align-middle">
                                            @if ($ex->originalSale)
                                                <span class="badge badge-light border">{{ $ex->originalSale->invoice_no }}</span>
                                            @else
                                                <span class="badge badge-info">Direct Exchange</span>
                                            @endif
                                        </td>
                                        <td class="text-warning font-weight-bold align-middle">Rs. {{ number_format($ex->return_total, 2) }}</td>
                                        <td class="text-success font-weight-bold align-middle">Rs. {{ number_format($ex->replacement_total, 2) }}</td>
                                        <td class="font-weight-bold align-middle">
                                            @if ($ex->difference_amount > 0)
                                                <span class="text-danger">+Rs. {{ number_format($ex->difference_amount, 2) }}</span>
                                            @elseif ($ex->difference_amount < 0)
                                                <span class="text-success">-Rs. {{ number_format(abs($ex->difference_amount), 2) }}</span>
                                            @else
                                                <span class="text-primary">Rs. 0.00</span>
                                            @endif
                                        </td>
                                        <td class="align-middle">
                                            @if ($ex->settlement_type === 'extra_cash')
                                                <span class="badge badge-warning">Extra Cash Paid</span>
                                            @elseif ($ex->settlement_type === 'extra_bank')
                                                <span class="badge badge-warning">Extra Bank Paid</span>
                                            @elseif ($ex->settlement_type === 'extra_credit')
                                                <span class="badge badge-danger">Extra On Credit</span>
                                            @elseif ($ex->settlement_type === 'cash_refund')
                                                <span class="badge badge-success">Cash Refunded</span>
                                            @elseif ($ex->settlement_type === 'bank_refund')
                                                <span class="badge badge-info">Bank Refunded</span>
                                            @elseif ($ex->settlement_type === 'customer_credit')
                                                <span class="badge badge-primary">Customer Credit</span>
                                            @else
                                                <span class="badge badge-secondary">Even Exchange</span>
                                            @endif
                                        </td>
                                        <td class="align-middle text-nowrap">
                                            <a href="{{ route('sale.exchange.view', $ex->id) }}" class="btn btn-sm btn-primary mr-1" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="{{ route('sale.exchange.print', $ex->id) }}" class="btn btn-sm btn-dark" title="Print Exchange Voucher" target="_blank">
                                                <i class="fas fa-print"></i>
                                            </a>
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

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
    <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#exchange-table').DataTable({
                pageLength: 10,
                order: [[0, 'desc']],
                language: {
                    search: "Search Exchange:",
                    lengthMenu: "Show _MENU_ entries"
                }
            });
        });
    </script>
@endsection
