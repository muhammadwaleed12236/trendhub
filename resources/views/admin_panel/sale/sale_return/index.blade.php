@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">
                <div class="row">
                    <div class="col-lg-12">

                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
                            <div class="mb-2 mb-md-0">
                                <h4 class="font-weight-bold mb-1 text-dark">
                                    <i class="fas fa-undo text-danger mr-2"></i>Sales Returns History
                                </h4>
                                <p class="text-muted mb-0 small">View and manage customer returns, credits and refund history</p>
                            </div>
                            <div>
                                <a class="btn btn-warning px-3 shadow-sm font-weight-bold mr-2" href="{{ route('sale.return.create') }}" style="border-radius: 8px;">
                                    <i class="fas fa-undo-alt mr-1"></i> Sale Return
                                </a>
                                <a class="btn btn-outline-secondary px-3 shadow-sm font-weight-bold" href="{{ route('sale.index') }}" style="border-radius: 8px;">
                                    <i class="fas fa-arrow-left mr-1"></i> Back to Sales
                                </a>
                            </div>
                        </div>

                        {{-- Flash Message --}}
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
                                <table id="return-table" class="table table-bordered table-hover text-center" style="font-size: 13px;">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>Return Invoice</th>
                                            <th>Customer</th>
                                            <th>Warehouse</th>
                                            <th>Return Date</th>
                                            <th>Return Amount</th>
                                            <th>Original Invoice</th>
                                            <th>Total Returned</th>
                                            <th>Refund Type</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($returns as $return)
                                            @php
                                                $isPartialReturn =
                                                    $return->sale &&
                                                    $return->total_returned < $return->original_net_amount;
                                                $isFullReturn =
                                                    $return->sale &&
                                                    $return->total_returned >= $return->original_net_amount;
                                            @endphp
                                            <tr>
                                                <td class="align-middle">{{ $return->id }}</td>
                                                <td class="align-middle">
                                                    <strong class="text-primary">{{ $return->return_invoice }}</strong>
                                                    @if ($return->sale)
                                                        <br><small class="text-muted"><i class="fas fa-file-invoice mr-1"></i>{{ $return->sale->invoice_no }}</small>
                                                    @else
                                                        <br><span class="badge badge-info" style="font-size: 10px;"><i class="fas fa-cart-arrow-down mr-1"></i>Direct Return</span>
                                                    @endif
                                                </td>
                                                <td class="text-left align-middle">
                                                    <strong>{{ $return->customer->customer_name ?? 'Walk-in Customer' }}</strong>
                                                    @if (!empty($return->customer->mobile))
                                                        <br><small class="text-muted">{{ $return->customer->mobile }}</small>
                                                    @endif
                                                </td>
                                                <td>{{ $return->warehouse->warehouse_name ?? 'Default' }}</td>
                                                <td>{{ \Carbon\Carbon::parse($return->return_date)->format('d/m/Y') }}</td>

                                                {{-- Return Amount --}}
                                                <td class="text-danger fw-bold">
                                                    Rs. {{ number_format($return->net_amount, 2) }}
                                                </td>

                                                {{-- Original Sale Amount --}}
                                                <td>
                                                    @if ($return->sale)
                                                        Rs. {{ number_format($return->original_net_amount, 2) }}
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Total Returned --}}
                                                <td class="text-danger">
                                                    @if ($return->sale)
                                                        <strong>Rs. {{ number_format($return->total_returned, 2) }}</strong>
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Refund Type --}}
                                                <td class="align-middle">
                                                    @if ($return->refund_type === 'cash')
                                                        <span class="badge badge-success">Cash Refund</span>
                                                    @elseif ($return->refund_type === 'bank')
                                                        <span class="badge badge-info">Bank Refund</span>
                                                    @elseif ($return->refund_type === 'exchange')
                                                        <span class="badge badge-warning">Exchange</span>
                                                    @else
                                                        <span class="badge badge-primary">Ledger Credit</span>
                                                    @endif
                                                </td>

                                                {{-- Status Badge --}}
                                                <td class="align-middle">
                                                    @if ($isFullReturn)
                                                        <span class="badge badge-danger">Full Return</span>
                                                    @elseif($isPartialReturn)
                                                        <span class="badge badge-warning">Partial Return</span>
                                                    @else
                                                        <span class="badge badge-secondary">Posted</span>
                                                    @endif
                                                </td>

                                                <td class="align-middle text-nowrap">
                                                    <a href="{{ route('sale.return.view', $return->id) }}"
                                                        class="btn btn-sm btn-primary mr-1" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="{{ route('sale.return.print', $return->id) }}"
                                                        class="btn btn-sm btn-dark" title="Print Voucher" target="_blank">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Scripts --}}
                        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
                        <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
                        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
                        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>

                        <script>
                            $(document).ready(function() {
                                $('#return-table').DataTable({
                                    "pageLength": 10,
                                    "lengthMenu": [5, 10, 25, 50, 100],
                                    "order": [
                                        [0, 'desc']
                                    ],
                                    "language": {
                                        "search": "Search Return:",
                                        "lengthMenu": "Show _MENU_ entries"
                                    }
                                });
                            });
                        </script>

                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
