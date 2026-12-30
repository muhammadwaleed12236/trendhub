@if(auth()->check() && (auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('super admin') || auth()->user()->hasRole('super-admin')))
    @php
        $__reportBranches = \App\Models\Branch::orderBy('name')->get();
    @endphp
    <div class="d-inline-flex align-items-center gap-1 me-2">
        <label class="mb-0 fw-bold small text-muted">Branch:</label>
        <select id="branchFilter" name="branch_id" class="form-control form-select form-select-sm" style="min-width: 140px;">
            <option value="all">All Branches</option>
            @foreach($__reportBranches as $__b)
                <option value="{{ $__b->id }}" {{ request('branch_id') == $__b->id ? 'selected' : '' }}>
                    {{ $__b->name }}
                </option>
            @endforeach
        </select>
    </div>
    <script>
        if (!window.__branchFilterInitialized) {
            window.__branchFilterInitialized = true;
            document.addEventListener('DOMContentLoaded', function () {
                if (window.jQuery) {
                    $(document).on('change', 'select[name="branch_id"]', function () {
                        var val = $(this).val();
                        $('select[name="branch_id"]').not(this).val(val);
                    });

                    $.ajaxPrefilter(function (options) {
                        var $visible = $('select[name="branch_id"]:visible').first();
                        var bId = ($visible.length ? $visible.val() : $('select[name="branch_id"]').first().val());
                        if (!bId) return;

                        var method = (options.type || 'GET').toUpperCase();
                        if (method === 'POST') {
                            if (typeof options.data === 'string') {
                                if (options.data.indexOf('branch_id=') === -1) {
                                    options.data += (options.data ? '&' : '') + 'branch_id=' + encodeURIComponent(bId);
                                }
                            } else if (typeof options.data === 'object' && options.data !== null) {
                                if (!options.data.branch_id) {
                                    options.data.branch_id = bId;
                                }
                            } else {
                                options.data = 'branch_id=' + encodeURIComponent(bId);
                            }
                        } else if (method === 'GET') {
                            if (options.url && options.url.indexOf('branch_id=') === -1 &&
                                (!options.data || (typeof options.data === 'string' && options.data.indexOf('branch_id=') === -1) ||
                                (typeof options.data === 'object' && !options.data.branch_id))) {
                                var sep = options.url.indexOf('?') === -1 ? '?' : '&';
                                options.url += sep + 'branch_id=' + encodeURIComponent(bId);
                            }
                        }
                    });
                }
            });
        }
    </script>
@endif
