@extends('admin_panel.layout.app')
@section('content')

    <div class="card shadow-sm border-0">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">🔄 Stock Transfer List</h5>
            <div class="d-flex align-items-center gap-2">
                <form method="GET" action="{{ route('stock_transfers.index') }}" class="d-inline-flex align-items-center transferBranchForm">
                    @include('admin_panel.reporting.partials.branch_filter')
                </form>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        if (window.jQuery) {
                            $(document).on('change', '.transferBranchForm select[name="branch_id"]', function () {
                                $(this).closest('form').submit();
                            });
                        }
                    });
                </script>
                @can('stock.transfer.create')
                    <a href="{{ route('stock_transfers.create') }}" class="btn btn-primary btn-sm">New Transfer</a>
                @endcan
            </div>
        </div>
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card-body">
            <table class="table table-bordered table-striped" id="transferTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>From Warehouse</th>
                        <th>To Warehouse / Shop</th>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($transfers as $transfer)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $transfer->created_at ? $transfer->created_at->format('d/m/Y') : '-' }}</td>
                            <td>{{ $transfer->fromWarehouse->warehouse_name }}</td>
                            <td>
                                @if ($transfer->to_shop)
                                    Shop
                                @else
                                    {{ $transfer->toWarehouse ? $transfer->toWarehouse->warehouse_name : '-' }}
                                @endif
                            </td>
                            <td>
                                {{ $transfer->product->item_name }}
                                @php $vNote = $transferVariants[$transfer->id] ?? ''; @endphp
                                @if($vNote !== '' && !str_starts_with($vNote, 'Transfer '))
                                    <span class="badge bg-info-subtle text-info ms-1">{{ $vNote }}</span>
                                @endif
                            </td>
                            <td>{{ $transfer->quantity }}</td>
                            <td>{{ $transfer->remarks }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

@endsection

@section('scripts')
    <script>
        $(document).ready(function() {
            $('#transferTable').DataTable();
        });
    </script>
@endsection
