@extends('admin_panel.layout.app')

@section('content')
<div class="main-content">
    <div class="main-content-inner">
        <div class="container-fluid py-3">

            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h4 class="mb-0 fw-bold">User-wise Sale Report</h4>
                    <small class="text-muted">View total sales count and amount by each user / cashier</small>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                    <i class="fas fa-print me-1"></i> Print
                </button>
            </div>

            {{-- Filters --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Start Date</label>
                            <input type="date" id="start_date" class="form-control form-control-sm" value="{{ date('Y-m-01') }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">End Date</label>
                            <input type="date" id="end_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">User / Cashier</label>
                            <select id="user_id" class="form-select form-select-sm">
                                <option value="">All Users</option>
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button type="button" id="btnFilter" class="btn btn-primary btn-sm flex-fill">
                                <i class="fas fa-search me-1"></i> Filter
                            </button>
                            <button type="button" id="btnReset" class="btn btn-light btn-sm border">
                                Reset
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Summary Cards --}}
            <div class="row g-3 mb-3">
                <div class="col-md-3 col-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body py-2 px-3">
                            <div class="text-muted small">Active Users</div>
                            <div class="fs-5 fw-bold" id="sum_users">0</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body py-2 px-3">
                            <div class="text-muted small">Total Bills</div>
                            <div class="fs-5 fw-bold" id="sum_bills">0</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body py-2 px-3">
                            <div class="text-muted small">Total Discount</div>
                            <div class="fs-5 fw-bold text-warning" id="sum_discount">Rs 0.00</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body py-2 px-3">
                            <div class="text-muted small">Total Net Sale</div>
                            <div class="fs-5 fw-bold text-success" id="sum_net">Rs 0.00</div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Table --}}
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-3 py-3 small text-uppercase text-secondary">#</th>
                                    <th class="py-3 small text-uppercase text-secondary">User / Cashier</th>
                                    <th class="py-3 small text-uppercase text-secondary text-center">Total Bills</th>
                                    <th class="py-3 small text-uppercase text-secondary text-center">Total Items</th>
                                    <th class="py-3 small text-uppercase text-secondary text-end">Gross Amount</th>
                                    <th class="py-3 small text-uppercase text-secondary text-end">Discount</th>
                                    <th class="py-3 small text-uppercase text-secondary text-end">Cash</th>
                                    <th class="py-3 small text-uppercase text-secondary text-end">Card</th>
                                    <th class="pe-3 py-3 small text-uppercase text-secondary text-end">Net Sale</th>
                                </tr>
                            </thead>
                            <tbody id="reportBody">
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">Loading...</td>
                                </tr>
                            </tbody>
                            <tfoot class="bg-light fw-bold" id="reportFoot" style="display:none;">
                                <tr>
                                    <td colspan="2" class="ps-3 py-3">Grand Total</td>
                                    <td class="text-center py-3" id="ft_bills">0</td>
                                    <td class="text-center py-3" id="ft_items">0</td>
                                    <td class="text-end py-3" id="ft_gross">0.00</td>
                                    <td class="text-end py-3" id="ft_discount">0.00</td>
                                    <td class="text-end py-3" id="ft_cash">0.00</td>
                                    <td class="text-end py-3" id="ft_card">0.00</td>
                                    <td class="pe-3 text-end py-3 text-success" id="ft_net">0.00</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection

@section('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const fmt = (n) => Number(n || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function loadReport() {
        const params = new URLSearchParams({
            start_date: document.getElementById('start_date').value,
            end_date: document.getElementById('end_date').value,
            user_id: document.getElementById('user_id').value
        });

        const tbody = document.getElementById('reportBody');
        const tfoot = document.getElementById('reportFoot');
        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">Loading...</td></tr>';
        tfoot.style.display = 'none';

        fetch("{{ route('report.user_sale.fetch') }}?" + params.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            const rows = res.rows || [];
            const sum = res.summary || {};

            document.getElementById('sum_users').textContent = sum.total_users ?? 0;
            document.getElementById('sum_bills').textContent = sum.total_bills ?? 0;
            document.getElementById('sum_discount').textContent = 'Rs ' + fmt(sum.discount_amount);
            document.getElementById('sum_net').textContent = 'Rs ' + fmt(sum.net_amount);

            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">No sales found for the selected filters.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.map((row, idx) => `
                <tr>
                    <td class="ps-3">${idx + 1}</td>
                    <td>
                        <div class="fw-semibold">${row.user_name}</div>
                        <small class="text-muted">${row.user_email}</small>
                    </td>
                    <td class="text-center"><span class="badge bg-primary-subtle text-primary">${row.total_bills}</span></td>
                    <td class="text-center">${row.total_items}</td>
                    <td class="text-end">Rs ${fmt(row.gross_amount)}</td>
                    <td class="text-end text-warning">Rs ${fmt(row.discount_amount)}</td>
                    <td class="text-end">Rs ${fmt(row.cash_amount)}</td>
                    <td class="text-end">Rs ${fmt(row.card_amount)}</td>
                    <td class="pe-3 text-end fw-bold text-success">Rs ${fmt(row.net_amount)}</td>
                </tr>
            `).join('');

            document.getElementById('ft_bills').textContent = sum.total_bills ?? 0;
            document.getElementById('ft_items').textContent = sum.total_items ?? 0;
            document.getElementById('ft_gross').textContent = 'Rs ' + fmt(sum.gross_amount);
            document.getElementById('ft_discount').textContent = 'Rs ' + fmt(sum.discount_amount);
            document.getElementById('ft_cash').textContent = 'Rs ' + fmt(sum.cash_amount);
            document.getElementById('ft_card').textContent = 'Rs ' + fmt(sum.card_amount);
            document.getElementById('ft_net').textContent = 'Rs ' + fmt(sum.net_amount);
            tfoot.style.display = '';
        })
        .catch(() => {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-danger">Failed to load report.</td></tr>';
        });
    }

    document.getElementById('btnFilter').addEventListener('click', loadReport);
    document.getElementById('btnReset').addEventListener('click', function () {
        document.getElementById('start_date').value = "{{ date('Y-m-01') }}";
        document.getElementById('end_date').value = "{{ date('Y-m-d') }}";
        document.getElementById('user_id').value = '';
        loadReport();
    });

    loadReport();
});
</script>
@endsection
